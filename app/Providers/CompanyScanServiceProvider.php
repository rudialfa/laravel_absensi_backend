<?php

namespace App\Providers;

use App\Http\Middleware\ScanStationAuth;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Tahap H3: absen company dengan scan QR kartu nama.
 *   API stasiun     : /api/company/scan/v1/{ping,scan,batch}   (header X-Station-Key)
 *   Kios web        : /kios                                     (PC/tablet kantor + scanner USB + webcam)
 *   Web HR          : /absen-scan/...                           (aktifkan, aturan absen HP, stasiun, riwayat)
 *   Web superadmin  : /superadmin/absen-scan/...                (alat scanner dari inventaris, kunci)
 * Absen HP dibatasi (hanya dinas luar) lewat ScanPolicy, HANYA bila HR mengaktifkan absen scan.
 */
class CompanyScanServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('scan.station', ScanStationAuth::class);

        RateLimiter::for('scan-station', function (Request $request) {
            $st = $request->attributes->get('scan_station');

            return Limit::perMinute(120)->by('scan-station:' . ($st?->id ?? $request->ip()));
        });
        RateLimiter::for('scan-station-key', fn (Request $request) => Limit::perMinute(300)->by('scan-key:' . $request->ip()));

        if (! $this->app->routesAreCached()) {
            Route::prefix('api/company/scan/v1')->middleware(['api', 'throttle:scan-station-key', 'scan.station', 'throttle:scan-station'])
                ->group(base_path('routes/api_company_scan.php'));
            Route::middleware(['web'])->group(base_path('routes/web_company_scan.php'));
            Route::prefix('superadmin/absen-scan')->name('superadmin.scan.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_superadmin_scan.php'));
        }
    }
}
