<?php

use App\Modules\NameCard\Http\Controllers\NameCardApiController;
use Illuminate\Support\Facades\Route;

Route::get('/saya', [NameCardApiController::class, 'me'])->name('me');
Route::get('/paket', [NameCardApiController::class, 'package'])->name('package');
