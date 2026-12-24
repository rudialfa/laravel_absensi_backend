<?php

use App\Http\Controllers\Web\Karyawan\KaryawanLaporanController as Lap;
use App\Http\Controllers\Web\Karyawan\KaryawanPengajuanController as Aju;
use Illuminate\Support\Facades\Route;

// C8: izin, cuti, lembur, laporan harian & bulanan karyawan (langganan & peran dijaga tenant.web:company,employee)
Route::middleware(['auth', 'active', 'tenant.web:company,employee'])->prefix('karyawan')->name('karyawan.')->group(function () {
    Route::get('/izin', [Aju::class, 'izin'])->name('izin');
    Route::post('/izin', [Aju::class, 'izinStore'])->middleware('throttle:30,1')->name('izin.store');
    Route::post('/izin/{id}/batal', [Aju::class, 'izinCancel'])->whereNumber('id')->name('izin.cancel');

    Route::get('/cuti', [Aju::class, 'cuti'])->name('cuti');
    Route::post('/cuti', [Aju::class, 'cutiStore'])->middleware('throttle:30,1')->name('cuti.store');
    Route::post('/cuti/{id}/batal', [Aju::class, 'cutiCancel'])->whereNumber('id')->name('cuti.cancel');

    Route::get('/lembur', [Aju::class, 'lembur'])->name('lembur');
    Route::post('/lembur', [Aju::class, 'lemburStore'])->middleware('throttle:30,1')->name('lembur.store');
    Route::post('/lembur/{id}/batal', [Aju::class, 'lemburCancel'])->whereNumber('id')->name('lembur.cancel');

    Route::get('/laporan-harian', [Lap::class, 'harian'])->name('harian');
    Route::get('/laporan-harian/unduh', [Lap::class, 'harianExport'])->name('harian.export');
    Route::post('/laporan-harian', [Lap::class, 'harianStore'])->middleware('throttle:30,1')->name('harian.store');
    Route::post('/laporan-harian/{id}', [Lap::class, 'harianUpdate'])->whereNumber('id')->middleware('throttle:30,1')->name('harian.update');

    Route::get('/laporan-bulanan', [Lap::class, 'bulanan'])->name('bulanan');
    Route::get('/laporan-bulanan/unduh', [Lap::class, 'bulananExport'])->name('bulanan.export');
    Route::get('/laporan-bulanan/baru', [Lap::class, 'bulananCreate'])->name('bulanan.create');
    Route::post('/laporan-bulanan', [Lap::class, 'bulananStore'])->middleware('throttle:30,1')->name('bulanan.store');
    Route::get('/laporan-bulanan/{id}', [Lap::class, 'bulananEdit'])->whereNumber('id')->name('bulanan.edit');
    Route::post('/laporan-bulanan/{id}', [Lap::class, 'bulananUpdate'])->whereNumber('id')->middleware('throttle:30,1')->name('bulanan.update');
    Route::delete('/laporan-bulanan/{id}', [Lap::class, 'bulananDestroy'])->whereNumber('id')->name('bulanan.destroy');
});
