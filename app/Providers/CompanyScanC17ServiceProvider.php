<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * C17: QR dinamis (dipasang lewat tambalan di ScanService / NameCardApiController), kondisi alat (ScanStationAuth),
 * dan OTA alat scan QR:
 *   API alat        : /api/company/scan/v1/firmware...          (X-Station-Key, pembatas sama dengan scan)
 *   Web superadmin  : /superadmin/absen-scan/firmware...         (unggah, aktifkan, hapus)
 */
class CompanyScanC17ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::prefix('api/company/scan/v1')->middleware(['api', 'throttle:scan-station-key', 'scan.station', 'throttle:scan-station'])
                ->group(base_path('routes/api_company_scan_c17.php'));
            Route::prefix('superadmin/absen-scan/firmware')->name('superadmin.scan.firmware.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_superadmin_scan_c17.php'));
        }
    }
}
