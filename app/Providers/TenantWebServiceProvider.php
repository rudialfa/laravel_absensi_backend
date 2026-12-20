<?php

namespace App\Providers;

use App\Http\Middleware\TenantWeb;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Tahap W1: web dashboard lembaga.
 *   /hr/...       HR company: dashboard, absensi harian & rekap (Excel/PDF), persetujuan izin/cuti/lembur
 *   /sekolah      halaman awal web sekolah (menu menyusul W4-W8)
 *   /pondok       halaman awal web pondok (menu menyusul W9)
 *   /aplikasi     peran yang tidak memakai web (karyawan, santri, wali, ...): arahan ke aplikasi HP
 * Login web mengarahkan setiap peran lewat App\Support\Web\TenantHome.
 */
class TenantWebServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('tenant.web', TenantWeb::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware(['web', 'auth'])->group(base_path('routes/web_tenant.php'));
            Route::prefix('hr')->middleware(['web', 'auth', 'active', 'tenant.web:company,hr'])->group(base_path('routes/web_hr.php'));
        }
    }
}
