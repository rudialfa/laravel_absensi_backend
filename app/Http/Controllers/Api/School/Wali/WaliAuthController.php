<?php

namespace App\Http\Controllers\Api\School\Wali;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\Guardian;
use App\Models\User;
use App\Services\School\GuardianAccountService;
use App\Services\School\GuardianActivationService;
use App\Support\School\AuditContext;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * S4c: login & akun wali murid.   Prefix: /api/wali/v1
 *
 *   POST activate   nomor HP + kode aktivasi dari sekolah (+ password) -> token
 *   POST login      nomor HP + password -> token (HP lain TIDAK dikeluarkan; ayah & ibu boleh login bersamaan)
 *   POST logout     keluar dari HP ini saja
 *   GET  me         profil + daftar anak (bisa dari beberapa sekolah)
 *   POST password   ganti password
 *   POST devices    daftarkan token FCM HP ini       DELETE devices   lepas token FCM
 */
class WaliAuthController extends Controller
{
    use ResponsSekolah;

    public function __construct(private GuardianAccountService $akun) {}

    public function activate(Request $request, GuardianActivationService $aktivasi): JsonResponse
    {
        $data = $request->validate([
            'phone'       => 'required|string|max:20',
            'code'        => 'required|string|max:20',
            'password'    => 'required|string|max:100',
            'device_name' => 'nullable|string|max:60',
        ]);

        try {
            $hp = Guardian::normalizePhone($data['phone']);
        } catch (InvalidArgumentException $e) {
            return $this->gagal($e->getMessage());
        }

        $ada = $this->akunWali($hp);
        if ($ada) {
            // Nomor ini sudah punya akun (mis. anak lain di sekolah lain): password lama wajib, tidak diganti.
            if (!Hash::check($data['password'], $ada->password)) {
                return $this->gagal('Nomor HP ini sudah punya akun wali. Masukkan password akun yang sudah ada.', 422, ['code' => 'AKUN_SUDAH_ADA']);
            }
        } else {
            $request->validate(['password' => 'min:8|confirmed']);
        }

        try {
            $user = AuditContext::run('api', null, fn () => $aktivasi->activate($hp, $data['code'], $ada ? null : $data['password']));
        } catch (DomainException $e) {
            return $this->gagal($e->getMessage(), 422, ['code' => 'KODE_SALAH']);
        }

        if (!$user->is_active) {
            return $this->gagal('Akun wali ini dinonaktifkan. Hubungi sekolah.', 403, ['code' => 'AKUN_NONAKTIF']);
        }

        return $this->ok($this->sesi($user, $this->akun->buatToken($user, $data['device_name'] ?? null)), 'Aktivasi berhasil.', 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone'       => 'required|string|max:20',
            'password'    => 'required|string|max:100',
            'device_name' => 'nullable|string|max:60',
        ]);

        try {
            $hp = Guardian::normalizePhone($data['phone']);
        } catch (InvalidArgumentException) {
            $hp = null;
        }
        $user = $hp ? $this->akunWali($hp) : null;

        if (!$user || !Hash::check($data['password'], $user->password)) {
            return $this->gagal('Nomor HP atau password salah.', 401, ['code' => 'LOGIN_GAGAL']);
        }
        if (!$user->is_active) {
            return $this->gagal('Akun wali ini dinonaktifkan. Hubungi sekolah.', 403, ['code' => 'AKUN_NONAKTIF']);
        }

        return $this->ok($this->sesi($user, $this->akun->buatToken($user, $data['device_name'] ?? null)), 'Login berhasil.');
    }

    public function logout(Request $request): JsonResponse
    {
        $data = $request->validate(['fcm_token' => 'nullable|string|max:255']);
        $this->akun->keluar($request->user(), $this->tokenId($request), $data['fcm_token'] ?? null);

        return $this->ok(null, 'Sudah keluar dari HP ini.');
    }

    public function me(Request $request): JsonResponse
    {
        $u = $request->user();

        return $this->ok([
            'user'     => $this->profil($u),
            'children' => $this->akun->daftarAnak($u),
        ]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password'      => 'required|string',
            'password'              => 'required|string|min:8|max:100|confirmed',
            'logout_other_devices'  => 'nullable|boolean',
        ]);
        $u = $request->user();
        if (!Hash::check($data['current_password'], $u->password)) {
            return $this->gagal('Password lama tidak sesuai.');
        }
        $u->password = $data['password']; // cast "hashed" di model User
        $u->save();

        $keluar = !empty($data['logout_other_devices']) ? $this->akun->keluarkanSesiLain($u, $this->tokenId($request)) : 0;

        return $this->ok(['other_sessions_closed' => $keluar], 'Password berhasil diganti.');
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'fcm_token'   => 'required|string|max:255',
            'platform'    => 'nullable|in:android,ios,web',
            'device_name' => 'nullable|string|max:100',
        ]);
        $hp = $this->akun->daftarHp($request->user(), $this->tokenId($request), trim($data['fcm_token']), $data['platform'] ?? null, $data['device_name'] ?? null);

        return $this->ok(['id' => $hp->id, 'platform' => $hp->platform, 'device_name' => $hp->device_name], 'HP terdaftar untuk notifikasi.');
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['fcm_token' => 'required|string|max:255']);
        $n = \App\Models\School\GuardianDevice::where('user_id', $request->user()->id)->where('fcm_token', trim($data['fcm_token']))->delete();

        return $this->ok(['removed' => $n], $n ? 'HP dilepas dari notifikasi.' : 'HP ini memang tidak terdaftar.');
    }

    // =================================================================

    private function akunWali(string $hp): ?User
    {
        return User::where('role', 'wali')->whereNull('company_id')->where('phone', $hp)->first();
    }

    private function tokenId(Request $request): ?int
    {
        $t = $request->user()?->currentAccessToken();

        return $t && isset($t->id) ? (int) $t->id : null;
    }

    private function sesi(User $u, string $token): array
    {
        return [
            'token'    => $token,
            'user'     => $this->profil($u),
            'context'  => ['app_type' => 'school', 'role' => 'wali', 'dashboard' => 'school.wali'],
            'children' => $this->akun->daftarAnak($u),
        ];
    }

    private function profil(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'role' => 'wali'];
    }
}
