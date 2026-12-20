<?php

namespace App\Providers;

use App\Models\SubscriptionInvoice;
use App\Services\Hardware\HardwareBillingService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Tahap H1: inventaris & sewa hardware.
 *   - API superadmin   : /api/system/hardware/...   (routes/api_hardware.php)
 *   - Web superadmin   : /superadmin/hardware/...   (routes/web_hardware.php)
 *   - Tagihan langganan: biaya hardware ditambahkan otomatis saat tagihan dibuat, dan dicatat lunas saat tagihan lunas
 *   - Jadwal           : hardware:tarik tiap hari (alat pelanggan yang langganannya berakhir -> harus ditarik)
 * Kode tagihan / pembayaran company TIDAK diubah: dipasang lewat event model SubscriptionInvoice.
 */
class HardwareServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::prefix('api/system/hardware')
                ->middleware(['api', 'auth:sanctum', 'context:system,superadmin'])
                ->group(base_path('routes/api_hardware.php'));
            Route::prefix('superadmin/hardware')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(base_path('routes/web_hardware.php'));
        }

        SubscriptionInvoice::created(function (SubscriptionInvoice $inv) {
            try {
                app(HardwareBillingService::class)->lampirkan($inv);
            } catch (Throwable $e) {
                // Tagihan langganan tetap terbit walau biaya hardware gagal dilampirkan.
                Log::error('Hardware: gagal melampirkan biaya ke tagihan', ['invoice' => $inv->id, 'error' => $e->getMessage()]);
            }
        });

        SubscriptionInvoice::updated(function (SubscriptionInvoice $inv) {
            if ($inv->wasChanged('status') && $inv->status === 'paid') {
                try {
                    app(HardwareBillingService::class)->tandaiLunas($inv);
                } catch (Throwable $e) {
                    Log::error('Hardware: gagal mencatat pelunasan biaya hardware', ['invoice' => $inv->id, 'error' => $e->getMessage()]);
                }
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $jadwal) {
            $jadwal->command('hardware:tarik')->dailyAt('01:23')->withoutOverlapping(30)
                ->appendOutputTo(storage_path('logs/hardware.log'));
        });
    }
}
