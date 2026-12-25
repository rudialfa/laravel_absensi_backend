<?php

use App\Http\Controllers\Api\Santri\SantriPrayerController;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\ContextMiddleware;
use Illuminate\Support\Facades\Route;

// C15: jadwal sholat untuk santri DAN ustadz. Dulu grup santri (routes/api.php) menimpa grup ustadz dengan
// alamat yang sama, sehingga aplikasi ustadz selalu ditolak 403. Controller ini sudah mengizinkan kedua peran.
// /prayers/methods (khusus ustadz) tetap di routes/api.php.
Route::prefix('pesantren/prayers')
    ->middleware(['auth:sanctum', ContextMiddleware::class . ':pesantren', CheckSubscription::class])
    ->group(function () {
        Route::get('/today', [SantriPrayerController::class, 'today'])->name('c15.prayers.today');
        Route::get('/next', [SantriPrayerController::class, 'next'])->name('c15.prayers.next');
        Route::get('/monthly', [SantriPrayerController::class, 'monthly'])->name('c15.prayers.monthly');
        Route::get('/{date}', [SantriPrayerController::class, 'byDate'])->where('date', '^\d{4}-\d{2}-\d{2}$')->name('c15.prayers.date');
    });
