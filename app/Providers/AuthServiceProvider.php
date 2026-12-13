<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Pemetaan model ke policy.
     *
     * Tahap S0: semua policy modul sekolah lama dihapus bersama modelnya.
     * Policy modul sekolah versi baru (RFID) didaftarkan mulai tahap S1.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        //
    }
}
