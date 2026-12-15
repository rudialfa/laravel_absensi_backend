<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\ActivityMember;
use App\Models\School\ActivitySchedule;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\ActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kegiatan / ekskul / ibadah / upacara (tahap S4a-2).
 *
 *   GET    activities                          daftar kegiatan
 *   GET    activities/{id}                     detail (jadwal, kelas, perangkat, jumlah anggota)
 *   POST   activities                          tambah kegiatan
 *   PUT    activities/{id}                     ubah / nonaktifkan kegiatan
 *   POST   activities/{id}/schedules           tambah jadwal kegiatan
 *   PUT    activity-schedules/{id}             ubah jadwal kegiatan
 *   DELETE activity-schedules/{id}             hapus jadwal kegiatan
 *   GET    activities/{id}/members             anggota aktif
 *   POST   activities/{id}/members             tambah anggota: {"student_ids":[..], "joined_at":"Y-m-d"}
 *   DELETE activities/{id}/members/{studentId} keluarkan anggota
 *   POST   activities/{id}/classes             hubungkan kelas (cakupan kelas)
 *   DELETE activities/{id}/classes/{classId}   lepas kelas
 *   POST   activities/{id}/devices             hubungkan perangkat mode kegiatan
 *   DELETE activities/{id}/devices/{deviceId}  lepas perangkat
 */
class SchoolActivityController extends Controller
{
    use ResponsSekolah;

    public function __construct(private ActivityService $kegiatan)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = SchoolActivity::query()->with(['schedules', 'supervisor:id,name'])->orderBy('name');
        if ($request->filled('category')) {
            $q->where('category', $request->query('category'));
        }
        if ($request->filled('unit_id')) {
            $q->where(fn ($w) => $w->where('school_unit_id', (int) $request->query('unit_id'))->orWhereNull('school_unit_id'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }

        return $this->ok($q->get()->map(fn (SchoolActivity $k) => $this->bentuk($k))->values());
    }

    public function show(int $id): JsonResponse
    {
        return $this->ok($this->bentuk(SchoolActivity::with(['schedules', 'supervisor:id,name'])->findOrFail($id), true));
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasi($request, true);
        $k = new SchoolActivity();
        $k->forceFill($data + ['is_active' => true])->save();

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), "Kegiatan {$k->name} ditambahkan.", 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $data = $this->validasi($request, false, $k);
        $k->forceFill($data)->save();

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), 'Kegiatan diperbarui.');
    }

    // ---------------- Jadwal kegiatan ----------------

    public function storeSchedule(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $data = $this->validasiJadwal($request, true);
        $j = new ActivitySchedule();
        $j->forceFill($data + ['school_activity_id' => $k->id])->save();

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), 'Jadwal kegiatan ditambahkan.', 201);
    }

    public function updateSchedule(Request $request, int $scheduleId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $j = ActivitySchedule::findOrFail($scheduleId);
        $j->forceFill($this->validasiJadwal($request, false))->save();

        return $this->ok($this->bentuk(SchoolActivity::with(['schedules', 'supervisor:id,name'])->findOrFail($j->school_activity_id), true), 'Jadwal kegiatan diperbarui.');
    }

    public function destroySchedule(Request $request, int $scheduleId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $j = ActivitySchedule::findOrFail($scheduleId);
        $kegiatanId = $j->school_activity_id;
        $j->delete();

        return $this->ok($this->bentuk(SchoolActivity::with(['schedules', 'supervisor:id,name'])->findOrFail($kegiatanId), true), 'Jadwal kegiatan dihapus.');
    }

    // ---------------- Anggota ----------------

    public function members(int $id): JsonResponse
    {
        $k = SchoolActivity::findOrFail($id);

        return $this->ok($this->daftarAnggota($k));
    }

    public function addMembers(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $data = $request->validate([
            'student_ids'   => 'required|array|min:1|max:500',
            'student_ids.*' => 'integer|distinct',
            'joined_at'     => 'sometimes|nullable|date_format:Y-m-d',
        ]);

        $siswa = Student::whereIn('id', $data['student_ids'])->get();
        if ($siswa->count() !== count($data['student_ids'])) {
            return $this->gagal('Sebagian siswa tidak ditemukan di sekolah ini.', 404);
        }
        $tidakAktif = $siswa->where('status', '!=', 'aktif')->pluck('name');
        if ($tidakAktif->isNotEmpty()) {
            return $this->gagal('Siswa tidak aktif tidak bisa ditambahkan: ' . $tidakAktif->implode(', ') . '.');
        }

        DB::transaction(fn () => $siswa->each(fn (Student $s) => $this->kegiatan->addMember($k, $s, $data['joined_at'] ?? null)));

        return $this->ok($this->daftarAnggota($k), $siswa->count() . ' anggota ditambahkan.', 201);
    }

    public function removeMember(Request $request, int $id, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $siswa = Student::withTrashed()->findOrFail($studentId);
        $this->kegiatan->removeMember($k, $siswa, $request->input('date'));

        return $this->ok($this->daftarAnggota($k), "{$siswa->name} dikeluarkan dari kegiatan.");
    }

    // ---------------- Kelas & perangkat ----------------

    public function attachClass(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $kelas = SchoolClass::findOrFail((int) $request->validate(['class_id' => 'required|integer'])['class_id']);
        if ($k->participant_scope !== 'kelas') {
            return $this->gagal('Kelas hanya bisa dihubungkan ke kegiatan dengan cakupan peserta "kelas".');
        }
        $this->kegiatan->attachClass($k, $kelas);

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), "Kelas {$kelas->name} dihubungkan.");
    }

    public function detachClass(Request $request, int $id, int $classId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $k->classes()->detach($classId);

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), 'Kelas dilepas dari kegiatan.');
    }

    public function attachDevice(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $alat = SchoolDevice::findOrFail((int) $request->validate(['device_id' => 'required|integer'])['device_id']);
        $this->kegiatan->attachDevice($k, $alat);

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), "Perangkat {$alat->name} dihubungkan.");
    }

    public function detachDevice(Request $request, int $id, int $deviceId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $k->devices()->detach($deviceId);

        return $this->ok($this->bentuk($k->fresh(['schedules', 'supervisor']), true), 'Perangkat dilepas dari kegiatan.');
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function validasi(Request $request, bool $baru, ?SchoolActivity $k = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id'      => 'sometimes|nullable|integer',
            'name'                => "{$wajib}|string|max:150",
            'category'            => [$wajib, Rule::in(SchoolActivity::CATEGORIES)],
            'participant_scope'   => ['sometimes', Rule::in(SchoolActivity::SCOPES)],
            'is_mandatory'        => 'sometimes|boolean',
            'skip_holidays'       => 'sometimes|boolean',
            'open_before_minutes' => 'sometimes|integer|min:0|max:240',
            'late_after_minutes'  => 'sometimes|integer|min:0|max:240',
            'supervisor_user_id'  => 'sometimes|nullable|integer',
            'is_active'           => 'sometimes|boolean',
        ]);

        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        if (!empty($data['supervisor_user_id'])) {
            $ok = User::where('id', $data['supervisor_user_id'])->where('company_id', $this->lembagaId())
                ->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->exists();
            if (!$ok) {
                throw new \DomainException('Pembina harus pegawai aktif sekolah ini.');
            }
        }
        if (isset($data['name']) && SchoolActivity::where('name', $data['name'])->when($k, fn ($q) => $q->whereKeyNot($k->id))->exists()) {
            throw new \DomainException("Kegiatan {$data['name']} sudah ada.");
        }

        return $data;
    }

    private function validasiJadwal(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';

        return $request->validate([
            'day_of_week' => 'sometimes|nullable|integer|min:1|max:7',
            'start_time'  => "{$wajib}|date_format:H:i",
            'end_time'    => "{$wajib}|date_format:H:i",
        ]);
    }

    private function daftarAnggota(SchoolActivity $k): array
    {
        return ActivityMember::where('school_activity_id', $k->id)->whereNull('left_at')
            ->with('student:id,nis,name,current_class_id,status')->get()
            ->map(fn (ActivityMember $m) => [
                'student_id' => $m->student_id,
                'nis'        => $m->student?->nis,
                'name'       => $m->student?->name,
                'joined_at'  => $m->joined_at?->toDateString(),
            ])->sortBy('name')->values()->all();
    }

    private function bentuk(SchoolActivity $k, bool $lengkap = false): array
    {
        $data = [
            'id'                  => $k->id,
            'school_unit_id'      => $k->school_unit_id,
            'name'                => $k->name,
            'category'            => $k->category,
            'participant_scope'   => $k->participant_scope,
            'is_mandatory'        => (bool) $k->is_mandatory,
            'skip_holidays'       => (bool) $k->skip_holidays,
            'open_before_minutes' => (int) $k->open_before_minutes,
            'late_after_minutes'  => (int) $k->late_after_minutes,
            'supervisor'          => $k->supervisor ? ['id' => $k->supervisor->id, 'name' => $k->supervisor->name] : null,
            'is_active'           => (bool) $k->is_active,
            'schedules'           => $k->schedules->sortBy([['day_of_week', 'asc'], ['start_time', 'asc']])->map(fn (ActivitySchedule $j) => [
                'id'          => $j->id,
                'day_of_week' => $j->day_of_week,
                'start_time'  => substr((string) $j->start_time, 0, 5),
                'end_time'    => substr((string) $j->end_time, 0, 5),
            ])->values()->all(),
        ];
        if ($lengkap) {
            $data['member_count'] = ActivityMember::where('school_activity_id', $k->id)->whereNull('left_at')->count();
            $data['classes'] = $k->classes()->get(['school_classes.id', 'school_classes.name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all();
            $data['devices'] = $k->devices()->get(['school_devices.id', 'school_devices.name', 'school_devices.code'])
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'code' => $d->code])->values()->all();
        }

        return $data;
    }
}
