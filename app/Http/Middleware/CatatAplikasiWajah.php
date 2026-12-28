<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * C19b: mencatat apakah HR / ustadz memakai aplikasi BARU atau LAMA, hanya pada endpoint yang terdampak
 * FACE_LEGACY_EMBEDDING (daftar hari ini + tandai absen). Dicatat SESUDAH permintaan selesai; gagal mencatat tidak
 * pernah mengganggu absen. Paling sering sekali per 10 menit per orang (tidak membebani database).
 */
class CatatAplikasiWajah
{
    public const JALUR = [
        'api/company/hr/attendances/employees', 'api/company/hr/attendances/employees/mark', 'api/company/hr/attendances/employees/mark-face',
        'api/pesantren/attendances/santri', 'api/pesantren/attendances/santri/mark', 'api/pesantren/attendances/santri/mark-face',
    ];

    public const PERAN = ['hr', 'ustadz'];

    public function handle(Request $request, Closure $next)
    {
        $jawaban = $next($request);
        try {
            $this->catat($request);
        } catch (Throwable $e) {
            report($e);
        }

        return $jawaban;
    }

    private function catat(Request $request): void
    {
        if (! in_array(trim($request->path(), '/'), self::JALUR, true)) {
            return;
        }
        $u = $request->user();
        if (! $u || ! in_array($u->role, self::PERAN, true)) {
            return;
        }
        $baru = strtolower(trim((string) $request->header('X-Face-Match'))) === 'server';
        $kolom = $baru ? 'face_app_new_at' : 'face_app_old_at';
        $terakhir = DB::table('users')->where('id', $u->id)->value($kolom);
        if ($terakhir && Carbon::parse($terakhir)->gt(now()->subMinutes(10))) {
            return;
        }
        DB::table('users')->where('id', $u->id)->update([$kolom => now()]); // tanpa updated_at
    }
}
