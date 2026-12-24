<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C7: web karyawan perusahaan (beranda, absen selfie + GPS bila dinyalakan HR, riwayat, shift & libur) + pengaturan HR absen web. */
class KaryawanWebC7ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_karyawan_c7.php'));
        }
    }
}
