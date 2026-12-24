<?php

namespace App\Http\Middleware;

use App\Support\Web\TenantHome;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * C6: penjaga halaman akun (profil, notifikasi, chat, bantuan): akun milik lembaga yang aktif, peran apa pun.
 * Langganan TIDAK diperiksa di sini (sama dengan API: profil, notifikasi & bantuan tetap terbuka); chat diperiksa di controller-nya.
 */
class AkunWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u || ! $u->company_id || $u->role === 'superadmin') {
            return redirect($u ? TenantHome::rumah($u) : route('login.form'));
        }
        if (! $u->company?->is_active) {
            return response()->view('pages.tenant.locked', [
                'judul' => 'Lembaga dinonaktifkan',
                'pesan' => 'Akun ' . $u->company?->name . ' sedang dinonaktifkan. Hubungi admin ' . \App\Support\Brand::name() . '.',
            ], 403);
        }

        return $next($request);
    }
}
