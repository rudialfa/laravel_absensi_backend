<?php

namespace App\Http\Middleware;

use App\Support\School\AuditContext;
use App\Support\SchoolContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * W4: konteks sekolah untuk halaman web admin sekolah. Dipasang SESUDAH tenant.web:school,...
 * (yang sudah memeriksa jenis lembaga, peran, lembaga aktif, dan gerbang langganan).
 *
 * Sama seperti middleware API sekolah (school.api):
 *  - SchoolContext diisi lembaga akun -> semua model sekolah otomatis hanya membaca/menulis data sekolah ini;
 *  - audit log mencatat sumber "web" dan akun yang mengubah;
 *  - penolakan dari aturan model/layanan (DomainException / InvalidArgumentException) yang lolos
 *    dikembalikan ke halaman sebelumnya dengan pesan aslinya (bukan halaman error 500).
 */
class SchoolWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        $lembaga = (int) $u->company_id;

        $respons = SchoolContext::run($lembaga, fn () => AuditContext::run('web', (int) $u->id, fn () => $next($request)));

        $galat = property_exists($respons, 'exception') ? $respons->exception : null;
        if ($galat instanceof \DomainException || $galat instanceof \InvalidArgumentException) {
            return back()->withInput($request->except(['nik', 'kk_number', 'file', '_token']))->with('error', $galat->getMessage());
        }

        return $respons;
    }
}
