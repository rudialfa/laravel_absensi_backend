<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C10c: absen ustadz (selfie + GPS) & tandai absen santri (foto + GPS) lewat web pondok. */
class PondokWebC10cServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_pondok_c10c.php'));
        }
    }
}
