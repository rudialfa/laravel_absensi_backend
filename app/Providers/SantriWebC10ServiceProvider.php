<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C10: web santri pondok / TPQ (beranda, kehadiran, izin, laporan, ngaji, Al-Qur'an, catatan, jadwal, prestasi, libur, sholat). */
class SantriWebC10ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_santri_c10.php'));
        }
    }
}
