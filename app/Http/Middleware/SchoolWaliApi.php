<?php

namespace App\Http\Middleware;

use App\Support\School\AuditContext;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware API wali murid (tahap S4c).   Pemakaian: school.wali
 *
 * 1. Akun harus akun wali global (role "wali", tidak terikat satu sekolah) dan aktif.
 * 2. Konteks sekolah TIDAK diisi di sini: satu wali bisa punya anak di beberapa sekolah,
 *    jadi konteks diisi per anak oleh controller (lihat WaliChildController::untukAnak).
 * 3. Audit log mencatat sumber "api" dan akun wali yang mengubah.
 * 4. DomainException / InvalidArgumentException -> 422 dengan pesan aslinya; data tidak ditemukan -> 404.
 */
class SchoolWaliApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return $this->tolak(401, 'BELUM_LOGIN', 'Silakan login terlebih dahulu.');
        }
        if ($user->role !== 'wali' || $user->company_id !== null) {
            return $this->tolak(403, 'BUKAN_WALI', 'Menu ini hanya untuk akun wali murid.');
        }
        if (!$user->is_active) {
            return $this->tolak(403, 'AKUN_NONAKTIF', 'Akun wali ini dinonaktifkan. Hubungi sekolah.');
        }

        $respons = AuditContext::run('api', (int) $user->id, fn () => $next($request));

        $galat = property_exists($respons, 'exception') ? $respons->exception : null;
        if ($galat instanceof \DomainException || $galat instanceof \InvalidArgumentException) {
            $respons = $this->tolak(422, 'DITOLAK', $galat->getMessage());
        } elseif ($galat instanceof ModelNotFoundException) {
            $respons = $this->tolak(404, 'TIDAK_DITEMUKAN', 'Data tidak ditemukan.');
        }

        return $respons;
    }

    private function tolak(int $http, string $kode, string $pesan): Response
    {
        return response()->json(['status' => false, 'success' => false, 'code' => $kode, 'message' => $pesan], $http);
    }
}
