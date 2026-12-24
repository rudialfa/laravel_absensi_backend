<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C9: web karyawan perusahaan — catatan HR, slip gaji, pinjaman, jadwal & undangan, KPI, kartu nama. */
class KaryawanWebC9ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_karyawan_c9.php'));
        }
    }
}
