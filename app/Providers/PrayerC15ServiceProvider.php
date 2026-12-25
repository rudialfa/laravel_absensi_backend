<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C15: route jadwal sholat bersama untuk santri & ustadz (API). */
class PrayerC15ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_prayer_c15.php'));
        }
    }
}
