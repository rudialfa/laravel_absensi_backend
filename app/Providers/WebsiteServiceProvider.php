<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Tahap B2: pengelola isi website dari superadmin (menu Website).
 *   /superadmin/website          konten halaman, blog, kategori, pesan masuk   (routes/web_website_admin.php)
 * Halaman website publik menyusul di tahap B3.
 */
class WebsiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::prefix('superadmin/website')->name('superadmin.website.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_website_admin.php'));
            // B3: website publik (beranda, produk, harga, blog, tentang, FAQ, kontak, kebijakan, sitemap)
            Route::name('web.')->middleware('web')->group(base_path('routes/web_website.php'));
        }
    }
}
