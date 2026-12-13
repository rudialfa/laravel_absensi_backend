<?php

namespace App\Console\Commands;

use App\Services\School\PointService;
use App\Support\School\SchoolGate;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/**
 * Samakan poin otomatis (terlambat, alpa, bolos jam pelajaran) dengan absensi beberapa hari terakhir.
 * Dijalankan scheduler tiap 30 menit; aman diulang (tidak pernah dobel, koreksi absensi membatalkan poinnya).
 * Sekolah yang terkunci (disuspend / langganan habis) dilewati.
 *
 *   php artisan school:points-sync
 *   php artisan school:points-sync --company=3 --days=30
 */
class SchoolPointsSync extends Command
{
    protected $signature = 'school:points-sync
        {--company= : ID lembaga (bawaan: semua sekolah aktif)}
        {--days=14 : Jumlah hari ke belakang yang diperiksa}';

    protected $description = 'Sekolah: buat / batalkan poin pelanggaran otomatis dari absensi (terlambat, alpa, bolos pelajaran)';

    public function handle(PointService $poin): int
    {
        $hari = max(1, min(400, (int) $this->option('days')));
        $dari = Carbon::today()->subDays($hari)->toDateString();
        $sampai = Carbon::today()->addDay()->toDateString();

        $gagal = 0;
        foreach (SchoolGate::idAktif($this->option('company') ? (int) $this->option('company') : null, $dilewati) as $cid) {
            try {
                $h = $poin->sinkron($cid, $dari, $sampai);
                if ($h['dibuat'] || $h['dipulihkan'] || $h['dibatalkan']) {
                    $this->line(now()->format('Y-m-d H:i:s') . "  lembaga #{$cid}: poin dibuat {$h['dibuat']}, dipulihkan {$h['dipulihkan']}, dibatalkan {$h['dibatalkan']}");
                }
            } catch (Throwable $e) {
                $gagal++;
                report($e);
                $this->error("lembaga #{$cid}: " . $e->getMessage());
            }
        }

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
