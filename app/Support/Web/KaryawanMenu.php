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

        return $menu;
    }
}
