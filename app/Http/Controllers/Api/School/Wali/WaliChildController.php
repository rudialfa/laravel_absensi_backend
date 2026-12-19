<?php

namespace App\Http\Controllers\Api\School\Wali;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\BoardingLeave;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Services\School\BoardingService;
use App\Services\School\GuardianAccountService;
use App\Services\School\LeaveRequestService;
use App\Services\School\PointService;
use App\Support\School\SchoolGate;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * S4c: data anak untuk wali murid.   Prefix: /api/wali/v1/children/{studentId}
 *
 * Setiap permintaan: anak harus terhubung dengan akun wali ini (selain itu 404), sekolahnya tidak boleh terkunci
 * (402 langganan habis / 403 sekolah nonaktif, per anak), lalu dijalankan di dalam konteks sekolah anak itu.
 */
class WaliChildController extends Controller
{
    use ResponsSekolah;

    public function __construct(private GuardianAccountService $akun) {}

    public function index(Request $request): JsonResponse
    {
        return $this->ok($this->akun->daftarAnak($request->user()));
    }

    public function today(Request $request, int $studentId): JsonResponse
    {
        return $this->untukAnak($request, $studentId, function (Student $s) {
            $tgl = $this->hariIni($s);
            $a = StudentAttendance::where('student_id', $s->id)->whereDate('date', $tgl)->first();

            return $this->ok(['date' => $tgl, 'attendance' => $a ? $this->bentukAbsen($a) : null,
                'note' => $a ? null : 'Belum ada catatan absen hari ini.']);
        });
    }

    public function attendance(Request $request, int $studentId): JsonResponse
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m']);

        return $this->untukAnak($request, $studentId, function (Student $s) use ($data) {
            $bulan = Carbon::createFromFormat('Y-m-d', ($data['month'] ?? substr($this->hariIni($s), 0, 7)) . '-01');
            $baris = StudentAttendance::where('student_id', $s->id)
                ->whereBetween('date', [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])
                ->orderBy('date')->get();
            $ringkas = array_fill_keys(StudentAttendance::STATUS, 0);
            foreach ($baris as $a) {
                $ringkas[$a->status] = ($ringkas[$a->status] ?? 0) + 1;
            }

            return $this->ok([
                'month'   => $bulan->format('Y-m'),
                'summary' => $ringkas + ['total_late_minutes' => (int) $baris->sum('late_minutes')],
                'days'    => $baris->map(fn ($a) => $this->bentukAbsen($a))->values(),
            ]);
        });
    }

    public function points(Request $request, int $studentId, PointService $poin): JsonResponse
    {
        return $this->untukAnak($request, $studentId, function (Student $s) use ($poin) {
            $tgl = $this->hariIni($s);
            $riwayat = array_values(array_filter($poin->riwayat($s, $tgl), fn ($r) => $r['batal'] === ''));

            return $this->ok([
                'summary' => $poin->total($s, $tgl),
                'history' => array_map(fn ($r) => array_diff_key($r, ['batal' => 1, 'oleh' => 1]), $riwayat),
            ]);
        });
    }

    // ------------------------------------------------------------- izin sekolah

    public function leaves(Request $request, int $studentId): JsonResponse
    {
        return $this->untukAnak($request, $studentId, fn (Student $s) => $this->ok(
            StudentLeaveRequest::with('decider:id,name')->where('student_id', $s->id)->orderByDesc('start_date')->orderByDesc('id')->limit(50)->get()
                ->map(fn ($i) => $this->bentukIzin($i, $request))->values()
        ));
    }

    public function submitLeave(Request $request, int $studentId, LeaveRequestService $izin): JsonResponse
    {
        $data = $request->validate([
            'type'       => ['required', Rule::in(StudentLeaveRequest::TYPES)],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date'   => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'reason'     => 'required|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        return $this->untukAnak($request, $studentId, function (Student $s) use ($request, $data, $izin) {
            $lampiran = $request->hasFile('attachment')
                ? $request->file('attachment')->store('school/izin/' . $s->company_id, 'local')
                : null;
            try {
                $i = $izin->submitStudentLeave($request->user(), $s, $data['type'], $data['start_date'], $data['end_date'], $data['reason'], $lampiran);
            } catch (\Throwable $e) {
                if ($lampiran) {
                    \Illuminate\Support\Facades\Storage::disk('local')->delete($lampiran);
                }
                throw $e;
            }

            return $this->ok($this->bentukIzin($i->fresh('decider'), $request), 'Izin terkirim, menunggu persetujuan sekolah.', 201);
        });
    }

    public function cancelLeave(Request $request, int $studentId, int $id, LeaveRequestService $izin): JsonResponse
    {
        return $this->untukAnak($request, $studentId, function (Student $s) use ($request, $id, $izin) {
            $i = StudentLeaveRequest::where('student_id', $s->id)->findOrFail($id);
            if ((int) $i->submitted_by !== (int) $request->user()->id) {
                throw new \DomainException('Izin ini tidak diajukan dari akun Anda, jadi tidak bisa dibatalkan dari sini.');
            }

            return $this->ok($this->bentukIzin($izin->cancelStudentLeave($request->user(), $i)->fresh('decider'), $request), 'Izin dibatalkan.');
        });
    }

    // ------------------------------------------------------------- izin asrama

    public function boardingLeaves(Request $request, int $studentId): JsonResponse
    {
        return $this->untukAnak($request, $studentId, fn (Student $s) => $this->ok(
            BoardingLeave::with('decider:id,name')->where('student_id', $s->id)->orderByDesc('depart_at')->orderByDesc('id')->limit(50)->get()
                ->map(fn ($i) => $this->bentukAsrama($i, $request))->values()
        ));
    }

    public function submitBoardingLeave(Request $request, int $studentId, BoardingService $asrama): JsonResponse
    {
        $data = $request->validate([
            'type'          => ['required', Rule::in(BoardingLeave::TYPES)],
            'depart_at'     => 'required|date_format:Y-m-d H:i',
            'return_due_at' => 'required|date_format:Y-m-d H:i|after:depart_at',
            'reason'        => 'required|string|max:1000',
            'pickup_name'   => 'nullable|string|max:100',
        ]);

        return $this->untukAnak($request, $studentId, function (Student $s) use ($request, $data, $asrama) {
            $i = $asrama->submit($request->user(), $s, $data['type'], $data['depart_at'], $data['return_due_at'], $data['reason'], $data['pickup_name'] ?? null);

            return $this->ok($this->bentukAsrama($i->fresh('decider'), $request), 'Izin asrama terkirim, menunggu persetujuan.', 201);
        });
    }

    public function cancelBoardingLeave(Request $request, int $studentId, int $id, BoardingService $asrama): JsonResponse
    {
        return $this->untukAnak($request, $studentId, function (Student $s) use ($request, $id, $asrama) {
            $i = BoardingLeave::where('student_id', $s->id)->findOrFail($id);
            if ((int) $i->submitted_by !== (int) $request->user()->id) {
                throw new \DomainException('Izin ini tidak diajukan dari akun Anda, jadi tidak bisa dibatalkan dari sini.');
            }

            return $this->ok($this->bentukAsrama($asrama->cancel($request->user(), $i)->fresh('decider'), $request), 'Izin asrama dibatalkan.');
        });
    }

    // =================================================================

    /** Pastikan anak milik wali ini & sekolahnya tidak terkunci, lalu jalankan di konteks sekolah anak itu. */
    private function untukAnak(Request $request, int $studentId, callable $fn): JsonResponse
    {
        [$siswa] = $this->akun->anak($request->user(), $studentId);

        $g = SchoolGate::status((int) $siswa->company_id);
        if (!$g['boleh']) {
            $nonaktif = $g['kode'] === SchoolGate::NONAKTIF;

            return response()->json([
                'status'    => false,
                'success'   => false,
                'code'      => $nonaktif ? 'school_suspended' : 'subscription_locked',
                'gate_code' => $g['kode'],
                'message'   => $g['pesan'],
                'data'      => ['student_id' => $siswa->id, 'school_id' => (int) $siswa->company_id],
            ], $nonaktif ? 403 : 402);
        }

        $respons = SchoolContext::run((int) $siswa->company_id, fn () => $fn(Student::findOrFail($studentId)));
        if ($g['kode'] === SchoolGate::TOLERANSI) {
            $respons->headers->set('X-School-Gate', SchoolGate::TOLERANSI);
        }

        return $respons;
    }

    private function hariIni(Student $s): string
    {
        return now()->setTimezone($s->unit?->timezone ?: config('app.timezone'))->toDateString();
    }

    private function bentukAbsen(StudentAttendance $a): array
    {
        return [
            'date'         => $a->date?->toDateString(),
            'status'       => $a->status,
            'late_minutes' => (int) $a->late_minutes,
            'check_in'     => $a->check_in_at ? substr((string) $a->check_in_at, 11, 5) : null,
            'check_out'    => $a->check_out_at ? substr((string) $a->check_out_at, 11, 5) : null,
            'source'       => $a->source,
            'notes'        => $a->notes,
        ];
    }

    private function bentukIzin(StudentLeaveRequest $i, Request $request): array
    {
        return [
            'id'             => $i->id,
            'type'           => $i->type,
            'start_date'     => $i->start_date?->toDateString(),
            'end_date'       => $i->end_date?->toDateString(),
            'reason'         => $i->reason,
            'has_attachment' => (bool) $i->attachment_path,
            'status'         => $i->status,
            'submitted_as'   => $i->submitted_as,
            'mine'           => (int) $i->submitted_by === (int) $request->user()->id,
            'decided_by'     => $i->decider?->name,
            'decided_at'     => $i->decided_at?->toIso8601String(),
            'decision_note'  => $i->decision_note,
            'created_at'     => $i->created_at?->toIso8601String(),
        ];
    }

    private function bentukAsrama(BoardingLeave $i, Request $request): array
    {
        return [
            'id'            => $i->id,
            'type'          => $i->type,
            'depart_at'     => $i->depart_at?->format('Y-m-d H:i'),
            'return_due_at' => $i->return_due_at?->format('Y-m-d H:i'),
            'pickup_name'   => $i->pickup_name,
            'reason'        => $i->reason,
            'status'        => $i->status,
            'mine'          => (int) $i->submitted_by === (int) $request->user()->id,
            'decided_by'    => $i->decider?->name,
            'decision_note' => $i->decision_note,
            'out_at'        => $i->out_at?->format('Y-m-d H:i'),
            'in_at'         => $i->in_at?->format('Y-m-d H:i'),
            'late_minutes'  => (int) $i->late_minutes,
        ];
    }
}
