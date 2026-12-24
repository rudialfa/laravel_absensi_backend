<?php

namespace App\Support\Web;

use App\Models\Note;
use App\Models\ScheduleParticipant;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** C10: menu samping web untuk santri pondok / TPQ (sama dengan menu aplikasi HP santri). */
class SantriMenu
{
    public static function untuk(?User $u): array
    {
        if (! $u || $u->role !== 'santri' || $u->company?->type !== 'pesantren' || ! Route::has('santri.web.home')) {
            return [];
        }
        $catatan = Note::where('company_id', $u->company_id)->where('user_id', $u->id)->where('is_read', false)->count();
        $undangan = ScheduleParticipant::where('user_id', $u->id)->where('status', 'invited')
            ->whereHas('schedule', fn ($q) => $q->where('company_id', $u->company_id)->where('status', 'upcoming')->where('start_datetime', '>=', now()))->count();

        return [
            'Santri' => [
                ['route' => 'santri.web.home', 'active' => 'santri.web.home', 'icon' => 'fa-home', 'label' => 'Beranda'],
                ['route' => 'santri.web.kehadiran', 'active' => 'santri.web.kehadiran', 'icon' => 'fa-user-check', 'label' => 'Kehadiran'],
                ['route' => 'santri.web.sholat', 'active' => 'santri.web.sholat', 'icon' => 'fa-mosque', 'label' => 'Jadwal Sholat'],
            ],
            'Ngaji' => [
                ['route' => 'santri.web.ngaji', 'active' => 'santri.web.ngaji*', 'icon' => 'fa-book-reader', 'label' => "Mutaba'ah Ngaji"],
                ['route' => 'santri.web.quran', 'active' => 'santri.web.quran*', 'icon' => 'fa-quran', 'label' => "Al-Qur'an"],
            ],
            'Pengajuan & Laporan' => [
                ['route' => 'santri.web.izin', 'active' => 'santri.web.izin*', 'icon' => 'fa-user-clock', 'label' => 'Izin'],
                ['route' => 'santri.web.harian', 'active' => 'santri.web.harian*', 'icon' => 'fa-clipboard-check', 'label' => 'Laporan Harian'],
                ['route' => 'santri.web.bulanan', 'active' => 'santri.web.bulanan*', 'icon' => 'fa-file-alt', 'label' => 'Laporan Bulanan'],
            ],
            'Info' => [
                ['route' => 'santri.web.catatan', 'active' => 'santri.web.catatan*', 'icon' => 'fa-sticky-note', 'label' => 'Catatan Ustadz', 'badge' => $catatan],
                ['route' => 'santri.web.jadwal', 'active' => 'santri.web.jadwal*', 'icon' => 'fa-calendar-check', 'label' => 'Jadwal & Undangan', 'badge' => $undangan],
                ['route' => 'santri.web.prestasi', 'active' => 'santri.web.prestasi', 'icon' => 'fa-trophy', 'label' => 'Prestasi'],
                ['route' => 'santri.web.libur', 'active' => 'santri.web.libur', 'icon' => 'fa-calendar-times', 'label' => 'Hari Libur'],
            ],
        ];
    }
}
