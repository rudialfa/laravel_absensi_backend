<?php

use App\Http\Controllers\Api\Company\Scan\HrScanApiController;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\ContextMiddleware;
use Illuminate\Support\Facades\Route;

// C19: kondisi alat scan untuk aplikasi HR
Route::middleware(['auth:sanctum', ContextMiddleware::class . ':company', CheckSubscription::class, ContextMiddleware::class . ':company,hr', 'throttle:60,1'])
    ->prefix('company/hr/scan')->group(function () {
        Route::get('/', [HrScanApiController::class, 'index'])->name('c19.scan.hr');
        Route::put('/stations/{id}', [HrScanApiController::class, 'update'])->whereNumber('id')->name('c19.scan.hr.station');
    });
