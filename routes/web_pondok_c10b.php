<?php

use App\Http\Controllers\Web\Pondok\PondokUstadzLainController as U;
use Illuminate\Support\Facades\Route;

// C10b: tambahan web ustadz (lewat API ustadz yang sama dengan aplikasi HP)
Route::middleware(['auth', 'active', 'tenant.web:pesantren,ustadz'])->prefix('pondok')->name('pondok.web.')->group(function () {
    Route::get('/ringkasan', [U::class, 'ringkasan'])->name('ringkasan');
    Route::get('/analitik', [U::class, 'analitik'])->name('analytics');
    Route::get('/analitik/santri/{id}', [U::class, 'analitikSantri'])->whereNumber('id')->name('analytics.santri');
    Route::get('/sholat', [U::class, 'sholat'])->name('sholat');
    Route::get('/quran', [U::class, 'quran'])->name('quran');
    Route::get('/quran/cari', [U::class, 'quranCari'])->name('quran.search');
    Route::get('/quran/surah/{number}', [U::class, 'quranSurah'])->whereNumber('number')->name('quran.surah');
    Route::get('/quran/santri/{id}', [U::class, 'quranSantri'])->whereNumber('id')->name('quran.santri');
});
