<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\DormResident;
use App\Models\School\DormRoom;
use App\Models\School\Dormitory;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\DormitoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Asrama, kamar, dan penghuni (tahap S4a-2).
 *
 *   GET  dormitories                    daftar asrama + kamar + keterisian
 *   POST dormitories                    tambah asrama
 *   PUT  dormitories/{id}               ubah asrama (jam malam, musyrif, aktif)
 *   POST dormitories/{id}/rooms         tambah kamar
 *   PUT  dorm-rooms/{id}                ubah kamar
 *   GET  dormitories/{id}/residents     penghuni aktif
 *   POST students/{id}/dorm             tempatkan / pindahkan santri ke asrama & kamar
 *   POST students/{id}/dorm/release     santri keluar asrama
 */
class SchoolDormController extends Controller
{
    use ResponsSekolah;

    public function __construct(private DormitoryService $asrama)
    {
    }

    public function index(): JsonResponse
    {
        $daftar = Dormitory::with(['rooms' => fn ($q) => $q->orderBy('name'), 'supervisor:id,name'])->orderBy('name')->get();

        return $this->ok($daftar->map(fn (Dormitory $d) => $this->bentuk($d))->values());
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasi($request, true);
        $d = new Dormitory();
        $d->forceFill($data + ['is_active' => true])->save();

        return $this->ok($this->bentuk($d->fresh(['rooms', 'supervisor'])), "Asrama {$d->name} ditambahkan.", 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $d = Dormitory::findOrFail($id);
        $data = $this->validasi($request, false, $d);
        if (array_key_exists('is_active', $data) && !$data['is_active'] && DormResident::where('dormitory_id', $d->id)->whereNull('end_date')->exists()) {
            return $this->gagal('Asrama masih berpenghuni. Pindahkan atau keluarkan penghuninya dulu.');
        }
        $d->forceFill($data)->save();

        return $this->ok($this->bentuk($d->fresh(['rooms', 'supervisor'])), 'Asrama diperbarui.');
    }

    public function storeRoom(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $d = Dormitory::findOrFail($id);
        $data = $request->validate([
            'name'     => 'required|string|max:50',
            'capacity' => 'sometimes|nullable|integer|min:1|max:500',
        ]);
        if (DormRoom::where('dormitory_id', $d->id)->where('name', trim($data['name']))->exists()) {
            return $this->gagal("Kamar {$data['name']} sudah ada di asrama ini.");
        }
        $k = new DormRoom();
        $k->forceFill($data + ['dormitory_id' => $d->id, 'is_active' => true])->save();

        return $this->ok($this->bentuk($d->fresh(['rooms', 'supervisor'])), "Kamar {$k->name} ditambahkan.", 201);
    }

    public function updateRoom(Request $request, int $roomId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $k = DormRoom::findOrFail($roomId);
        $data = $request->validate([
            'name'      => 'sometimes|string|max:50',
            'capacity'  => 'sometimes|nullable|integer|min:1|max:500',
            'is_active' => 'sometimes|boolean',
        ]);
        $terisi = DormResident::where('dorm_room_id', $k->id)->whereNull('end_date')->count();
        if (!empty($data['capacity']) && $data['capacity'] < $terisi) {
            return $this->gagal("Kapasitas tidak boleh lebih kecil dari penghuni saat ini ({$terisi}).");
        }
        if (array_key_exists('is_active', $data) && !$data['is_active'] && $terisi > 0) {
            return $this->gagal('Kamar masih berpenghuni. Pindahkan penghuninya dulu.');
        }
        if (isset($data['name']) && DormRoom::where('dormitory_id', $k->dormitory_id)->where('name', trim($data['name']))->whereKeyNot($k->id)->exists()) {
            return $this->gagal("Kamar {$data['name']} sudah ada di asrama ini.");
        }
        $k->forceFill($data)->save();

        return $this->ok($this->bentuk(Dormitory::with(['rooms', 'supervisor:id,name'])->findOrFail($k->dormitory_id)), 'Kamar diperbarui.');
    }

    public function residents(int $id): JsonResponse
    {
        $d = Dormitory::findOrFail($id);
        $daftar = DormResident::where('dormitory_id', $d->id)->whereNull('end_date')
            ->with(['student:id,nis,name,gender,current_class_id', 'student.currentClass:id,name', 'room:id,name'])
            ->get()
            ->map(fn (DormResident $r) => [
                'student_id' => $r->student_id,
                'nis'        => $r->student?->nis,
                'name'       => $r->student?->name,
                'gender'     => $r->student?->gender,
                'class'      => $r->student?->currentClass?->name,
                'room'       => $r->room ? ['id' => $r->room->id, 'name' => $r->room->name] : null,
                'start_date' => $r->start_date?->toDateString(),
            ])->sortBy('name')->values();

        return $this->ok($daftar);
    }

    public function assign(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'dormitory_id' => 'required|integer',
            'room_id'      => 'sometimes|nullable|integer',
            'date'         => 'sometimes|nullable|date_format:Y-m-d',
            'notes'        => 'sometimes|nullable|string|max:255',
        ]);
        $siswa = Student::findOrFail($studentId);
        $asrama = Dormitory::findOrFail($data['dormitory_id']);
        $kamar = !empty($data['room_id']) ? DormRoom::findOrFail($data['room_id']) : null;

        $r = $this->asrama->assign($siswa, $asrama, $kamar, $data['date'] ?? null, $data['notes'] ?? null);

        return $this->ok([
            'student_id' => $siswa->id,
            'dormitory'  => ['id' => $asrama->id, 'name' => $asrama->name],
            'room'       => $kamar ? ['id' => $kamar->id, 'name' => $kamar->name] : null,
            'start_date' => $r->start_date?->toDateString(),
        ], "{$siswa->name} ditempatkan di {$asrama->name}" . ($kamar ? " kamar {$kamar->name}" : '') . '.');
    }

    public function release(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['date' => 'sometimes|nullable|date_format:Y-m-d']);
        $siswa = Student::findOrFail($studentId);
        if (!$this->asrama->current($siswa)) {
            return $this->gagal("{$siswa->name} tidak sedang menghuni asrama.");
        }
        $this->asrama->release($siswa, $data['date'] ?? null);

        return $this->ok(['student_id' => $siswa->id], "{$siswa->name} keluar dari asrama.");
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function validasi(Request $request, bool $baru, ?Dormitory $d = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id'     => 'sometimes|nullable|integer',
            'name'               => "{$wajib}|string|max:100",
            'gender'             => ['sometimes', 'nullable', Rule::in(['L', 'P'])],
            'supervisor_user_id' => 'sometimes|nullable|integer',
            'curfew_time'        => 'sometimes|nullable|date_format:H:i',
            'is_active'          => 'sometimes|boolean',
        ]);

        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        if (!empty($data['supervisor_user_id'])) {
            $ok = User::where('id', $data['supervisor_user_id'])->where('company_id', $this->lembagaId())
                ->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->exists();
            if (!$ok) {
                throw new \DomainException('Musyrif / pengasuh harus pegawai aktif sekolah ini.');
            }
        }
        if (isset($data['name']) && Dormitory::where('name', trim($data['name']))->when($d, fn ($q) => $q->whereKeyNot($d->id))->exists()) {
            throw new \DomainException("Asrama {$data['name']} sudah ada.");
        }
        if (array_key_exists('curfew_time', $data)) {
            $data['curfew_time'] = $this->jam($data['curfew_time']);
        }

        return $data;
    }

    private function bentuk(Dormitory $d): array
    {
        $terisi = DormResident::where('dormitory_id', $d->id)->whereNull('end_date')
            ->selectRaw('dorm_room_id, COUNT(*) as n')->groupBy('dorm_room_id')->pluck('n', 'dorm_room_id');

        return [
            'id'             => $d->id,
            'school_unit_id' => $d->school_unit_id,
            'name'           => $d->name,
            'gender'         => $d->gender,
            'curfew_time'    => $d->curfew_time ? substr((string) $d->curfew_time, 0, 5) : null,
            'supervisor'     => $d->supervisor ? ['id' => $d->supervisor->id, 'name' => $d->supervisor->name] : null,
            'is_active'      => (bool) $d->is_active,
            'residents'      => (int) $terisi->sum(),
            'rooms'          => $d->rooms->map(fn (DormRoom $k) => [
                'id'        => $k->id,
                'name'      => $k->name,
                'capacity'  => $k->capacity,
                'occupied'  => (int) ($terisi[$k->id] ?? 0),
                'is_active' => (bool) $k->is_active,
            ])->values()->all(),
        ];
    }
}
