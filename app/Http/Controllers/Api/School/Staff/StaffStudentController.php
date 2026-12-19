<?php

namespace App\Http\Controllers\Api\School\Staff;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolClass;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\School\ViolationType;
use App\Services\School\LeaveRequestService;
use App\Services\School\PointService;
use App\Services\School\ReportService;
use App\Services\School\StaffAppService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * S4d: wali kelas & guru - absensi harian kelas, persetujuan izin siswa, catat izin, catat poin.   Prefix: /api/school/v1/my
 * Data siswa hanya terbuka untuk pimpinan, wali kelasnya, guru yang mengajar kelasnya, dan pengasuh asramanya.
 */
class StaffStudentController extends Controller
{
    use ResponsSekolah;

    public function __construct(private StaffAppService $akses) {}

    public function homeroom(Request $request): JsonResponse
    {
        $u = $request->user();
        $tgl = $this->akses->hariIni($u);
        $kelas = $this->akses->pimpinan($u) && $request->boolean('all')
            ? SchoolClass::where('is_active', true)->orderBy('name')->get()
            : $this->akses->kelasPerwalian($u);

        return $this->ok($kelas->map(function (SchoolClass $k) use ($tgl) {
            $hitung = StudentAttendance::where('school_class_id', $k->id)->whereDate('date', $tgl)
                ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

            return [
                'id'       => $k->id,
                'name'     => $k->name,
                'students' => Student::where('current_class_id', $k->id)->where('status', 'aktif')->count(),
                'today'    => ['date' => $tgl] + collect(StudentAttendance::STATUS)->mapWithKeys(fn ($s) => [$s => (int) ($hitung[$s] ?? 0)])->all(),
            ];
        })->values());
    }

    public function classAttendance(Request $request, int $classId, ReportService $laporan): JsonResponse
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $u = $request->user();
        $kelas = SchoolClass::findOrFail($classId);
        $boleh = $this->akses->pimpinan($u) || (int) $kelas->homeroom_user_id === (int) $u->id || in_array($kelas->id, $this->akses->kelasDiajar($u), true);
        if (!$boleh) {
            throw new DomainException("Anda bukan wali kelas / pengajar kelas {$kelas->name}.");
        }
        $tgl = $this->akses->tanggal($request->query('date'), $u);

        return $this->ok([
            'date'     => $tgl,
            'class'    => ['id' => $kelas->id, 'name' => $kelas->name],
            'students' => array_map(fn ($r) => [
                'student_id'   => $r['_id'],
                'nis'          => $r['nis'],
                'name'         => $r['nama'],
                'status'       => $r['status'],
                'check_in'     => $r['jam_masuk'] ?: null,
                'check_out'    => $r['jam_pulang'] ?: null,
                'late_minutes' => $r['menit_terlambat'],
                'notes'        => $r['keterangan'] ?: null,
            ], $laporan->dailyReport($this->lembagaId(), $tgl, $kelas->id)),
        ]);
    }

    public function student(Request $request, int $id, PointService $poin): JsonResponse
    {
        $u = $request->user();
        $s = Student::with(['currentClass:id,name', 'unit:id,name'])->findOrFail($id);
        $this->akses->pastikanBolehLihatSiswa($u, $s);
        $tgl = $this->akses->hariIni($u);
        $a = StudentAttendance::where('student_id', $s->id)->whereDate('date', $tgl)->first();

        return $this->ok([
            'id'          => $s->id,
            'nis'         => $s->nis,
            'name'        => $s->name,
            'gender'      => $s->gender,
            'class'       => $s->currentClass?->name,
            'unit'        => $s->unit?->name,
            'is_boarding' => (bool) $s->is_boarding,
            'today'       => $a ? ['status' => $a->status, 'late_minutes' => (int) $a->late_minutes,
                'check_in' => $a->check_in_at ? substr((string) $a->check_in_at, 11, 5) : null] : null,
            'points'      => $poin->total($s, $tgl),
        ]);
    }

    // ------------------------------------------------------------- izin siswa

    public function leaves(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(array_merge(StudentLeaveRequest::STATUS, ['semua']))]]);
        $u = $request->user();
        $status = $request->query('status', 'menunggu');
        $q = StudentLeaveRequest::with(['student:id,nis,name,current_class_id', 'student.currentClass:id,name', 'submitter:id,name', 'decider:id,name'])
            ->when($status !== 'semua', fn ($w) => $w->where('status', $status))
            ->orderByDesc('start_date')->orderByDesc('id');
        if (!$this->akses->pimpinan($u)) {
            $kelas = $this->akses->kelasPerwalian($u)->pluck('id');
            $q->whereIn('student_id', Student::whereIn('current_class_id', $kelas)->select('id'));
        }

        return $this->ok($q->limit(100)->get()->map(fn ($i) => $this->bentukIzin($i))->values());
    }

    public function decideLeave(Request $request, int $id, LeaveRequestService $izin): JsonResponse
    {
        $data = $request->validate(['approve' => 'required|boolean', 'note' => 'nullable|string|max:255']);
        $i = StudentLeaveRequest::findOrFail($id);
        $hasil = $izin->decideStudentLeave($request->user(), $i, (bool) $data['approve'], $data['note'] ?? null);

        return $this->ok($this->bentukIzin($hasil->fresh(['student', 'student.currentClass', 'submitter', 'decider'])),
            $data['approve'] ? 'Izin disetujui.' : 'Izin ditolak.');
    }

    public function recordLeave(Request $request, int $studentId, LeaveRequestService $izin): JsonResponse
    {
        $data = $request->validate([
            'type'       => ['required', Rule::in(StudentLeaveRequest::TYPES)],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date'   => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'reason'     => 'required|string|max:1000',
        ]);
        $s = Student::findOrFail($studentId);
        $this->akses->pastikanBolehLihatSiswa($request->user(), $s);
        $i = $izin->submitStudentLeave($request->user(), $s, $data['type'], $data['start_date'], $data['end_date'], $data['reason']);

        return $this->ok($this->bentukIzin($i->fresh(['student', 'student.currentClass', 'submitter', 'decider'])),
            $i->status === 'disetujui' ? "Izin {$s->name} dicatat dan disetujui." : "Izin {$s->name} dicatat, menunggu persetujuan wali kelas.", 201);
    }

    // ------------------------------------------------------------- poin

    public function violationTypes(Request $request): JsonResponse
    {
        return $this->ok(ViolationType::where('is_active', true)->whereNull('auto_source')->orderBy('category')->orderBy('name')
            ->get(['id', 'school_unit_id', 'code', 'name', 'category', 'points'])->values());
    }

    public function recordPoint(Request $request, int $studentId, PointService $poin): JsonResponse
    {
        $data = $request->validate([
            'violation_type_id' => 'required|integer',
            'date'              => 'nullable|date_format:Y-m-d',
            'notes'             => 'nullable|string|max:500',
        ]);
        $u = $request->user();
        $s = Student::findOrFail($studentId);
        $this->akses->pastikanBolehLihatSiswa($u, $s);
        $jenis = ViolationType::findOrFail($data['violation_type_id']);
        $p = $poin->catatManual($s, $jenis, $data['date'] ?? $this->akses->hariIni($u), $u, $data['notes'] ?? null);

        return $this->ok([
            'id'      => $p->id,
            'type'    => $jenis->name,
            'date'    => $p->date?->toDateString(),
            'summary' => $poin->total($s, $p->date?->toDateString() ?? $this->akses->hariIni($u)),
        ], 'Poin dicatat.', 201);
    }

    // =================================================================

    private function bentukIzin(StudentLeaveRequest $i): array
    {
        return [
            'id'            => $i->id,
            'student'       => $i->student ? ['id' => $i->student->id, 'nis' => $i->student->nis, 'name' => $i->student->name, 'class' => $i->student->currentClass?->name] : null,
            'type'          => $i->type,
            'start_date'    => $i->start_date?->toDateString(),
            'end_date'      => $i->end_date?->toDateString(),
            'reason'        => $i->reason,
            'has_attachment'=> (bool) $i->attachment_path,
            'status'        => $i->status,
            'submitted_as'  => $i->submitted_as,
            'submitted_by'  => $i->submitter?->name,
            'decided_by'    => $i->decider?->name,
            'decision_note' => $i->decision_note,
            'created_at'    => $i->created_at?->toIso8601String(),
        ];
    }
}
