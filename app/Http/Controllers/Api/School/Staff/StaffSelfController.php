<?php

namespace App\Http\Controllers\Api\School\Staff;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolStaff;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Services\School\LeaveRequestService;
use App\Services\School\StaffAppService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * S4d: data diri pegawai sekolah.   Prefix: /api/school/v1/my
 *   GET profile · GET attendance/today · GET attendance?month= · GET leaves · POST leaves · POST leaves/{id}/cancel
 */
class StaffSelfController extends Controller
{
    use ResponsSekolah;

    public function __construct(private StaffAppService $akses) {}

    public function profile(Request $request): JsonResponse
    {
        $u = $request->user();
        $staf = SchoolStaff::with('unit')->where('user_id', $u->id)->first();
        $hariIni = $this->akses->hariIni($u);

        return $this->ok([
            'user'        => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'role' => $u->role, 'image_url' => $u->image_url],
            'staff'       => $staf ? ['nip' => $staf->nip, 'position' => $staf->position, 'unit' => $staf->unit?->name] : null,
            'today'       => $hariIni,
            'homeroom'    => $this->akses->kelasPerwalian($u)->map(fn ($k) => ['id' => $k->id, 'name' => $k->name])->values(),
            'teaches'     => count($this->akses->kelasDiajar($u)) > 0,
            'activities'  => $this->akses->kegiatanBinaan($u)->map(fn ($k) => ['id' => $k->id, 'name' => $k->name])->values(),
            'dormitories' => $this->akses->asramaAsuhan($u)->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->values(),
            'menus'       => [
                'teaching'  => count($this->akses->kelasDiajar($u)) > 0 || $this->akses->pimpinan($u),
                'homeroom'  => $this->akses->kelasPerwalian($u)->isNotEmpty() || $this->akses->pimpinan($u),
                'activity'  => $this->akses->kegiatanBinaan($u)->isNotEmpty(),
                'boarding'  => $this->akses->asramaAsuhan($u)->isNotEmpty(),
                'approvals' => $this->akses->pimpinan($u) || $this->akses->kelasPerwalian($u)->isNotEmpty(),
            ],
        ]);
    }

    public function today(Request $request): JsonResponse
    {
        $u = $request->user();
        $tgl = $this->akses->hariIni($u);
        $a = StaffAttendance::where('user_id', $u->id)->whereDate('date', $tgl)->first();

        return $this->ok(['date' => $tgl, 'attendance' => $a ? $this->bentukAbsen($a) : null,
            'note' => $a ? null : 'Belum ada catatan absen hari ini. Tap kartu di alat absen sekolah.']);
    }

    public function attendance(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => 'nullable|date_format:Y-m']);
        $u = $request->user();
        $bulan = Carbon::createFromFormat('Y-m-d', ($data['month'] ?? substr($this->akses->hariIni($u), 0, 7)) . '-01');
        $baris = StaffAttendance::where('user_id', $u->id)
            ->whereBetween('date', [$bulan->toDateString(), $bulan->copy()->endOfMonth()->toDateString()])
            ->orderBy('date')->get();
        $ringkas = array_fill_keys(StaffAttendance::STATUS, 0);
        foreach ($baris as $a) {
            $ringkas[$a->status] = ($ringkas[$a->status] ?? 0) + 1;
        }

        return $this->ok([
            'month'   => $bulan->format('Y-m'),
            'summary' => $ringkas + ['total_late_minutes' => (int) $baris->sum('late_minutes')],
            'days'    => $baris->map(fn ($a) => $this->bentukAbsen($a))->values(),
        ]);
    }

    public function leaves(Request $request): JsonResponse
    {
        return $this->ok(StaffLeaveRequest::with('decider:id,name')->where('user_id', $request->user()->id)
            ->orderByDesc('start_date')->orderByDesc('id')->limit(50)->get()->map(fn ($i) => $this->bentukIzin($i))->values());
    }

    public function submitLeave(Request $request, LeaveRequestService $izin): JsonResponse
    {
        $data = $request->validate([
            'type'       => ['required', Rule::in(StaffLeaveRequest::TYPES)],
            'start_date' => 'required|date_format:Y-m-d',
            'end_date'   => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'reason'     => 'required|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);
        $lampiran = $request->hasFile('attachment')
            ? $request->file('attachment')->store('school/izin-pegawai/' . $this->lembagaId(), 'local')
            : null;
        try {
            $i = $izin->submitStaffLeave($request->user(), $data['type'], $data['start_date'], $data['end_date'], $data['reason'], $lampiran);
        } catch (\Throwable $e) {
            if ($lampiran) {
                Storage::disk('local')->delete($lampiran);
            }
            throw $e;
        }

        return $this->ok($this->bentukIzin($i->fresh('decider')), 'Izin terkirim, menunggu persetujuan.', 201);
    }

    public function cancelLeave(Request $request, int $id, LeaveRequestService $izin): JsonResponse
    {
        $i = StaffLeaveRequest::where('user_id', $request->user()->id)->findOrFail($id);

        return $this->ok($this->bentukIzin($izin->cancelStaffLeave($request->user(), $i)->fresh('decider')), 'Izin dibatalkan.');
    }

    // =================================================================

    private function bentukAbsen(StaffAttendance $a): array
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

    private function bentukIzin(StaffLeaveRequest $i): array
    {
        return [
            'id'             => $i->id,
            'type'           => $i->type,
            'start_date'     => $i->start_date?->toDateString(),
            'end_date'       => $i->end_date?->toDateString(),
            'reason'         => $i->reason,
            'has_attachment' => (bool) $i->attachment_path,
            'status'         => $i->status,
            'decided_by'     => $i->decider?->name,
            'decided_at'     => $i->decided_at?->toIso8601String(),
            'decision_note'  => $i->decision_note,
            'created_at'     => $i->created_at?->toIso8601String(),
        ];
    }
}
