<?php

namespace App\Support\Web;

use App\Models\Leaves;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * W1: menu samping web per peran. Item yang route-nya belum ada otomatis disembunyikan,
 * jadi menu tahap berikutnya (W2-W9) cukup didaftarkan di sini dan muncul sendiri saat route-nya dipasang.
 * Item: ['route', 'active', 'icon', 'label', 'badge'?]
 */
class TenantMenu
{
    /** @return array<string, array<int, array>> */
    public static function untuk(User $u): array
    {
        $type = $u->company?->type;
        $menu = match (true) {
            $type === 'company' && $u->role === 'hr' => self::hr($u),
            $type === 'school' && in_array($u->role, ['admin', 'kepsek'], true) => self::sekolahAdmin(),
            $type === 'school' && in_array($u->role, TenantHome::SCHOOL_ROLES, true) => self::sekolahStaf(),
            $type === 'pesantren' && $u->role === 'ustadz' => self::pondok(),
            default => [],
        };

        // C4: menu Langganan & Tagihan untuk penanggung jawab lembaga
        if ($menu && \App\Support\Web\Langganan::penagih($u)) {
            $menu['Langganan'] = [['route' => 'langganan.index', 'active' => 'langganan.*', 'icon' => 'fa-receipt', 'label' => 'Langganan & Tagihan']];
        }

        foreach ($menu as $grup => $items) {
            $items = array_values(array_filter($items, fn ($i) => Route::has($i['route'])));
            if ($items) {
                $menu[$grup] = $items;
            } else {
                unset($menu[$grup]);
            }
        }

        return $menu;
    }

    private static function hr(User $u): array
    {
        $cid = (int) $u->company_id;

        return [
            'Utama' => [
                ['route' => 'company.dashboard', 'active' => 'company.dashboard', 'icon' => 'fa-fire', 'label' => 'Dashboard'],
            ],
            'Absensi' => [
                ['route' => 'hr.attendance.daily', 'active' => 'hr.attendance.daily', 'icon' => 'fa-calendar-day', 'label' => 'Absensi Harian'],
                ['route' => 'hr.attendance.recap', 'active' => 'hr.attendance.recap', 'icon' => 'fa-table', 'label' => 'Rekap Bulanan'],
                ['route' => 'company.scan.index', 'active' => 'company.scan.*', 'icon' => 'fa-qrcode', 'label' => 'Absen Scan Kartu'],
                ['route' => 'hr.attendance.mark', 'active' => 'hr.attendance.mark*', 'icon' => 'fa-hand-pointer', 'label' => 'Tandai Absen Manual'], // C5
            ],
            'Persetujuan' => [
                ['route' => 'hr.permissions.index', 'active' => 'hr.permissions.*', 'icon' => 'fa-user-check', 'label' => 'Izin',
                    'badge' => Permission::where('company_id', $cid)->whereNull('is_approved')->count()],
                ['route' => 'hr.leaves.index', 'active' => 'hr.leaves.*', 'icon' => 'fa-umbrella-beach', 'label' => 'Cuti',
                    'badge' => Leaves::where('company_id', $cid)->where('status', 'pending')->count()],
                ['route' => 'hr.overtimes.index', 'active' => 'hr.overtimes.*', 'icon' => 'fa-business-time', 'label' => 'Lembur',
                    'badge' => OvertimeRequest::where('company_id', $cid)->where('status', 'pending')->count()],
            ],
            'Karyawan' => [
                ['route' => 'hr.employees.index', 'active' => 'hr.employees.*', 'icon' => 'fa-users', 'label' => 'Data Karyawan'],
                ['route' => 'hr.shifts.index', 'active' => 'hr.shifts.*', 'icon' => 'fa-clock', 'label' => 'Shift & Grup'],
                ['route' => 'hr.schedules.index', 'active' => 'hr.schedules.*', 'icon' => 'fa-tasks', 'label' => 'Jadwal'],
                ['route' => 'hr.holidays.index', 'active' => 'hr.holidays.*', 'icon' => 'fa-calendar-times', 'label' => 'Hari Libur'],
            ],
            'Keuangan & Laporan' => [
                ['route' => 'hr.payrolls.index', 'active' => 'hr.payrolls.*', 'icon' => 'fa-money-check-alt', 'label' => 'Payroll'],
                ['route' => 'hr.loans.index', 'active' => 'hr.loans.*', 'icon' => 'fa-hand-holding-usd', 'label' => 'Pinjaman'],
                ['route' => 'hr.reports.index', 'active' => 'hr.reports.*', 'icon' => 'fa-chart-bar', 'label' => 'Laporan Kerja & KPI'],
                ['route' => 'hr.analytics.index', 'active' => 'hr.analytics.*', 'icon' => 'fa-chart-line', 'label' => 'Analitik'], // C5
                ['route' => 'hr.downloads.index', 'active' => 'hr.downloads.*', 'icon' => 'fa-file-pdf', 'label' => 'Unduhan PDF'], // C5
            ],
            'Pengaturan' => [ // C5
                ['route' => 'hr.settings.company', 'active' => 'hr.settings.company*', 'icon' => 'fa-building', 'label' => 'Profil Perusahaan'],
                ['route' => 'hr.settings.attendance', 'active' => 'hr.settings.attendance*', 'icon' => 'fa-map-marker-alt', 'label' => 'Lokasi & Jam Absen'],
                ['route' => 'hr.settings.notifications', 'active' => 'hr.settings.notifications*', 'icon' => 'fa-bell', 'label' => 'Hari Kerja & Notifikasi'],
                ['route' => 'hr.settings.webabsen', 'active' => 'hr.settings.webabsen*', 'icon' => 'fa-globe', 'label' => 'Absen Lewat Web'], // C7
            ],
            'Lainnya' => [
                ['route' => 'namecard.index', 'active' => 'namecard.*', 'icon' => 'fa-id-card', 'label' => 'Kartu Nama'],
            ],
        ];
    }

    private static function sekolahAdmin(): array
    {
        return [
            'Utama' => [['route' => 'school.web.dashboard', 'active' => 'school.web.dashboard', 'icon' => 'fa-fire', 'label' => 'Dashboard']],
            'Data Sekolah' => [
                ['route' => 'school.web.students.index', 'active' => 'school.web.students.*', 'icon' => 'fa-user-graduate', 'label' => 'Siswa'],
                ['route' => 'school.web.classes.index', 'active' => 'school.web.classes.*', 'icon' => 'fa-chalkboard', 'label' => 'Kelas'],
                ['route' => 'school.web.guardians.index', 'active' => 'school.web.guardians.*', 'icon' => 'fa-user-friends', 'label' => 'Wali Murid'],
                ['route' => 'school.web.cards.index', 'active' => 'school.web.cards.*', 'icon' => 'fa-id-badge', 'label' => 'Kartu RFID'],
                ['route' => 'school.web.staff.index', 'active' => 'school.web.staff.*', 'icon' => 'fa-chalkboard-teacher', 'label' => 'Guru & Staf'],
            ],
            'Absensi' => [
                ['route' => 'school.web.attendance.index', 'active' => 'school.web.attendance.*', 'icon' => 'fa-calendar-check', 'label' => 'Absensi Siswa'],
                ['route' => 'school.web.staff-attendance.index', 'active' => 'school.web.staff-attendance.*', 'icon' => 'fa-user-clock', 'label' => 'Absensi Guru & Staf'],
                ['route' => 'school.web.settings.index', 'active' => 'school.web.settings.*', 'icon' => 'fa-business-time', 'label' => 'Jam Sekolah & Libur'],
                ['route' => 'school.web.devices.index', 'active' => 'school.web.devices.*', 'icon' => 'fa-wifi', 'label' => 'Alat RFID'],
            ],
            'Kesiswaan' => [
                ['route' => 'school.web.permissions.index', 'active' => 'school.web.permissions.*', 'icon' => 'fa-user-check', 'label' => 'Izin'],
                ['route' => 'school.web.announcements.index', 'active' => 'school.web.announcements.*', 'icon' => 'fa-bullhorn', 'label' => 'Pengumuman'],
                ['route' => 'school.web.points.index', 'active' => 'school.web.points.*', 'icon' => 'fa-star-half-alt', 'label' => 'Poin'],
            ],
            'Akademik & Lainnya' => [
                ['route' => 'school.web.schedules.index', 'active' => 'school.web.schedules.*', 'icon' => 'fa-calendar-alt', 'label' => 'Jadwal'],
                ['route' => 'school.web.activities.index', 'active' => 'school.web.activities.*', 'icon' => 'fa-running', 'label' => 'Kegiatan'],
                ['route' => 'school.web.boarding.index', 'active' => 'school.web.boarding.*', 'icon' => 'fa-bed', 'label' => 'Asrama'],
                ['route' => 'school.web.finance.index', 'active' => 'school.web.finance.*', 'icon' => 'fa-wallet', 'label' => 'Keuangan'],
            ],
        ];
    }

    private static function sekolahStaf(): array
    {
        return [
            'Utama' => [['route' => 'school.web.dashboard', 'active' => 'school.web.dashboard', 'icon' => 'fa-fire', 'label' => 'Dashboard']],
            'Tugas Saya' => [
                ['route' => 'school.web.my.teaching', 'active' => 'school.web.my.teaching*', 'icon' => 'fa-book', 'label' => 'Mengajar'],
                ['route' => 'school.web.my.homeroom', 'active' => 'school.web.my.homeroom*', 'icon' => 'fa-chalkboard', 'label' => 'Wali Kelas'],
                ['route' => 'school.web.my.attendance', 'active' => 'school.web.my.attendance*', 'icon' => 'fa-user-clock', 'label' => 'Absen Saya'],
            ],
        ];
    }

    private static function pondok(): array
    {
        return [
            'Utama' => [
                ['route' => 'pondok.web.dashboard', 'active' => 'pondok.web.dashboard', 'icon' => 'fa-fire', 'label' => 'Dashboard'],
                ['route' => 'pondok.web.ringkasan', 'active' => 'pondok.web.ringkasan', 'icon' => 'fa-th-large', 'label' => 'Ringkasan Hari Ini'], // C10b
                ['route' => 'pondok.web.analytics', 'active' => 'pondok.web.analytics*', 'icon' => 'fa-chart-line', 'label' => 'Analitik'], // C10b
                ['route' => 'pondok.web.sholat', 'active' => 'pondok.web.sholat', 'icon' => 'fa-mosque', 'label' => 'Jadwal Sholat'], // C10b
                ['route' => 'pondok.web.absen.self', 'active' => 'pondok.web.absen.self*', 'icon' => 'fa-camera', 'label' => 'Absen Saya'], // C10c
            ],
            'Santri' => [
                ['route' => 'pondok.web.santri.index', 'active' => 'pondok.web.santri.*', 'icon' => 'fa-user-graduate', 'label' => 'Data Santri'],
                ['route' => 'pondok.web.attendance.index', 'active' => 'pondok.web.attendance.*', 'icon' => 'fa-calendar-check', 'label' => 'Absensi'],
                ['route' => 'pondok.web.mark', 'active' => 'pondok.web.mark*', 'icon' => 'fa-hand-pointer', 'label' => 'Tandai Absen Santri'], // C10c
                ['route' => 'pondok.web.permissions.index', 'active' => 'pondok.web.permissions.*', 'icon' => 'fa-user-check', 'label' => 'Izin'],
                ['route' => 'pondok.web.mutabaah.index', 'active' => 'pondok.web.mutabaah.*', 'icon' => 'fa-quran', 'label' => "Mutaba'ah & Tahfidz"],
                ['route' => 'pondok.web.quran', 'active' => 'pondok.web.quran*', 'icon' => 'fa-book-open', 'label' => "Al-Qur'an"], // C10b
            ],
            // W9b
            'Pembinaan' => [
                ['route' => 'pondok.web.notes.index', 'active' => 'pondok.web.notes.*', 'icon' => 'fa-sticky-note', 'label' => 'Catatan Santri'],
                ['route' => 'pondok.web.reports.index', 'active' => 'pondok.web.reports.*', 'icon' => 'fa-clipboard-list', 'label' => 'Laporan & Nilai'],
            ],
            'Pondok' => [
                ['route' => 'pondok.web.schedules.index', 'active' => 'pondok.web.schedules.*', 'icon' => 'fa-calendar-alt', 'label' => 'Jadwal'],
                ['route' => 'pondok.web.holidays.index', 'active' => 'pondok.web.holidays.*', 'icon' => 'fa-umbrella-beach', 'label' => 'Hari Libur'],
                ['route' => 'pondok.web.settings.index', 'active' => 'pondok.web.settings.*', 'icon' => 'fa-cog', 'label' => 'Pengaturan'],
            ],
        ];
    }
}
