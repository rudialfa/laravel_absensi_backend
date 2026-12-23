<?php

/*
| W9b: web ustadz pondok - catatan santri, laporan & nilai, jadwal, hari libur, pengaturan.
| Dimuat dari routes/web_tenant.php di grup /pondok (nama pondok.web.*, tenant.web:pesantren,ustadz).
*/

use App\Http\Controllers\Web\Pondok\PondokHolidayController;
use App\Http\Controllers\Web\Pondok\PondokNoteController;
use App\Http\Controllers\Web\Pondok\PondokReportController;
use App\Http\Controllers\Web\Pondok\PondokScheduleController;
use App\Http\Controllers\Web\Pondok\PondokSettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('catatan')->name('notes.')->controller(PondokNoteController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
    Route::get('/pdf', 'pdf')->name('pdf');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
});

Route::prefix('laporan')->name('reports.')->controller(PondokReportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/harian/{id}', 'dailyShow')->whereNumber('id')->name('daily.show');
    Route::get('/bulanan', 'monthly')->name('monthly.index');
    Route::get('/bulanan/{id}', 'monthlyShow')->whereNumber('id')->name('monthly.show');
    Route::post('/bulanan/{id}/setujui', 'monthlyApprove')->whereNumber('id')->name('monthly.approve');
    Route::post('/bulanan/{id}/tolak', 'monthlyReject')->whereNumber('id')->name('monthly.reject');
    Route::get('/nilai', 'kpi')->name('kpi');
    Route::post('/nilai/hitung', 'kpiGenerate')->name('kpi.generate');
    Route::get('/pdf/{jenis}', 'pdf')->whereIn('jenis', ['harian', 'bulanan', 'nilai'])->name('pdf');
});

Route::prefix('jadwal')->name('schedules.')->controller(PondokScheduleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/pdf', 'pdf')->name('pdf');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    Route::post('/{id}/peserta', 'participantStore')->whereNumber('id')->name('participants.store');
    Route::delete('/{id}/peserta/{userId}', 'participantDestroy')->whereNumber('id')->whereNumber('userId')->name('participants.destroy');
});

Route::prefix('libur')->name('holidays.')->controller(PondokHolidayController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/pdf', 'pdf')->name('pdf');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
});

Route::prefix('pengaturan')->name('settings.')->controller(PondokSettingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/profil', 'update')->name('update');
    Route::put('/absen', 'attendance')->name('attendance');
    Route::put('/hari-kerja', 'workDays')->name('workdays');
});
