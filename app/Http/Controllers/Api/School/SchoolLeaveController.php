<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\BoardingLeave;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentLeaveRequest;
use App\Services\School\BoardingService;
use App\Services\School\LeaveRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Persetujuan izin (tahap S4a-3). Menyetujui izin otomatis mengisi absensi "izin" / "sakit" / "dinas".
 *
 *   GET  leaves/students                      izin siswa (status bawaan: menunggu; ?status=semua)
 *   POST leaves/students/{id}/decide          {"approve": true|false, "note": "..."}
 *   POST leaves/students/{id}/cancel          batalkan (yang sudah disetujui: absensinya dikembalikan)
 *   POST students/{id}/leaves                 admin mencatat izin siswa langsung (otomatis disetujui)
 *   GET  leaves/staff                         izin pegawai
 *   POST leaves/staff/{id}/decide
 *   POST leaves/staff/{id}/cancel
 *   GET  leaves/boarding                      izin keluar / pulang asrama
 *   POST leaves/boarding/{id}/decide
 *   POST leaves/boarding/{id}/cancel
 */
class SchoolLeaveController extends Controller
{
    use ResponsSekolah;

    public function __construct(private LeaveRequestService $izin, private BoardingService $asrama)
    {
    }

    // ---------------- Izin siswa ----------------

    public function students(Request $request): JsonResponse
    {
        $q = StudentLeaveRequest::query()->with(['student:id,nis,name,current_class_id', 'student.currentClass:id,name', 'decider:id,name', 'submitter:id,name'])
            ->orderByDesc('id');
        $this->filterStatus($q, $request);
        if ($request->filled('student_id')) {
            $q->where('student_id', (int) $request->query('student_id'));
        }
        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (StudentLeaveRequest $i) => $this->bentukSiswa($i));

        return $this->ok($hal);
    }

    public function decideStudent(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiPutusan($request);
        $i = $this->izin->decideStudentLeave($request->user(), StudentLeaveRequest::findOrFail($id), $data['approve'], $data['note'] ?? null);

        return $this->ok($this->bentukSiswa($i->fresh(['student', 'decider', 'submitter'])), $data['approve'] ? 'Izin disetujui; absensi diisi otomatis.' : 'Izin ditolak.');
    }

    public function cancelStudent(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $note = $request->validate(['note' => 'sometimes|nullable|string|max:255'])['note'] ?? null;
        $i = $this->izin->cancelStudentLeave($request->user(), StudentLeaveRequest::findOrFail($id), $note);

        return $this->ok($this->bentukSiswa($i->fresh(['student', 'decider', 'submitter'])), 'Izin dibatalkan.');
    }

    public function recordStudent(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'type'       => ['required', Rule::in(StudentLeaveRequest::TYPES)],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date'   => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'reason'     => 'required|string|max:1000',
        ]);
        $siswa = Student::findOrFail($studentId);
        $i = $this->izin->submitStudentLeave($request->user(), $siswa, $data['type'], $data['start_date'], $data['end_date'], $data['reason']);

        return $this->ok($this->bentukSiswa($i->fresh(['student', 'decider', 'submitter'])), "Izin {$siswa->name} dicatat dan disetujui.", 201);
    }

    // ---------------- Izin pegawai ----------------

    public function staff(Request $request): JsonResponse
    {
        $q = StaffLeaveRequest::query()->with(['user:id,name,role', 'decider:id,name'])->orderByDesc('id');
        $this->filterStatus($q, $request);
        if ($request->filled('user_id')) {
            $q->where('user_id', (int) $request->query('user_id'));
        }
        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (StaffLeaveRequest $i) => $this->bentukPegawai($i));

        return $this->ok($hal);
    }

    public function decideStaff(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiPutusan($request);
        $i = $this->izin->decideStaffLeave($request->user(), StaffLeaveRequest::findOrFail($id), $data['approve'], $data['note'] ?? null);

        return $this->ok($this->bentukPegawai($i->fresh(['user', 'decider'])), $data['approve'] ? 'Izin pegawai disetujui; absensi diisi otomatis.' : 'Izin pegawai ditolak.');
    }

    public function cancelStaff(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $note = $request->validate(['note' => 'sometimes|nullable|string|max:255'])['note'] ?? null;
        $i = $this->izin->cancelStaffLeave($request->user(), StaffLeaveRequest::findOrFail($id), $note);

        return $this->ok($this->bentukPegawai($i->fresh(['user', 'decider'])), 'Izin pegawai dibatalkan.');
    }

    // ---------------- Izin asrama ----------------

    public function boarding(Request $request): JsonResponse
    {
        $q = BoardingLeave::query()->with(['student:id,nis,name', 'decider:id,name', 'submitter:id,name'])->orderByDesc('id');
        $this->filterStatus($q, $request);
        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (BoardingLeave $i) => $this->bentukAsrama($i));

        return $this->ok($hal);
    }

    public function decideBoarding(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiPutusan($request);
        $i = $this->asrama->decide($request->user(), BoardingLeave::findOrFail($id), $data['approve'], $data['note'] ?? null);

        return $this->ok($this->bentukAsrama($i->fresh(['student', 'decider', 'submitter'])), $data['approve'] ? 'Izin asrama disetujui.' : 'Izin asrama ditolak.');
    }

    public function cancelBoarding(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $note = $request->validate(['note' => 'sometimes|nullable|string|max:255'])['note'] ?? null;
        $i = $this->asrama->cancel($request->user(), BoardingLeave::findOrFail($id), $note);

        return $this->ok($this->bentukAsrama($i->fresh(['student', 'decider', 'submitter'])), 'Izin asrama dibatalkan.');
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function filterStatus($q, Request $request): void
    {
        $status = (string) $request->query('status', 'menunggu');
        if ($status !== 'semua') {
            $q->where('status', $status);
        }
    }

    private function validasiPutusan(Request $request): array
    {
        $data = $request->validate([
            'approve' => 'required|boolean',
            'note'    => 'sometimes|nullable|string|max:255',
        ]);
        $data['approve'] = filter_var($data['approve'], FILTER_VALIDATE_BOOLEAN);

        return $data;
    }

    private function bentukSiswa(StudentLeaveRequest $i): array
    {
        return [
            'id'            => $i->id,
            'student'       => $i->student ? ['id' => $i->student->id, 'nis' => $i->student->nis, 'name' => $i->student->name, 'class' => $i->student->currentClass?->name] : null,
            'type'          => $i->type,
            'start_date'    => $i->start_date?->toDateString(),
            'end_date'      => $i->end_date?->toDateString(),
            'reason'        => $i->reason,
            'status'        => $i->status,
            'submitted_as'  => $i->submitted_as,
            'submitted_by'  => $i->submitter?->name,
            'decided_by'    => $i->decider?->name,
            'decided_at'    => $i->decided_at,
            'decision_note' => $i->decision_note,
            'created_at'    => $i->created_at,
        ];
    }

    private function bentukPegawai(StaffLeaveRequest $i): array
    {
        return [
            'id'            => $i->id,
            'user'          => $i->user ? ['id' => $i->user->id, 'name' => $i->user->name, 'role' => $i->user->role] : null,
            'type'          => $i->type,
            'start_date'    => $i->start_date?->toDateString(),
            'end_date'      => $i->end_date?->toDateString(),
            'reason'        => $i->reason,
            'status'        => $i->status,
            'decided_by'    => $i->decider?->name,
            'decided_at'    => $i->decided_at,
            'decision_note' => $i->decision_note,
            'created_at'    => $i->created_at,
        ];
    }

    private function bentukAsrama(BoardingLeave $i): array
    {
        return [
            'id'            => $i->id,
            'student'       => $i->student ? ['id' => $i->student->id, 'nis' => $i->student->nis, 'name' => $i->student->name] : null,
            'type'          => $i->type,
            'depart_at'     => $i->depart_at,
            'return_due_at' => $i->return_due_at,
            'pickup_name'   => $i->pickup_name,
            'reason'        => $i->reason,
            'status'        => $i->status,
            'submitted_as'  => $i->submitted_as,
            'submitted_by'  => $i->submitter?->name,
            'decided_by'    => $i->decider?->name,
            'out_at'        => $i->out_at,
            'in_at'         => $i->in_at,
            'late_minutes'  => (int) $i->late_minutes,
        ];
    }
}
