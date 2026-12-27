<?php

use App\Http\Controllers\Web\SuperAdmin\Scan\SuperAdminScanFirmwareController;
use Illuminate\Support\Facades\Route;

// C17: firmware alat scan QR (superadmin)
Route::post('/', [SuperAdminScanFirmwareController::class, 'store'])->name('store');
Route::post('/{id}/aktifkan', [SuperAdminScanFirmwareController::class, 'activate'])->whereNumber('id')->name('activate');
Route::delete('/{id}', [SuperAdminScanFirmwareController::class, 'destroy'])->whereNumber('id')->name('destroy');
