<?php

namespace App\Console\Commands;

use App\Services\School\ActivityService;
use App\Support\School\SchoolGate;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Alpa otomatis untuk kegiatan wajib setelah sesinya selesai. Sekolah yang terkunci dilewati.
 *
 *   php artisan school:activity-absent                     (dijalankan scheduler tiap 10 menit)
 *   php artisan school:activity-absent --date=2026-12-18   (mengejar tanggal yang terlewat)
 */
class SchoolActivityAbsent extends Command
{
    protected $signature = 'school:activity-absent {--date= : Tanggal Y-m-d (kosong = sesi hari ini yang sudah selesai)} {--company= : ID lembaga}';

    protected $description = 'Sekolah: tandai peserta kegiatan wajib yang tidak tap sebagai alpa (atau izin/sakit bila ada izin disetujui)';

    public function handle(ActivityService $layanan): int
    {
        $tanggal = $this->option('date');
        if ($tanggal !== null) {
            try {
                $tanggal = Carbon::createFromFormat('Y-m-d', $tanggal)->toDateString();
            } catch (\Throwable) {
                $this->error('Format --date harus Y-m-d, contoh 2026-12-18');
                return self::FAILURE;
            }
        }

        $total = ['sessions' => 0, 'marked' => 0];
        foreach (SchoolGate::idAktif($this->option('company') ? (int) $this->option('company') : null, $dilewati) as $cid) {
            $h = $layanan->markAbsent(null, $tanggal, $cid);
            $total['sessions'] += $h['sessions'];
            $total['marked'] += $h['marked'];
        }

        $this->line(now()->format('Y-m-d H:i:s') . "  sesi diproses: {$total['sessions']}, peserta ditandai: {$total['marked']}");
        foreach ($dilewati as $d) {
            $this->line(now()->format('Y-m-d H:i:s') . "  lembaga #{$d['company_id']} dilewati: {$d['kode']}");
        }

        return self::SUCCESS;
    }
}
