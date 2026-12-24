<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * C5: bagian web HR yang dulu hanya ada di aplikasi HP —
 * profil & logo perusahaan, lokasi & jam absen, hari kerja & notifikasi, tandai absen manual (foto + lokasi),
 * analitik kehadiran, dan unduhan PDF (izin, cuti, lembur, libur, catatan, shift, jadwal).
 */
class HrWebC5ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_hr_c5.php'));
        }
    }
}
