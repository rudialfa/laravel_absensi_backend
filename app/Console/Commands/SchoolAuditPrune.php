<?php

namespace App\Console\Commands;

use App\Services\School\AuditService;
use Illuminate\Console\Command;

/**
 * Hapus catatan audit yang sudah lama (bawaan: lebih dari 730 hari / 2 tahun, minimal 30 hari).
 *
 *   php artisan school:audit-prune               (dijalankan scheduler tiap bulan)
 *   php artisan school:audit-prune --days=1095   (simpan 3 tahun)
 */
class SchoolAuditPrune extends Command
{
    protected $signature = 'school:audit-prune {--days=730 : Simpan catatan selama sekian hari}';

    protected $description = 'Sekolah: hapus catatan audit log yang lebih lama dari batas simpan';

    public function handle(AuditService $audit): int
    {
        $hari = max(30, (int) $this->option('days'));
        $n = $audit->prune($hari);
        $this->line(now()->format('Y-m-d H:i:s') . "  catatan audit lebih dari {$hari} hari yang dihapus: {$n}");

        return self::SUCCESS;
    }
}
