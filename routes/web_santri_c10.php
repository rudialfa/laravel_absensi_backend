<?php

use App\Http\Controllers\Web\Santri\SantriInfoController as Info;
use App\Http\Controllers\Web\Santri\SantriLaporanController as Lap;
use App\Http\Controllers\Web\Santri\SantriNgajiController as Ngaji;
use Illuminate\Support\Facades\Route;

// C10: web santri (lewat API santri yang sama dengan aplikasi HP; langganan & peran dijaga tenant.web:pesantren,santri)
Route::middleware(['auth', 'active', 'tenant.web:pesantren,santri'])->prefix('santri')->name('santri.web.')->group(function () {
    Route::get('/', [Info::class, 'home'])->name('home');
    Route::get('/kehadiran', [Info::class, 'kehadiran'])->name('kehadiran');
    Route::get('/sholat', [Info::class, 'sholat'])->name('sholat');
    Route::get('/prestasi', [Info::class, 'prestasi'])->name('prestasi');
    Route::get('/libur', [Info::class, 'libur'])->name('libur');

    Route::get('/catatan', [Info::class, 'catatan'])->name('catatan');
    Route::get('/catatan/{id}', [Info::class, 'catatanShow'])->whereNumber('id')->name('catatan.show');
    Route::get('/jadwal', [Info::class, 'jadwal'])->name('jadwal');
    Route::get('/jadwal/{id}', [Info::class, 'jadwalShow'])->whereNumber('id')->name('jadwal.show');
    Route::post('/jadwal/{id}/jawab', [Info::class, 'jadwalRespond'])->whereNumber('id')->middleware('throttle:30,1')->name('jadwal.respond');

    Route::get('/izin', [Lap::class, 'izin'])->name('izin');
    Route::post('/izin', [Lap::class, 'izinStore'])->middleware('throttle:30,1')->name('izin.store');
    Route::post('/izin/{id}/batal', [Lap::class, 'izinCancel'])->whereNumber('id')->name('izin.cancel');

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

    Route::get('/ngaji', [Ngaji::class, 'ngaji'])->name('ngaji');
    Route::get('/ngaji/unduh', [Ngaji::class, 'ngajiExport'])->name('ngaji.export');
    Route::get('/quran', [Ngaji::class, 'quran'])->name('quran');
    Route::get('/quran/{number}', [Ngaji::class, 'surah'])->whereNumber('number')->name('quran.surah');
});
