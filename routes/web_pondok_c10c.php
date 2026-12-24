<?php

use App\Http\Controllers\Web\Pondok\PondokAbsenWebController as A;
use Illuminate\Support\Facades\Route;

// C10c: absen ustadz & tandai absen santri lewat web (langganan & peran dijaga tenant.web:pesantren,ustadz)
Route::middleware(['auth', 'active', 'tenant.web:pesantren,ustadz'])->prefix('pondok')->name('pondok.web.')->group(function () {
    Route::get('/absen-saya', [A::class, 'saya'])->name('absen.self');
    Route::post('/absen-saya', [A::class, 'sayaStore'])->middleware('throttle:20,1')->name('absen.self.store');
    Route::get('/tandai-absen', [A::class, 'tandai'])->name('mark');
    Route::post('/tandai-absen', [A::class, 'tandaiStore'])->middleware('throttle:60,1')->name('mark.store');
});
