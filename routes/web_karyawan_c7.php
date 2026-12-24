<?php

use App\Http\Controllers\Web\Hr\HrAbsenWebController;
use App\Http\Controllers\Web\Karyawan\KaryawanAbsenController;
use App\Http\Controllers\Web\Karyawan\KaryawanHomeController;
use Illuminate\Support\Facades\Route;

// C7: web karyawan perusahaan (langganan & peran dijaga tenant.web:company,employee)
Route::middleware(['auth', 'active', 'tenant.web:company,employee'])->prefix('karyawan')->name('karyawan.')->group(function () {
    Route::get('/', [KaryawanHomeController::class, 'index'])->name('home');
    Route::get('/riwayat', [KaryawanHomeController::class, 'history'])->name('history');
    Route::get('/shift', [KaryawanHomeController::class, 'shift'])->name('shift');
    Route::get('/absen', [KaryawanAbsenController::class, 'show'])->name('absen');
    Route::post('/absen', [KaryawanAbsenController::class, 'store'])->middleware('throttle:20,1')->name('absen.store');
});

// C7: HR menyalakan absen web (mati / semua / karyawan tertentu)
Route::middleware(['auth', 'active', 'tenant.web:company,hr'])->prefix('hr/pengaturan')->name('hr.settings.')->group(function () {
    Route::get('/absen-web', [HrAbsenWebController::class, 'edit'])->name('webabsen');
    Route::put('/absen-web', [HrAbsenWebController::class, 'update'])->name('webabsen.update');
});
