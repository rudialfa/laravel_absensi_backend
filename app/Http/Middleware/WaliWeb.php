<?php

namespace App\Http\Middleware;

use App\Support\School\AuditContext;
use App\Support\Web\TenantHome;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * C11: penjaga halaman web wali murid (sama dengan SchoolWaliApi di API):
 *   1. Belum login -> halaman masuk wali (nomor HP + password).
 *   2. Hanya akun wali global (role "wali", tanpa lembaga); akun lain diarahkan ke halaman awalnya.
 *   3. Akun nonaktif dikeluarkan.
 *   4. Audit log sekolah mencatat sumber "web" dan akun wali yang mengubah.
 * Langganan sekolah diperiksa PER ANAK oleh API (WaliChildController::untukAnak), sama dengan aplikasi HP.
 */
class WaliWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u) {
            return redirect()->guest(route('wali.web.login.form'));
        }
        if ($u->role !== 'wali' || $u->company_id !== null) {
            return redirect(TenantHome::rumah($u))->with('error', 'Halaman wali murid hanya untuk akun wali.');
        }
        if (! $u->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('wali.web.login.form')->with('error', 'Akun wali ini dinonaktifkan. Hubungi sekolah.');
        }

        return AuditContext::run('web', (int) $u->id, fn () => $next($request));
    }
}
