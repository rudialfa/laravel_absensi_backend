<?php

use App\Http\Controllers\Web\Hr\HrAnalyticsController;
use App\Http\Controllers\Web\Hr\HrDownloadController;
use App\Http\Controllers\Web\Hr\HrManualMarkController;
use App\Http\Controllers\Web\Hr\HrSettingController;
use Illuminate\Support\Facades\Route;

// C5: web HR (company) — sama dengan menu aplikasi HP HR
Route::middleware(['auth', 'active', 'tenant.web:company,hr'])->prefix('hr')->name('hr.')->group(function () {
    Route::controller(HrSettingController::class)->prefix('pengaturan')->name('settings.')->group(function () {
        Route::get('/perusahaan', 'company')->name('company');
        Route::put('/perusahaan', 'companyUpdate')->name('company.update');
        Route::post('/perusahaan/logo', 'logo')->middleware('throttle:10,1')->name('company.logo');
        Route::get('/absensi', 'attendance')->name('attendance');
        Route::put('/absensi', 'attendanceUpdate')->name('attendance.update');
        Route::get('/notifikasi', 'notifications')->name('notifications');
        Route::put('/notifikasi', 'notificationsUpdate')->name('notifications.update');
        Route::post('/notifikasi/reset', 'notificationsReset')->name('notifications.reset');
    });

    Route::get('/absensi/tandai', [HrManualMarkController::class, 'index'])->name('attendance.mark');
    Route::post('/absensi/tandai', [HrManualMarkController::class, 'store'])->middleware('throttle:30,1')->name('attendance.mark.store');

    Route::get('/analitik', [HrAnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analitik/karyawan/{user}', [HrAnalyticsController::class, 'employee'])->whereNumber('user')->name('analytics.employee');

    Route::get('/unduhan', [HrDownloadController::class, 'index'])->name('downloads.index');
    Route::get('/unduhan/{jenis}', [HrDownloadController::class, 'get'])->whereAlpha('jenis')->name('downloads.get');
});
