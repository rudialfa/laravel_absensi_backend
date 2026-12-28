<?php

use App\Http\Controllers\Api\Company\Scan\ScanSetupController;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\ContextMiddleware;
use Illuminate\Support\Facades\Route;

// C20: setup alat scan QR lewat QR dari aplikasi HR
Route::middleware(['auth:sanctum', ContextMiddleware::class . ':company', CheckSubscription::class, ContextMiddleware::class . ':company,hr', 'throttle:10,1'])
    ->post('company/hr/scan/stations/{id}/kode-setup', [ScanSetupController::class, 'kode'])->whereNumber('id')->name('c20.scan.hr.kode');

// alat menukar kode (tanpa kunci stasiun); dibatasi 10x per menit per IP
Route::middleware(['throttle:10,1'])
    ->post('company/scan/v1/klaim', [ScanSetupController::class, 'tukar'])->name('c20.scan.klaim');
