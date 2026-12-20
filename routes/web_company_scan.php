<?php

use App\Http\Controllers\Web\Company\Scan\HrScanController;
use App\Http\Controllers\Web\Company\Scan\KioskController;
use Illuminate\Support\Facades\Route;

// H3: kios scan (tanpa login; kunci stasiun disimpan di browser kios)
Route::get('/kios', KioskController::class)->name('company.scan.kiosk');

// H3: halaman HR (hak akses diperiksa di controller)
Route::middleware(['auth', 'active'])->prefix('absen-scan')->name('company.scan.')->group(function () {
    Route::get('/', [HrScanController::class, 'index'])->name('index');
    Route::put('/pengaturan', [HrScanController::class, 'settings'])->name('settings');
    Route::post('/stasiun', [HrScanController::class, 'storeStation'])->name('stations.store');
    Route::put('/stasiun/{station}', [HrScanController::class, 'updateStation'])->whereNumber('station')->name('stations.update');
    Route::post('/stasiun/{station}/kunci-baru', [HrScanController::class, 'resetKey'])->whereNumber('station')->name('stations.key');
});
