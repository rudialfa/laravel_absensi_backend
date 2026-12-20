<?php

use App\Modules\NameCard\Http\Controllers\SuperAdminNameCardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SuperAdminNameCardController::class, 'index'])->name('index');
Route::put('/harga', [SuperAdminNameCardController::class, 'prices'])->name('prices');
Route::put('/perusahaan/{company}/paket', [SuperAdminNameCardController::class, 'setPackage'])->whereNumber('company')->name('package');
Route::post('/perusahaan/{company}/buka', [SuperAdminNameCardController::class, 'open'])->whereNumber('company')->name('open');
