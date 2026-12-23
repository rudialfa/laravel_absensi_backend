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
        // W5: admin & kepala sekolah melihat dashboard absensi hari ini
        if (in_array($request->user()->role, ['admin', 'kepsek'], true)) {
            return app(\App\Http\Controllers\Web\School\DashboardController::class)->index($request);
        }

        return view('pages.tenant.home', [
            'judul' => 'Dashboard Sekolah',
            'pesan' => in_array($request->user()->role, ['admin', 'kepsek'], true)
                ? 'Data siswa, kelas, wali murid, dan kartu RFID sudah bisa dikelola dari menu samping. Menu lain (absensi, izin, pengumuman, jadwal, keuangan) menyusul satu per satu; sementara itu gunakan aplikasi HP.'
                : 'Gunakan menu Tugas Saya di samping: Mengajar (buka pertemuan, daftar hadir, jurnal), Wali Kelas (absensi kelas, izin & poin siswa), dan Absen Saya. Absen masuk / pulang tetap dengan tap kartu di alat sekolah.',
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
