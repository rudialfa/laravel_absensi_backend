<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyShiftController;
use App\Http\Controllers\Api\HrCompany\HrCompanyShiftGroupAssignmentController;
use App\Http\Controllers\Api\HrCompany\HrCompanyShiftGroupController;
use App\Http\Controllers\Api\HrCompany\HrCompanyShiftGroupUserController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Shift;
use App\Models\ShiftGroup;
use App\Models\ShiftGroupAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * W2: shift, grup shift, anggota grup, dan jadwal shift per grup (web HR).
 * Urutan penentuan shift karyawan (AttendanceRuleService): shift khusus karyawan -> jadwal shift grupnya -> shift default perusahaan.
 */
class HrShiftController extends Controller
{
    use PakaiApi;

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function shift(Request $request, int $id): Shift
    {
        return Shift::where('company_id', $this->cid($request))->findOrFail($id);
    }

    private function grup(Request $request, int $id): ShiftGroup
    {
        return ShiftGroup::where('company_id', $this->cid($request))->findOrFail($id);
    }

    /** Berapa kali shift masih dipakai (jadwal grup, shift khusus aktif, absen tercatat). */
    public static function pemakaian(int $shiftId): array
    {
        return [
            'grup' => DB::table('shift_group_assignments')->where('shift_id', $shiftId)->whereNull('deleted_at')->count(),
            'khusus' => DB::table('user_shift_overrides')->where('shift_id', $shiftId)->whereNull('deleted_at')->where('status', 'active')->count(),
            'absen' => Schema::hasColumn('attendances', 'shift_id') ? DB::table('attendances')->where('shift_id', $shiftId)->count() : 0,
        ];
    }

    private function cekShift(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'grace_period_minutes' => ['nullable', 'integer', 'min:0', 'max:180'],
        ], ['start_time.date_format' => 'Jam masuk tidak valid.', 'end_time.date_format' => 'Jam pulang tidak valid.'],
            ['name' => 'nama shift', 'start_time' => 'jam masuk', 'end_time' => 'jam pulang', 'grace_period_minutes' => 'toleransi']);

        return [
            'name' => trim((string) $request->input('name')),
            'start_time' => (string) $request->input('start_time'),
            'end_time' => (string) $request->input('end_time'),
            'grace_period_minutes' => (int) ($request->input('grace_period_minutes') ?? 15),
        ];
    }

    // ---------------------------------------------------------------- SHIFT

    public function index(Request $request)
    {
        $cid = $this->cid($request);
        $hari = Carbon::today()->toDateString();
        $shifts = Shift::where('company_id', $cid)->orderByDesc('is_default')->orderBy('start_time')->get();
        $grup = ShiftGroup::where('company_id', $cid)->withCount('users')->orderBy('name')->get();
        $berlaku = ShiftGroupAssignment::with('shift:id,name,start_time,end_time')->where('company_id', $cid)
            ->whereIn('shift_group_id', $grup->pluck('id'))->where('start_date', '<=', $hari)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $hari))
            ->orderByDesc('start_date')->get()->unique('shift_group_id')->keyBy('shift_group_id');

        return view('pages.hr.shifts.index', [
            'shifts' => $shifts,
            'pakai' => $shifts->mapWithKeys(fn ($s) => [$s->id => self::pemakaian((int) $s->id)]),
            'grup' => $grup,
            'berlaku' => $berlaku,
        ]);
    }

    public function store(Request $request)
    {
        $isi = $this->cekShift($request) + ['is_default' => $request->boolean('is_default')];

        return $this->selesai($this->api($request, HrCompanyShiftController::class, 'store', [], $isi), route('hr.shifts.index'), 'Shift dibuat.');
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.hr.shifts.edit', ['s' => $this->shift($request, $id), 'pakai' => self::pemakaian($id)]);
    }

    /** Status default TIDAK diubah dari form ini (pakai tombol "Jadikan default"), supaya perusahaan tidak kehilangan shift default. */
    public function update(Request $request, int $id)
    {
        $this->shift($request, $id);
        $isi = $this->cekShift($request);
        $request->request->remove('is_default');

        return $this->selesai($this->api($request, HrCompanyShiftController::class, 'update', ['id' => $id], $isi), route('hr.shifts.index'), 'Shift disimpan.');
    }

    public function setDefault(Request $request, int $id)
    {
        $this->shift($request, $id);

        return $this->selesai($this->api($request, HrCompanyShiftController::class, 'setDefault', ['id' => $id]), route('hr.shifts.index'), 'Shift default diganti.');
    }

    public function destroy(Request $request, int $id)
    {
        $s = $this->shift($request, $id);
        if ($s->is_default) {
            return back()->with('error', 'Shift default tidak bisa dihapus. Jadikan shift lain default dulu.');
        }
        $p = self::pemakaian($id);
        if (array_sum($p) > 0) {
            return back()->with('error', "Shift \"{$s->name}\" masih dipakai ({$p['grup']} jadwal grup, {$p['khusus']} shift khusus, {$p['absen']} catatan absen), jadi tidak dihapus supaya riwayat tetap benar.");
        }

        return $this->selesai($this->api($request, HrCompanyShiftController::class, 'destroy', ['id' => $id]), route('hr.shifts.index'), 'Shift dihapus.');
    }

    // ---------------------------------------------------------------- GRUP

    public function groupStore(Request $request)
    {
        return $this->selesai($this->api($request, HrCompanyShiftGroupController::class, 'store', [], [
            'name' => $this->pilihan($request, 'name'), 'description' => $this->pilihan($request, 'description'),
        ]), route('hr.shifts.index'), 'Grup shift dibuat.');
    }

    public function groupShow(Request $request, int $id)
    {
        $g = $this->grup($request, $id);
        $anggota = $g->users()->orderBy('users.name')->get(['users.id', 'users.name', 'users.position', 'users.department', 'users.is_active']);

        return view('pages.hr.shifts.group', [
            'g' => $g,
            'anggota' => $anggota,
            'calon' => User::where('company_id', $g->company_id)->where('role', 'employee')->where('is_active', true)
                ->whereNotIn('id', $anggota->pluck('id'))->orderBy('name')->get(['id', 'name', 'position', 'department']),
            'jadwal' => ShiftGroupAssignment::with('shift:id,name,start_time,end_time')->where('company_id', $g->company_id)
                ->where('shift_group_id', $g->id)->orderByDesc('start_date')->get(),
            'shifts' => Shift::where('company_id', $g->company_id)->orderByDesc('is_default')->orderBy('start_time')->get(),
        ]);
    }

    public function groupUpdate(Request $request, int $id)
    {
        $this->grup($request, $id);

        return $this->selesai($this->api($request, HrCompanyShiftGroupController::class, 'update', ['id' => $id], [
            'name' => $this->pilihan($request, 'name'), 'description' => $this->pilihan($request, 'description'),
        ]), route('hr.shifts.groups.show', $id), 'Grup shift disimpan.');
    }

    /** Hapus grup: jadwal shift grup ikut dihapus & anggota dilepas, supaya shift grup tidak lagi berlaku diam-diam. */
    public function groupDestroy(Request $request, int $id)
    {
        $g = $this->grup($request, $id);
        DB::transaction(function () use ($g) {
            ShiftGroupAssignment::where('shift_group_id', $g->id)->get()->each->delete();
            $g->users()->detach();
            $g->delete();
        });

        return redirect()->route('hr.shifts.index')->with('success', "Grup \"{$g->name}\" dihapus. Anggotanya kembali memakai shift default (kecuali yang punya shift khusus).");
    }

    public function attach(Request $request, int $id)
    {
        $g = $this->grup($request, $id);
        $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')->where('company_id', $g->company_id)->where('role', 'employee')],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], ['user_ids.required' => 'Pilih minimal satu karyawan.', 'user_ids.*.exists' => 'Ada karyawan yang tidak valid.']);

        return $this->selesai($this->api($request, HrCompanyShiftGroupUserController::class, 'attach', ['id' => $id], [
            'user_ids' => array_map('intval', (array) $request->input('user_ids')),
            'start_date' => $this->pilihan($request, 'start_date'), 'end_date' => $this->pilihan($request, 'end_date'),
        ]), route('hr.shifts.groups.show', $id), 'Anggota ditambahkan.');
    }

    public function detach(Request $request, int $id, int $userId)
    {
        $this->grup($request, $id);

        return $this->selesai($this->api($request, HrCompanyShiftGroupUserController::class, 'detach', ['id' => $id], [
            'user_ids' => [$userId],
        ]), route('hr.shifts.groups.show', $id), 'Anggota dikeluarkan dari grup.');
    }

    private function isiJadwal(Request $request): array
    {
        $request->validate(['shift_id' => ['required', 'integer', Rule::exists('shifts', 'id')->where('company_id', $this->cid($request))]],
            ['shift_id.required' => 'Pilih shift.', 'shift_id.exists' => 'Shift tidak ditemukan.']);

        return [
            'shift_id' => (int) $request->input('shift_id'), 'start_date' => $this->pilihan($request, 'start_date'),
            'end_date' => $this->pilihan($request, 'end_date'), 'note' => $this->pilihan($request, 'note'),
            'notify' => $request->boolean('notify'),
        ];
    }

    public function assignmentStore(Request $request, int $id)
    {
        $this->grup($request, $id);

        return $this->selesai($this->api($request, HrCompanyShiftGroupAssignmentController::class, 'store', ['groupId' => $id], $this->isiJadwal($request)),
            route('hr.shifts.groups.show', $id), 'Jadwal shift grup disimpan.');
    }

    public function assignmentEdit(Request $request, int $id)
    {
        $a = ShiftGroupAssignment::where('company_id', $this->cid($request))->findOrFail($id);

        return view('pages.hr.shifts.assignment', [
            'a' => $a,
            'g' => $this->grup($request, (int) $a->shift_group_id),
            'shifts' => Shift::where('company_id', $a->company_id)->orderByDesc('is_default')->orderBy('start_time')->get(),
        ]);
    }

    public function assignmentUpdate(Request $request, int $id)
    {
        $a = ShiftGroupAssignment::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesai($this->api($request, HrCompanyShiftGroupAssignmentController::class, 'update', ['id' => $id], $this->isiJadwal($request)),
            route('hr.shifts.groups.show', $a->shift_group_id), 'Jadwal shift grup disimpan.');
    }

    public function assignmentDestroy(Request $request, int $id)
    {
        $a = ShiftGroupAssignment::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesai($this->api($request, HrCompanyShiftGroupAssignmentController::class, 'destroy', ['id' => $id]),
            route('hr.shifts.groups.show', $a->shift_group_id), 'Jadwal shift grup dihapus.');
    }
}
