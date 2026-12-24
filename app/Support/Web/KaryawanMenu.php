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
        if (Route::has('karyawan.catatan')) { // C9
            $menu['Laporan Kerja'][] = ['route' => 'karyawan.kpi', 'active' => 'karyawan.kpi*', 'icon' => 'fa-trophy', 'label' => 'KPI'];
            $menu['Laporan Kerja'][] = ['route' => 'karyawan.catatan', 'active' => 'karyawan.catatan*', 'icon' => 'fa-sticky-note', 'label' => 'Catatan HR',
                'badge' => \App\Models\Note::where('company_id', $u->company_id)->where('user_id', $u->id)->where('is_read', false)->count()];
            $menu['Jadwal'] = [['route' => 'karyawan.jadwal', 'active' => 'karyawan.jadwal*', 'icon' => 'fa-calendar-check', 'label' => 'Jadwal & Undangan',
                'badge' => \App\Models\ScheduleParticipant::where('user_id', $u->id)->where('status', 'invited')
                    ->whereHas('schedule', fn ($q) => $q->where('company_id', $u->company_id)->where('status', 'upcoming')->where('start_datetime', '>=', now()))->count()]];
            $menu['Gaji'] = [
                ['route' => 'karyawan.slip', 'active' => 'karyawan.slip*', 'icon' => 'fa-money-check-alt', 'label' => 'Slip Gaji'],
                ['route' => 'karyawan.pinjaman', 'active' => 'karyawan.pinjaman*', 'icon' => 'fa-hand-holding-usd', 'label' => 'Pinjaman'],
            ];
            $menu['Kartu'] = [['route' => 'karyawan.kartu', 'active' => 'karyawan.kartu', 'icon' => 'fa-id-card', 'label' => 'Kartu Nama & QR']];
        }

        return $menu;
    }
}
