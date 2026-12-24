<?php

use App\Http\Controllers\Web\Tenant\DaftarController;
use App\Http\Controllers\Web\Tenant\LanggananController;
use Illuminate\Support\Facades\Route;

// C4: daftar lembaga baru (tanpa login) — alamat lama /register diarahkan ke sini
Route::get('/daftar', [DaftarController::class, 'create'])->name('daftar');
Route::post('/daftar', [DaftarController::class, 'store'])->middleware('throttle:6,1')->name('daftar.store');
Route::get('/register', fn () => redirect()->route('daftar'))->name('register');

// C4: langganan lembaga (penanggung jawab: HR, admin sekolah, ustadz pengelola). Tidak memakai tenant.web supaya tetap bisa dibuka saat terkunci.
Route::middleware(['auth', 'active'])->prefix('langganan')->name('langganan.')->controller(LanggananController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/coba', 'coba')->middleware('throttle:10,1')->name('coba');
    Route::post('/pilih', 'pilih')->middleware('throttle:10,1')->name('pilih');
    Route::post('/qris', 'qris')->middleware('throttle:10,1')->name('qris');
    Route::post('/cek', 'cek')->middleware('throttle:30,1')->name('cek');
});
