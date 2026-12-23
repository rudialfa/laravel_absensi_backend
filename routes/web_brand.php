<?php

use App\Http\Controllers\Web\SuperAdmin\SuperAdminBrandingController;
use Illuminate\Support\Facades\Route;

// B1: Identitas Aplikasi (prefix superadmin/identitas, nama superadmin.branding.*)
Route::get('/', [SuperAdminBrandingController::class, 'show'])->name('show');
Route::put('/', [SuperAdminBrandingController::class, 'update'])->name('update');
Route::post('/reset-warna', [SuperAdminBrandingController::class, 'resetColors'])->name('reset-colors');
