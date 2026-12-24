<?php

namespace App\Providers;

use App\Http\Middleware\CheckSubscription;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * C4: daftar lembaga & langganan lewat web; gerbang langganan API pondok / TPQ.
 *   - /daftar           : daftar lembaga baru (perusahaan, sekolah, pondok / TPQ) — sama dengan aplikasi HP
 *   - /langganan        : status, masa coba, pilih paket, bayar VA / QRIS, cek pembayaran (memakai API yang sama dengan aplikasi)
 *   - API /api/pesantren/* ikut dikunci bila langganan pondok berakhir (sama seperti API perusahaan)
 */
class LanggananServiceProvider extends ServiceProvider
{
    /** Sama dengan API perusahaan: bagian ini tidak pernah dikunci (lihat CheckSubscription). */
    public const BEBAS = ['notifications', 'support-tickets', 'help-articles', 'policies'];

    public static function dikunci(string $uri): bool
    {
        if (! str_starts_with($uri, 'api/pesantren/')) {
            return false;
        }
        foreach (self::BEBAS as $b) {
            if (str_contains($uri, '/' . $b)) {
                return false;
            }
        }

        return true;
    }

    public function boot(): void
    {
        // penanggung jawab billing pondok / TPQ = ustadz pengelola (bila belum diatur di config/subscription.php)
        if (config('subscription.billing_roles.pesantren') === null) {
            config(['subscription.billing_roles.pesantren' => 'ustadz']);
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(base_path('routes/web_langganan.php'));
        }

        $this->app->booted(function () {
            foreach (Route::getRoutes()->getRoutes() as $r) {
                if (self::dikunci($r->uri()) && ! in_array(CheckSubscription::class, (array) $r->middleware(), true)) {
                    $r->middleware(CheckSubscription::class);
                }
            }
        });
    }
}
