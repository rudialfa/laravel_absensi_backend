<?php

namespace App\Console\Commands;

use App\Services\School\PointService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Samakan poin otomatis (terlambat, alpa, bolos jam pelajaran) dengan absensi beberapa hari terakhir.
 * Dijalankan scheduler tiap 30 menit; aman diulang (tidak pernah dobel, koreksi absensi membatalkan poinnya).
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
        $sekolah = DB::table('companies')->where('type', 'school')->where('is_active', 1)
            ->when($this->option('company'), fn ($q) => $q->where('id', (int) $this->option('company')))
            ->pluck('id');

        $gagal = 0;
        foreach ($sekolah as $cid) {
            try {
                $h = $poin->sinkron((int) $cid, $dari, $sampai);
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
