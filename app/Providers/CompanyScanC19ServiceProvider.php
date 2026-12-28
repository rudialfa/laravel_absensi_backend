<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C19: API kondisi alat scan untuk aplikasi HR (lampu flash alat diatur dari sini atau web HR). */
class CompanyScanC19ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_hr_scan_c19.php'));
        }
    }
}
