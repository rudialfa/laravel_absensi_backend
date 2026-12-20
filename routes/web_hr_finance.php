<?php

use App\Http\Controllers\Web\Hr\HrLoanController;
use App\Http\Controllers\Web\Hr\HrPayrollController;
use Illuminate\Support\Facades\Route;

// W3: payroll & pinjaman (di dalam grup /hr dari routes/web_hr.php)
Route::prefix('payroll')->name('hr.payrolls.')->controller(HrPayrollController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/unduh', 'export')->name('export');
    Route::post('/buat-semua', 'generate')->name('generate');
    Route::post('/', 'store')->name('store');
    Route::get('/gaji-pokok', 'salaries')->name('salaries');
    Route::put('/gaji-pokok', 'salariesUpdate')->name('salaries.update');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    Route::post('/{id}/setujui', 'approve')->whereNumber('id')->name('approve');
    Route::post('/{id}/dibayar', 'paid')->whereNumber('id')->name('paid');
    Route::get('/{id}/slip', 'slip')->whereNumber('id')->name('slip');
    Route::post('/{id}/komponen', 'componentStore')->whereNumber('id')->name('components.store');
    Route::delete('/{id}/komponen/{componentId}', 'componentDestroy')->whereNumber('id')->whereNumber('componentId')->name('components.destroy');
});

Route::prefix('pinjaman')->name('hr.loans.')->controller(HrLoanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/unduh', 'export')->name('export');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::post('/{id}/setujui', 'approve')->whereNumber('id')->name('approve');
    Route::post('/{id}/tolak', 'reject')->whereNumber('id')->name('reject');
    Route::post('/{id}/batal', 'cancel')->whereNumber('id')->name('cancel');
    Route::post('/{id}/bayar', 'pay')->whereNumber('id')->name('pay');
    Route::delete('/{id}/bayar/{paymentId}', 'paymentDestroy')->whereNumber('id')->whereNumber('paymentId')->name('payments.destroy');
});
