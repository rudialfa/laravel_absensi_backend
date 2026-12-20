<?php

use App\Http\Controllers\Web\SuperAdmin\Scan\SuperAdminScanController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SuperAdminScanController::class, 'index'])->name('index');
Route::post('/', [SuperAdminScanController::class, 'store'])->name('store');
Route::put('/{id}', [SuperAdminScanController::class, 'update'])->whereNumber('id')->name('update');
Route::post('/{id}/kunci-baru', [SuperAdminScanController::class, 'resetKey'])->whereNumber('id')->name('key');
