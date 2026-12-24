<?php

namespace App\Support\Web;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/** C7: menu samping web untuk karyawan perusahaan (bertambah di C8 & C9). */
class KaryawanMenu
{
    public static function untuk(?User $u): array
    {
        if (! $u || $u->role !== 'employee' || $u->company?->type !== 'company' || ! Route::has('karyawan.home')) {
            return [];
        }
        $menu = ['Karyawan' => [['route' => 'karyawan.home', 'active' => 'karyawan.home', 'icon' => 'fa-home', 'label' => 'Beranda']]];
        if (AbsenWeb::boleh($u)) {
            $menu['Karyawan'][] = ['route' => 'karyawan.absen', 'active' => 'karyawan.absen*', 'icon' => 'fa-camera', 'label' => 'Absen'];
        }
        $menu['Karyawan'][] = ['route' => 'karyawan.history', 'active' => 'karyawan.history', 'icon' => 'fa-history', 'label' => 'Riwayat Absen'];
        $menu['Karyawan'][] = ['route' => 'karyawan.shift', 'active' => 'karyawan.shift', 'icon' => 'fa-calendar-alt', 'label' => 'Shift & Hari Libur'];
        if (Route::has('karyawan.izin')) { // C8
            $menu['Pengajuan'] = [
                ['route' => 'karyawan.izin', 'active' => 'karyawan.izin*', 'icon' => 'fa-user-clock', 'label' => 'Izin'],
                ['route' => 'karyawan.cuti', 'active' => 'karyawan.cuti*', 'icon' => 'fa-umbrella-beach', 'label' => 'Cuti'],
                ['route' => 'karyawan.lembur', 'active' => 'karyawan.lembur*', 'icon' => 'fa-business-time', 'label' => 'Lembur'],
            ];
            $menu['Laporan Kerja'] = [
                ['route' => 'karyawan.harian', 'active' => 'karyawan.harian*', 'icon' => 'fa-clipboard-check', 'label' => 'Laporan Harian'],
                ['route' => 'karyawan.bulanan', 'active' => 'karyawan.bulanan*', 'icon' => 'fa-file-alt', 'label' => 'Laporan Bulanan'],
            ];
        }

        return $menu;
    }
}
