<?php

namespace App\Providers;

use App\Support\Brand;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Tahap B1: identitas aplikasi (nama, logo, warna) dari superadmin.
 *   Web superadmin : /superadmin/identitas            (routes/web_brand.php)
 *   API publik     : GET /api/public/branding         (routes/api_brand.php) - dibaca aplikasi HP & website
 *   Semua layout web memuat partials.brand-head (favicon + warna), nama dari Brand::name().
 */
class BrandServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // config('app.name') ikut nama dari superadmin (invoice, email, judul halaman lama)
        try {
            config(['app.name' => Brand::name()]);
        } catch (Throwable) {
        }

        if (! $this->app->routesAreCached()) {
            Route::prefix('superadmin/identitas')->name('superadmin.branding.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_brand.php'));
            Route::prefix('api/public')->name('public.')
                ->middleware(['api', 'throttle:120,1'])
                ->group(base_path('routes/api_brand.php'));
        }
    }
}
