<?php

use App\Http\Controllers\Api\Company\Scan\ScanFirmwareController;
use Illuminate\Support\Facades\Route;

// C17: OTA alat scan QR (ESP32-CAM). Header wajib: X-Station-Key
Route::get('/firmware', [ScanFirmwareController::class, 'cek'])->name('company.scan.api.firmware');
Route::get('/firmware/{id}/unduh', [ScanFirmwareController::class, 'unduh'])->whereNumber('id')->name('company.scan.api.firmware.download');
Route::post('/firmware/laporan', [ScanFirmwareController::class, 'laporan'])->name('company.scan.api.firmware.report');
