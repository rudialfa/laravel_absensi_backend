<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C8: web karyawan perusahaan — izin, cuti, lembur, laporan harian & bulanan. */
class KaryawanWebC8ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_karyawan_c8.php'));
        }
    }
}
