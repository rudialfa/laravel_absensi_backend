<?php

namespace App\Http\Controllers\Api\School\Concerns;

use App\Support\SchoolContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bentuk respons API sekolah (tahap S4a), mengikuti pola modul perusahaan:
 *   { "status": true,  "message": "...", "data": ... }
 *   { "status": false, "message": "...", "code": "..." }
 */
trait ResponsSekolah
{
    protected function ok(mixed $data = null, string $pesan = 'OK', int $kode = 200): JsonResponse
    {
        return response()->json(['status' => true, 'message' => $pesan, 'data' => $data], $kode);
    }

    protected function gagal(string $pesan, int $kode = 422, array $tambahan = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $pesan] + $tambahan, $kode);
    }

    /** Hanya admin sekolah yang boleh mengubah data (kepsek hanya melihat). */
    protected function hanyaAdmin(Request $request): void
    {
        if ($request->user()?->role !== 'admin') {
            abort(response()->json([
                'status'  => false,
                'code'    => 'PERAN_DITOLAK',
                'message' => 'Hanya admin sekolah yang boleh mengubah data ini.',
            ], 403));
        }
    }

    protected function lembagaId(): int
    {
        return (int) SchoolContext::id();
    }

    protected function perHalaman(Request $request): int
    {
        return max(1, min(100, (int) $request->query('per_page', 20)));
    }

    /** "07:00" -> "07:00:00"; kosong -> null */
    protected function jam(?string $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return strlen($v) === 5 ? $v . ':00' : $v;
    }
}
