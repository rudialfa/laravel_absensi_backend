<?php

namespace App\Http\Middleware;

use App\Support\School\AuditContext;
use App\Support\School\SchoolGate;
use App\Support\SchoolContext;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware API sekolah (tahap S4a).   Pemakaian: school.api:admin,kepsek
 *
 * 1. Akun harus milik lembaga bertipe sekolah dan aktif.
 * 2. Peran akun harus salah satu dari daftar parameter.
 * 3. Gerbang langganan sekolah (SchoolGate): terkunci -> 402 / 403 dengan kode yang jelas.
 * 4. SchoolContext diisi lembaga akun -> semua model sekolah otomatis hanya membaca/menulis data sekolah ini.
 * 5. Audit log mencatat sumber "api" dan pengguna yang mengubah.
 * 6. Penolakan dari aturan model/layanan (DomainException / InvalidArgumentException) -> 422 dengan pesan aslinya,
 *    data milik sekolah lain / tidak ada -> 404.
 */
class SchoolApi
{
    public function handle(Request $request, Closure $next, string ...$peran): Response
    {
        $user = $request->user();
        if (!$user) {
            return $this->tolak(401, 'BELUM_LOGIN', 'Silakan login terlebih dahulu.');
        }

        $lembaga = $user->company;
        if (!$lembaga || $lembaga->type !== 'school') {
            return $this->tolak(403, 'BUKAN_SEKOLAH', 'Akun ini bukan akun sekolah.');
        }
        if (!$user->is_active) {
            return $this->tolak(403, 'AKUN_NONAKTIF', 'Akun Anda telah dinonaktifkan. Hubungi admin sekolah.');
        }
        if ($peran && !in_array($user->role, $peran, true)) {
            return $this->tolak(403, 'PERAN_DITOLAK', 'Menu ini hanya untuk ' . implode(' / ', $peran) . ' sekolah.');
        }

        $gerbang = SchoolGate::status((int) $lembaga->id);
        if (!$gerbang['boleh']) {
            $nonaktif = $gerbang['kode'] === SchoolGate::NONAKTIF;

            return response()->json([
                'status'    => false,
                'success'   => false,
                'code'      => $nonaktif ? 'school_suspended' : 'subscription_locked',
                'gate_code' => $gerbang['kode'],
                'message'   => $gerbang['pesan'],
                'data'      => [
                    'subscription_status' => $gerbang['langganan'],
                    'expires_at'          => $gerbang['berakhir'],
                    'is_billing_manager'  => method_exists($user, 'isBillingManager') && $user->isBillingManager(),
                ],
            ], $nonaktif ? 403 : 402);
        }

        $respons = SchoolContext::run((int) $lembaga->id, fn () => AuditContext::run('api', (int) $user->id, fn () => $next($request)));

        $galat = property_exists($respons, 'exception') ? $respons->exception : null;
        if ($galat instanceof \DomainException || $galat instanceof \InvalidArgumentException) {
            $respons = $this->tolak(422, 'DITOLAK', $galat->getMessage());
        } elseif ($galat instanceof ModelNotFoundException) {
            $respons = $this->tolak(404, 'TIDAK_DITEMUKAN', 'Data tidak ditemukan di sekolah ini.');
        }

        if ($gerbang['kode'] === SchoolGate::TOLERANSI) {
            $respons->headers->set('X-School-Gate', SchoolGate::TOLERANSI);
        }

        return $respons;
    }

    private function tolak(int $http, string $kode, string $pesan): Response
    {
        return response()->json(['status' => false, 'success' => false, 'code' => $kode, 'message' => $pesan], $http);
    }
}
