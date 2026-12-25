<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C16: jam kerja per hari (perusahaan & pondok / TPQ): API aplikasi + simpan dari web. */
class JamKerjaC16ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_jam_kerja_c16.php'));
            Route::middleware('web')->group(base_path('routes/web_jam_kerja_c16.php'));
        }
    }
}
