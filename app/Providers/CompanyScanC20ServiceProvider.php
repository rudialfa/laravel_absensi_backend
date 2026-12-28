<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C20: QR setup alat scan (kode sekali pakai dari aplikasi HR, ditukar alat dengan kunci baru). */
class CompanyScanC20ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_company_scan_c20.php'));
        }
    }
}
