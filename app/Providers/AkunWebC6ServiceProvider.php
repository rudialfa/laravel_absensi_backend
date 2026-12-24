<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * C6: halaman akun di web untuk SEMUA peran lembaga (HR, karyawan, admin / guru / staf sekolah, ustadz, santri):
 * profil & password, notifikasi, chat, bantuan (artikel, tiket, kebijakan). Sama dengan menu di aplikasi HP.
 */
class AkunWebC6ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_akun_c6.php'));
        }
    }
}
