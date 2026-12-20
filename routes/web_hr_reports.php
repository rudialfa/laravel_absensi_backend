<?php

use App\Http\Controllers\Web\Hr\HrNoteController;
use App\Http\Controllers\Web\Hr\HrReportController;
use Illuminate\Support\Facades\Route;

// W3b: laporan kerja (harian, bulanan), KPI, catatan HR (di dalam grup /hr dari routes/web_hr.php)
Route::prefix('laporan')->name('hr.reports.')->group(function () {
    Route::controller(HrReportController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/harian/unduh', 'dailyExport')->name('daily.export');
        Route::get('/harian/{id}', 'dailyShow')->whereNumber('id')->name('daily.show');
        Route::get('/bulanan', 'monthly')->name('monthly.index');
        Route::get('/bulanan/unduh', 'monthlyExport')->name('monthly.export');
        Route::get('/bulanan/{id}', 'monthlyShow')->whereNumber('id')->name('monthly.show');
        Route::post('/bulanan/{id}/setujui', 'monthlyApprove')->whereNumber('id')->name('monthly.approve');
        Route::post('/bulanan/{id}/tolak', 'monthlyReject')->whereNumber('id')->name('monthly.reject');
        Route::get('/kpi', 'kpi')->name('kpi');
        Route::post('/kpi/hitung', 'kpiGenerate')->name('kpi.generate');
        Route::get('/kpi/unduh', 'kpiExport')->name('kpi.export');
    });
    Route::prefix('catatan')->name('notes.')->controller(HrNoteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });
});
