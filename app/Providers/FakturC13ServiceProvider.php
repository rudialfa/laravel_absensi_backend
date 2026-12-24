<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C13: faktur pembelian PDF (tagihan lunas) untuk lembaga (web + aplikasi) dan superadmin, kop faktur diatur superadmin. */
class FakturC13ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_faktur_c13.php'));
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_faktur_c13.php'));
        }
    }
}
