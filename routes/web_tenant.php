<?php

use App\Http\Controllers\Web\Tenant\TenantHomeController;
use Illuminate\Support\Facades\Route;

// W1: halaman awal web sekolah & pondok, dan arahan "pakai aplikasi HP"
Route::get('/aplikasi', [TenantHomeController::class, 'appOnly'])->name('tenant.app-only');
Route::get('/sekolah', [TenantHomeController::class, 'school'])->middleware(['active', 'tenant.web:school,admin,kepsek,guru,staf,musyrif'])->name('school.web.dashboard');
Route::get('/pondok', [TenantHomeController::class, 'pondok'])->middleware(['active', 'tenant.web:pesantren,ustadz'])->name('pondok.web.dashboard');
