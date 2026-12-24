<?php

use App\Http\Controllers\Api\Face\FaceMarkController;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\ContextMiddleware;
use Illuminate\Support\Facades\Route;

// C12a: scan wajah dicocokkan di server (penjaga sama dengan /mark yang sudah ada)
Route::post('pesantren/attendances/santri/mark-face', [FaceMarkController::class, 'santri'])
    ->middleware(['auth:sanctum', ContextMiddleware::class . ':pesantren', ContextMiddleware::class . ':pesantren,ustadz', CheckSubscription::class, 'throttle:120,1'])
    ->name('c12a.face.santri');

Route::post('company/hr/attendances/employees/mark-face', [FaceMarkController::class, 'karyawan'])
    ->middleware(['auth:sanctum', ContextMiddleware::class . ':company', CheckSubscription::class, ContextMiddleware::class . ':company,hr', 'throttle:120,1'])
    ->name('c12a.face.employee');
