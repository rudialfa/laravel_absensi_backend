<?php

namespace App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/** C18: jadwal peringatan alat scan (scan:alat-cek tiap 5 menit). */
class CompanyScanC18ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $jadwal) {
            $jadwal->command('scan:alat-cek')->everyFiveMinutes()->withoutOverlapping(10)
                ->appendOutputTo(storage_path('logs/scan-alat.log'));
        });
    }
}
