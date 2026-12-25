<?php

use App\Http\Controllers\Api\JamKerjaController;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\ContextMiddleware;
use Illuminate\Support\Facades\Route;

// C16: jam kerja per hari (Senin-Minggu) untuk aplikasi HR & ustadz
Route::middleware(['auth:sanctum', ContextMiddleware::class . ':company', CheckSubscription::class, ContextMiddleware::class . ':company,hr', 'throttle:60,1'])
    ->prefix('company/hr/attendances/work-hours')->group(function () {
        Route::get('/', [JamKerjaController::class, 'show'])->name('c16.jam.hr');
        Route::put('/', [JamKerjaController::class, 'update'])->name('c16.jam.hr.update');
    });

Route::middleware(['auth:sanctum', ContextMiddleware::class . ':pesantren', ContextMiddleware::class . ':pesantren,ustadz', CheckSubscription::class, 'throttle:60,1'])
    ->prefix('pesantren/attendances/work-hours')->group(function () {
        Route::get('/', [JamKerjaController::class, 'show'])->name('c16.jam.ustadz');
        Route::put('/', [JamKerjaController::class, 'update'])->name('c16.jam.ustadz.update');
    });
