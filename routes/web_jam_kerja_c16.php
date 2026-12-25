<?php

use App\Http\Controllers\Web\JamKerjaWebController;
use Illuminate\Support\Facades\Route;

// C16: simpan jam kerja per hari dari web
Route::put('hr/pengaturan/jam-per-hari', [JamKerjaWebController::class, 'simpan'])
    ->middleware(['auth', 'active', 'tenant.web:company,hr'])->name('hr.settings.workhours.update');
Route::put('pondok/pengaturan/jam-per-hari', [JamKerjaWebController::class, 'simpan'])
    ->middleware(['auth', 'active', 'tenant.web:pesantren,ustadz'])->name('pondok.web.settings.workhours');
