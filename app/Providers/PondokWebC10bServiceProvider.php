<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C10b: tambahan web ustadz (ringkasan, analitik, jadwal sholat, Al-Qur'an). */
class PondokWebC10bServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_pondok_c10b.php'));
        }
    }
}
