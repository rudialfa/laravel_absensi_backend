<?php

use App\Http\Controllers\Api\Company\Scan\ScanDeviceController;
use Illuminate\Support\Facades\Route;

// H3: API stasiun scan (kios web & alat). Header wajib: X-Station-Key
Route::get('/ping', [ScanDeviceController::class, 'ping'])->name('company.scan.api.ping');
Route::post('/scan', [ScanDeviceController::class, 'scan'])->name('company.scan.api.scan');
Route::post('/batch', [ScanDeviceController::class, 'batch'])->name('company.scan.api.batch');
