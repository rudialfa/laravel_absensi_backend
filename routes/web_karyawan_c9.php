<?php

use App\Http\Controllers\Web\Karyawan\KaryawanGajiController as Gaji;
use App\Http\Controllers\Web\Karyawan\KaryawanInfoController as Info;
use Illuminate\Support\Facades\Route;

// C9: catatan HR, slip gaji, pinjaman, jadwal & undangan, KPI, kartu nama (langganan & peran dijaga tenant.web:company,employee)
Route::middleware(['auth', 'active', 'tenant.web:company,employee'])->prefix('karyawan')->name('karyawan.')->group(function () {
    Route::get('/catatan', [Info::class, 'catatan'])->name('catatan');
    Route::post('/catatan/baca-semua', [Info::class, 'catatanReadAll'])->name('catatan.readall');
    Route::get('/catatan/{id}', [Info::class, 'catatanShow'])->whereNumber('id')->name('catatan.show');

    Route::get('/jadwal', [Info::class, 'jadwal'])->name('jadwal');
    Route::get('/jadwal/{id}', [Info::class, 'jadwalShow'])->whereNumber('id')->name('jadwal.show');
    Route::post('/jadwal/{id}/jawab', [Info::class, 'jadwalRespond'])->whereNumber('id')->middleware('throttle:30,1')->name('jadwal.respond');

    Route::get('/kpi', [Info::class, 'kpi'])->name('kpi');
    Route::get('/kartu-nama', [Info::class, 'kartu'])->name('kartu');

    Route::get('/slip-gaji', [Gaji::class, 'slip'])->name('slip');
    Route::get('/slip-gaji/{id}', [Gaji::class, 'slipShow'])->whereNumber('id')->name('slip.show');

    Route::get('/pinjaman', [Gaji::class, 'pinjaman'])->name('pinjaman');
    Route::post('/pinjaman', [Gaji::class, 'pinjamanStore'])->middleware('throttle:30,1')->name('pinjaman.store');
    Route::get('/pinjaman/{id}', [Gaji::class, 'pinjamanShow'])->whereNumber('id')->name('pinjaman.show');
    Route::post('/pinjaman/{id}/batal', [Gaji::class, 'pinjamanCancel'])->whereNumber('id')->name('pinjaman.cancel');
});
