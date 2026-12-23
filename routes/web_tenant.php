<?php

use App\Http\Controllers\Web\Tenant\TenantHomeController;
use Illuminate\Support\Facades\Route;

// W1: halaman awal web sekolah & pondok, dan arahan "pakai aplikasi HP"
Route::get('/aplikasi', [TenantHomeController::class, 'appOnly'])->name('tenant.app-only');
Route::get('/sekolah', [TenantHomeController::class, 'school'])->middleware(['active', 'tenant.web:school,admin,kepsek,guru,staf,musyrif'])->name('school.web.dashboard');
Route::get('/pondok', [TenantHomeController::class, 'pondok'])->middleware(['active', 'tenant.web:pesantren,ustadz'])->name('pondok.web.dashboard');

// W4: web admin sekolah (siswa, kelas, wali murid, kartu RFID; menu tahap berikutnya menambah file route di grup ini).
// SchoolWeb: konteks sekolah (data hanya milik sekolah ini) + audit sumber "web", sama seperti API sekolah.
Route::prefix('sekolah')->name('school.web.')
    ->middleware(['active', 'tenant.web:school,admin,kepsek', \App\Http\Middleware\SchoolWeb::class])
    ->group(function () {
        require __DIR__ . '/web_school_data.php';
        // W5: absensi siswa & guru, jam sekolah & hari libur, alat RFID
        require __DIR__ . '/web_school_attendance.php';
        // W6: izin, pengumuman, poin
        require __DIR__ . '/web_school_affairs.php';
        // W7a: jadwal pelajaran, mapel, jurnal mengajar, kenaikan kelas
        require __DIR__ . '/web_school_academic.php';
        // W7b: kegiatan & asrama
        require __DIR__ . '/web_school_activities.php';
        // W8a: guru & staf
        require __DIR__ . '/web_school_staff.php';
    });

// W8b: menu guru, staf, musyrif ("Tugas Saya"): mengajar, wali kelas, absen saya
Route::prefix('sekolah/saya')->name('school.web.my.')
    ->middleware(['active', 'tenant.web:school,guru,staf,musyrif', \App\Http\Middleware\SchoolWeb::class])
    ->group(function () {
        require __DIR__ . '/web_school_my.php';
    });

// W9a: web ustadz pondok (data santri, absensi santri, izin santri, mutaba'ah). Data pondok memakai tabel perusahaan
// (users role santri, attendances, permissions) + mutabaah_yaumiyahs; simpan lewat controller API ustadz yang sama dengan aplikasi HP.
Route::prefix('pondok')->name('pondok.web.')
    ->middleware(['active', 'tenant.web:pesantren,ustadz'])
    ->group(function () {
        require __DIR__ . '/web_pondok.php';
        // W9b: catatan santri, laporan & nilai, jadwal, hari libur, pengaturan pondok
        require __DIR__ . '/web_pondok_more.php';
    });
