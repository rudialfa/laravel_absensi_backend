<?php

namespace App\Console\Commands;

use App\Services\School\BoardingService;
use App\Support\School\SchoolGate;
use Illuminate\Console\Command;

/**
 * Santri yang belum kembali ke asrama padahal batas izinnya sudah lewat:
 * kirim peristiwa BoardingLeaveOverdue (satu kali per izin; notifikasinya dipasang di S4).
 * Sekolah yang terkunci dilewati.
 *
 *   php artisan school:boarding-overdue        (dijalankan scheduler tiap 10 menit)
 */
class SchoolBoardingOverdue extends Command
{
    protected $signature = 'school:boarding-overdue {--company= : ID lembaga}';

    protected $description = 'Sekolah: tandai izin asrama yang lewat batas kembali tetapi santrinya belum tap masuk';

    public function handle(BoardingService $layanan): int
    {
        $jumlah = 0;
        foreach (SchoolGate::idAktif($this->option('company') ? (int) $this->option('company') : null, $dilewati) as $cid) {
            $jumlah += $layanan->markOverdue(null, $cid);
        }

        $this->line(now()->format('Y-m-d H:i:s') . "  izin lewat batas yang baru ditandai: {$jumlah}");
        foreach ($dilewati as $d) {
            $this->line(now()->format('Y-m-d H:i:s') . "  lembaga #{$d['company_id']} dilewati: {$d['kode']}");
        }

        return self::SUCCESS;
    }
}
