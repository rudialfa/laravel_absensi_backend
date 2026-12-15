<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\User;
use App\Support\School\Biodata;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Pegawai sekolah: admin, kepsek, guru, staf, musyrif (tahap S4a).
 *
 *   GET  staff                        daftar (q, role, active)
 *   GET  staff/{userId}               detail
 *   POST staff                        tambah pegawai + akun login (password awal ditampilkan sekali)
 *   PUT  staff/{userId}               ubah data / peran
 *   POST staff/{userId}/deactivate    nonaktifkan (semua sesi login dicabut)
 *   POST staff/{userId}/activate      aktifkan lagi
 *   POST staff/{userId}/reset-password  buat password baru (ditampilkan sekali, sesi lama dicabut)
 */
class SchoolStaffController extends Controller
{
    use ResponsSekolah;

    private const KOLOM_STAF = ['school_unit_id', 'nip', 'nik', 'nuptk', 'gender', 'birth_place', 'birth_date', 'religion',
        'education_level', 'position', 'employment_status', 'joined_at'];

    public function index(Request $request): JsonResponse
    {
        $q = User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->orderBy('name');
        if ($request->filled('role')) {
            $q->where('role', $request->query('role'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }
        if ($request->filled('q')) {
            $cari = '%' . trim((string) $request->query('q')) . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $cari)->orWhere('email', 'like', $cari)->orWhere('phone', 'like', $cari));
        }

        $hal = $q->paginate($this->perHalaman($request));
        $staf = SchoolStaff::whereIn('user_id', $hal->getCollection()->pluck('id'))->get()->keyBy('user_id');
        $hal->getCollection()->transform(fn (User $u) => $this->bentuk($u, $staf[$u->id] ?? null));

        return $this->ok($hal);
    }

    public function show(int $userId): JsonResponse
    {
        $u = $this->cari($userId);

        return $this->ok($this->bentuk($u, SchoolStaff::where('user_id', $u->id)->first(), true));
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate($this->aturan(true));
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        $sandi = Str::random(10);

        $user = DB::transaction(function () use ($data, $sandi) {
            $u = new User();
            $u->forceFill([
                'name'       => $data['name'],
                'email'      => $data['email'],
                'phone'      => $data['phone'] ?? null,
                'role'       => $data['role'],
                'company_id' => $this->lembagaId(),
                'is_active'  => true,
                'password'   => Hash::make($sandi),
            ])->save();

            $staf = new SchoolStaff();
            $staf->forceFill(array_intersect_key($data, array_flip(self::KOLOM_STAF)) + ['user_id' => $u->id, 'is_active' => true])->save();

            return $u;
        });

        $hasil = $this->bentuk($user->fresh(), SchoolStaff::where('user_id', $user->id)->first(), true);
        $hasil['initial_password'] = $sandi;

        return $this->ok($hasil, 'Pegawai ditambahkan. Password awal hanya ditampilkan sekali; minta pegawai menggantinya setelah login.', 201);
    }

    public function update(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $u = $this->cari($userId);
        $data = $request->validate($this->aturan(false, $u));
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }

        if (isset($data['role']) && $data['role'] !== 'admin' && $u->role === 'admin') {
            if ($u->id === $request->user()->id) {
                return $this->gagal('Anda tidak bisa menurunkan peran akun Anda sendiri.');
            }
            if ($this->jumlahAdminAktif() <= 1) {
                return $this->gagal('Sekolah harus punya minimal satu admin aktif.');
            }
        }

        DB::transaction(function () use ($u, $data) {
            $u->forceFill(array_intersect_key($data, array_flip(['name', 'email', 'phone', 'role'])))->save();
            $staf = SchoolStaff::where('user_id', $u->id)->first() ?? (new SchoolStaff())->forceFill(['user_id' => $u->id, 'is_active' => (bool) $u->is_active]);
            $staf->forceFill(array_intersect_key($data, array_flip(self::KOLOM_STAF)))->save();
        });

        return $this->ok($this->bentuk($u->fresh(), SchoolStaff::where('user_id', $u->id)->first(), true), 'Data pegawai diperbarui.');
    }

    public function deactivate(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $u = $this->cari($userId);
        if ($u->id === $request->user()->id) {
            return $this->gagal('Anda tidak bisa menonaktifkan akun Anda sendiri.');
        }
        if ($u->role === 'admin' && $u->is_active && $this->jumlahAdminAktif() <= 1) {
            return $this->gagal('Sekolah harus punya minimal satu admin aktif.');
        }

        DB::transaction(function () use ($u) {
            $u->forceFill(['is_active' => false, 'fcm_token' => null])->save();
            $u->tokens()->delete();
            SchoolStaff::where('user_id', $u->id)->first()?->forceFill(['is_active' => false])->save();
        });

        return $this->ok($this->bentuk($u->fresh(), SchoolStaff::where('user_id', $u->id)->first()), "Akun {$u->name} dinonaktifkan dan semua sesi login dicabut.");
    }

    public function activate(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $u = $this->cari($userId);
        DB::transaction(function () use ($u) {
            $u->forceFill(['is_active' => true])->save();
            SchoolStaff::where('user_id', $u->id)->first()?->forceFill(['is_active' => true])->save();
        });

        return $this->ok($this->bentuk($u->fresh(), SchoolStaff::where('user_id', $u->id)->first()), "Akun {$u->name} diaktifkan.");
    }

    public function resetPassword(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $u = $this->cari($userId);
        $sandi = Str::random(10);
        $u->forceFill(['password' => Hash::make($sandi)])->save();
        $u->tokens()->delete();

        return $this->ok(['user_id' => $u->id, 'name' => $u->name, 'new_password' => $sandi],
            'Password baru dibuat dan semua sesi login lama dicabut. Password hanya ditampilkan sekali.');
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function cari(int $userId): User
    {
        return User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->findOrFail($userId);
    }

    private function jumlahAdminAktif(): int
    {
        return User::where('company_id', $this->lembagaId())->where('role', 'admin')->where('is_active', true)->count();
    }

    private function aturan(bool $baru, ?User $u = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $email = Rule::unique('users', 'email');
        if ($u) {
            $email->ignore($u->id);
        }

        return [
            'name'              => "{$wajib}|string|max:255",
            'email'             => [$wajib, 'email', 'max:255', $email],
            'phone'             => 'sometimes|nullable|string|max:20',
            'role'              => [$wajib, Rule::in(SchoolStaff::ROLES)],
            'school_unit_id'    => 'sometimes|nullable|integer',
            'nip'               => 'sometimes|nullable|string|max:30',
            'nik'               => 'sometimes|nullable|string|max:20',
            'nuptk'             => 'sometimes|nullable|string|max:20',
            'gender'            => ['sometimes', 'nullable', Rule::in(['L', 'P'])],
            'birth_place'       => 'sometimes|nullable|string|max:100',
            'birth_date'        => 'sometimes|nullable|date_format:Y-m-d',
            'religion'          => 'sometimes|nullable|string|max:20',
            'education_level'   => 'sometimes|nullable|string|max:10',
            'position'          => 'sometimes|nullable|string|max:100',
            'employment_status' => 'sometimes|nullable|string|max:30',
            'joined_at'         => 'sometimes|nullable|date_format:Y-m-d',
        ];
    }

    private function bentuk(User $u, ?SchoolStaff $s, bool $lengkap = false): array
    {
        $data = [
            'user_id'   => $u->id,
            'name'      => $u->name,
            'email'     => $u->email,
            'phone'     => $u->phone,
            'role'      => $u->role,
            'is_active' => (bool) $u->is_active,
            'unit_id'   => $s?->school_unit_id,
            'nip'       => $s?->nip,
            'position'  => $s?->position,
        ];
        if ($lengkap && $s) {
            foreach (['nuptk', 'gender', 'birth_place', 'birth_date', 'religion', 'education_level', 'employment_status', 'joined_at'] as $k) {
                $data[$k] = $s->{$k};
            }
            $data['nik'] = Biodata::samarkan($s->nik);
        }

        return $data;
    }
}
