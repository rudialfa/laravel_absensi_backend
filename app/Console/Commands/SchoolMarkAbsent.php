<?php

namespace App\Console\Commands;

use App\Services\School\AttendanceService;
use App\Support\School\SchoolGate;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Tandai alpa otomatis untuk siswa dan pegawai yang belum tap.
 * Sekolah yang terkunci (disuspend / langganan habis) DILEWATI, supaya tidak terjadi alpa massal
 * ketika perangkat tap memang sedang ditolak.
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

        $aktif = SchoolGate::idAktif($this->option('company') ? (int) $this->option('company') : null, $dilewati);
        $siswa = ['units' => 0, 'marked' => 0];
        $pegawai = ['staff' => 0, 'marked' => 0];
        foreach ($aktif as $cid) {
            $h = $layanan->markAbsent(null, $tanggal, $cid);
            $siswa['units'] += $h['units'];
            $siswa['marked'] += $h['marked'];
            if (!$this->option('tanpa-pegawai')) {
                $p = $layanan->markStaffAbsent(null, $tanggal, $cid);
                $pegawai['staff'] += $p['staff'];
                $pegawai['marked'] += $p['marked'];
            }
        }

        $this->line(now()->format('Y-m-d H:i:s') . "  unit diproses: {$siswa['units']}, siswa ditandai alpa: {$siswa['marked']}");
        if (!$this->option('tanpa-pegawai')) {
            $this->line(now()->format('Y-m-d H:i:s') . "  pegawai diproses: {$pegawai['staff']}, pegawai ditandai alpa: {$pegawai['marked']}");
        }
        $this->laporDilewati($dilewati);

        return self::SUCCESS;
    }

    private function laporDilewati(array $dilewati): void
    {
        foreach ($dilewati as $d) {
            $this->line(now()->format('Y-m-d H:i:s') . "  lembaga #{$d['company_id']} dilewati: {$d['kode']}");
        }
    }
}
