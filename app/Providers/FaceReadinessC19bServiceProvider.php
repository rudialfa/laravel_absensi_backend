<?php

namespace App\Providers;

use App\Http\Middleware\CatatAplikasiWajah;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * C19b: catat aplikasi lama / baru HR & ustadz (middleware grup api, hanya 6 jalur absen wajah)
 * + halaman superadmin /superadmin/kesiapan-wajah.
 */
class FaceReadinessC19bServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->pushMiddlewareToGroup('api', CatatAplikasiWajah::class);
        if (! $this->app->routesAreCached()) {
            Route::prefix('superadmin/kesiapan-wajah')->name('superadmin.face.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_superadmin_face_c19b.php'));
        }
    }
}
