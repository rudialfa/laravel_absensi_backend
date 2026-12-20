<?php

namespace App\Modules\NameCard\Providers;

use App\Models\SubscriptionInvoice;
use App\Modules\NameCard\Contracts\CardData;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\UserCardData;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Tahap H2: kartu nama karyawan company.
 *   Web HR          : /kartu-nama/...                      (routes/web.php)   desain, editor, cetak, beli paket
 *   Web superadmin  : /superadmin/kartu-nama/...            (routes/superadmin.php) paket per perusahaan & harga
 *                     /superadmin/kartu-nama/template/...   (routes/admin.php) kelola template
 *   API             : /api/company/name-card/...            (routes/api.php)   kartu saya (aplikasi HP)
 *   Tagihan         : tagihan purpose 'namecard' -> paket aktif saat lunas, langganan tidak diperpanjang
 */
class NameCardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CardData::class, UserCardData::class);
        $this->app->singleton(NameCardBilling::class);

        // Gambar dari editor disimpan di public/image/name-card (sama seperti foto absen, tanpa storage:link).
        if (! config('filesystems.disks.namecard')) {
            config(['filesystems.disks.namecard' => [
                'driver' => 'local', 'root' => public_path('image'), 'url' => '/image', 'visibility' => 'public', 'throw' => false,
            ]]);
        }
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../views', 'namecard');

        if (! $this->app->routesAreCached()) {
            Route::prefix('kartu-nama')->name('namecard.')->middleware(['web', 'auth', 'active'])
                ->group(__DIR__ . '/../routes/web.php');
            Route::prefix('superadmin/kartu-nama/template')->name('namecard.admin.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(__DIR__ . '/../routes/admin.php');
            Route::prefix('superadmin/kartu-nama')->name('superadmin.namecard.')
                ->middleware(['web', 'auth', 'active', 'context:system,superadmin'])
                ->group(__DIR__ . '/../routes/superadmin.php');
            Route::prefix('api/company/name-card')->name('company.namecard.')
                ->middleware(['api', 'auth:sanctum', 'context:company'])
                ->group(__DIR__ . '/../routes/api.php');

            // Login web HR diarahkan ke route company.dashboard. Selama halaman dashboard HR belum ada,
            // arahkan ke halaman kartu nama supaya login HR di web tidak error.
            $this->app->booted(function () {
                Route::getRoutes()->refreshNameLookups();
                if (! Route::has('company.dashboard')) {
                    Route::middleware(['web', 'auth'])->get('/hr/beranda', fn () => redirect()->route('namecard.index'))
                        ->name('company.dashboard');
                    Route::getRoutes()->refreshNameLookups();
                }
            });
        }

        SubscriptionInvoice::updated(function (SubscriptionInvoice $inv) {
            if ($inv->wasChanged('status') && $inv->status === 'paid' && NameCardBilling::untukKartuNama($inv)) {
                try {
                    app(NameCardBilling::class)->tandaiLunas($inv);
                } catch (Throwable $e) {
                    Log::error('Kartu nama: gagal mengaktifkan paket setelah tagihan lunas', ['invoice' => $inv->id, 'error' => $e->getMessage()]);
                }
            }
        });
    }
}
