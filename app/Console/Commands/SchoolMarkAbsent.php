<?php

namespace App\Console\Commands;

use App\Services\School\AttendanceService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Tandai alpa otomatis untuk siswa dan pegawai yang belum tap.
 *
 *   php artisan school:mark-absent                       (dijalankan scheduler tiap 10 menit)
 *   php artisan school:mark-absent --date=2026-12-14     (mengejar tanggal yang terlewat)
 *   php artisan school:mark-absent --company=12          (hanya satu lembaga)
 *   php artisan school:mark-absent --tanpa-pegawai       (hanya siswa)
 */
class SchoolMarkAbsent extends Command
{
    protected $signature = 'school:mark-absent
        {--date= : Tanggal Y-m-d (kosong = hari ini, menunggu jam alpa otomatis)}
        {--company= : ID lembaga}
        {--tanpa-pegawai : Jangan proses pegawai}';

    protected $description = 'Sekolah: tandai siswa & pegawai aktif yang belum tap sampai jam alpa otomatis sebagai alpa';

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
        $lembaga = $this->option('company') ? (int) $this->option('company') : null;

        $hasil = $layanan->markAbsent(null, $tanggal, $lembaga);
        $this->line(now()->format('Y-m-d H:i:s') . "  unit diproses: {$hasil['units']}, siswa ditandai alpa: {$hasil['marked']}");

        if (!$this->option('tanpa-pegawai')) {
            $p = $layanan->markStaffAbsent(null, $tanggal, $lembaga);
            $this->line(now()->format('Y-m-d H:i:s') . "  pegawai diproses: {$p['staff']}, pegawai ditandai alpa: {$p['marked']}");
        }

        return self::SUCCESS;
    }
}
