<?php

namespace App\Console\Commands;

use App\Services\School\BoardingService;
use Illuminate\Console\Command;

/**
 * Santri yang belum kembali ke asrama padahal batas izinnya sudah lewat:
 * kirim peristiwa BoardingLeaveOverdue (satu kali per izin; notifikasinya dipasang di S4).
 *
 *   php artisan school:boarding-overdue        (dijalankan scheduler tiap 10 menit)
 */
class SchoolBoardingOverdue extends Command
{
    protected $signature = 'school:boarding-overdue {--company= : ID lembaga}';

    protected $description = 'Sekolah: tandai izin asrama yang lewat batas kembali tetapi santrinya belum tap masuk';

    public function handle(BoardingService $layanan): int
    {
        $jumlah = $layanan->markOverdue(null, $this->option('company') ? (int) $this->option('company') : null);

        $this->line(now()->format('Y-m-d H:i:s') . "  izin lewat batas yang baru ditandai: {$jumlah}");

        return self::SUCCESS;
    }
}
