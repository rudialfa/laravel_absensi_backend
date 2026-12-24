<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C11: web wali murid (masuk / aktivasi dengan nomor HP, anak saya, kehadiran, poin, izin, izin asrama, pengumuman, akun). */
class WaliWebC11ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_wali_c11.php'));
        }
    }
}
