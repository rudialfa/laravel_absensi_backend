<?php

namespace App\Console\Commands;

use App\Services\School\AttendanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Tandai alpa otomatis untuk siswa yang belum tap.
 *
 *   php artisan school:mark-absent                       (dijalankan scheduler tiap 10 menit)
 *   php artisan school:mark-absent --date=2026-12-14     (mengejar tanggal yang terlewat)
 *   php artisan school:mark-absent --company=12          (hanya satu lembaga)
 */
class SchoolMarkAbsent extends Command
{
    protected $signature = 'school:mark-absent {--date= : Tanggal Y-m-d (kosong = hari ini, menunggu jam alpa otomatis tiap unit)} {--company= : ID lembaga}';

    protected $description = 'Sekolah: tandai siswa aktif yang belum tap sampai jam alpa otomatis sebagai alpa';

    public function handle(AttendanceService $layanan): int
    {
        $tanggal = $this->option('date');
        if ($tanggal !== null) {
            try {
                $tanggal = Carbon::createFromFormat('Y-m-d', $tanggal)->toDateString();
            } catch (\Throwable) {
                $this->error('Format --date harus Y-m-d, contoh 2026-12-14');
                return self::FAILURE;
            }
        }

        $hasil = $layanan->markAbsent(null, $tanggal, $this->option('company') ? (int) $this->option('company') : null);

        $this->line(now()->format('Y-m-d H:i:s') . "  unit diproses: {$hasil['units']}, siswa ditandai alpa: {$hasil['marked']}");

        return self::SUCCESS;
    }
}
