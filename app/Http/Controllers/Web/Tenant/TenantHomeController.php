<?php

namespace App\Http\Controllers\Web\Tenant;

use App\Http\Controllers\Controller;
use App\Support\Web\TenantHome;
use Illuminate\Http\Request;

/**
 * W1: halaman awal web sekolah & pondok (menu lengkapnya menyusul di W4-W9),
 * dan halaman "gunakan aplikasi HP" untuk peran yang tidak memakai web (karyawan, santri, wali, ...).
 */
class TenantHomeController extends Controller
{
    public function school(Request $request)
    {
        return view('pages.tenant.home', [
            'judul' => 'Dashboard Sekolah',
            'pesan' => in_array($request->user()->role, ['admin', 'kepsek'], true)
                ? 'Menu web admin sekolah (siswa, kelas, wali, kartu RFID, absensi, izin, pengumuman, jadwal, keuangan) sedang disiapkan dan akan muncul di menu samping satu per satu. Sementara itu, gunakan aplikasi HP.'
                : 'Menu web guru & staf sedang disiapkan. Sementara itu, gunakan aplikasi HP.',
        ]);
    }

    public function pondok()
    {
        return view('pages.tenant.home', [
            'judul' => 'Dashboard Pondok',
            'pesan' => 'Menu web pondok (santri, absensi, izin, mutaba\'ah) sedang disiapkan. Sementara itu, gunakan aplikasi HP.',
        ]);
    }

    public function appOnly(Request $request)
    {
        $u = $request->user();
        $rumah = TenantHome::rumah($u);
        if ($rumah !== route('tenant.app-only')) {
            return redirect($rumah);
        }

        return response()->view('pages.tenant.app-only', ['user' => $u]);
    }
}
