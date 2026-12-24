<?php

namespace App\Http\Middleware;

use App\Models\CompanySubscription;
use App\Support\School\SchoolGate;
use App\Support\Web\TenantHome;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * W1: penjaga halaman web lembaga.   Pemakaian: tenant.web:company,hr   /   tenant.web:school,admin,kepsek
 *   1. Akun milik lembaga dengan jenis yang benar & peran yang diizinkan (selain itu diarahkan ke halaman awalnya).
 *   2. Lembaga aktif.
 *   3. Langganan aktif (company / pondok: masa toleransi masih boleh; sekolah: SchoolGate).
 *      Terkunci -> halaman "langganan berakhir" (data tidak hilang; perpanjang lewat aplikasi HP).
 */
class TenantWeb
{
    public function handle(Request $request, Closure $next, string $jenis, string ...$peran): Response
    {
        $u = $request->user();
        $c = $u?->company;
        if (! $u || ! $c || $c->type !== $jenis || ($peran && ! in_array($u->role, $peran, true))) {
            $tujuan = $u ? TenantHome::rumah($u) : route('login.form');
            if ($tujuan === $request->url()) {
                abort(403, 'Halaman ini tidak untuk akun Anda.');
            }

            return redirect($tujuan)->with('error', 'Halaman itu tidak untuk akun Anda.');
        }

        if (! $c->is_active) {
            return response()->view('pages.tenant.locked', [
                'judul' => 'Lembaga dinonaktifkan',
                'pesan' => 'Akun ' . $c->name . ' sedang dinonaktifkan. Hubungi admin Absen Pintar.',
            ], 403);
        }

        if ($jenis === 'school') {
            $g = SchoolGate::status((int) $c->id);
            if (! $g['boleh']) {
                return response()->view('pages.tenant.locked', ['judul' => 'Akses dikunci', 'pesan' => $g['pesan']], 402);
            }
        } else {
            $sub = CompanySubscription::where('company_id', $c->id)->first();
            if (! $sub || ! $sub->syncStatus()->isActive()) {
                return response()->view('pages.tenant.locked', [
                    'judul' => 'Langganan berakhir',
                    'pesan' => 'Langganan ' . $c->name . ' sudah berakhir. Data tetap aman; perpanjang lewat menu Langganan (web atau aplikasi HP), lalu muat ulang halaman ini.',
                ], 402);
            }
        }

        return $next($request);
    }
}
