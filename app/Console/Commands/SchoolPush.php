<?php

namespace App\Console\Commands;

use App\Services\School\GuardianPushService;
use Illuminate\Console\Command;

/**
 * S4c: kirim notifikasi wali murid. Dijadwalkan tiap menit oleh SchoolServiceProvider.
 *
 *   php artisan school:push            kumpulkan (alpa, pengumuman, ambang poin) + kirim antrean
 *   php artisan school:push --prune    bersihkan kotak keluar lama (dijadwalkan harian)
 */
class SchoolPush extends Command
{
    protected $signature = 'school:push {--batas=200 : maksimal notifikasi dikirim per jalan} {--prune : hanya bersihkan kotak keluar lama}';

    protected $description = 'Sekolah: kirim notifikasi push FCM ke wali murid (absen, izin, alpa, pengumuman, poin)';

    public function handle(GuardianPushService $push): int
    {
        if ($this->option('prune')) {
            $this->line(now()->format('Y-m-d H:i:s') . '  kotak keluar dibersihkan: ' . $push->bersihkan());

            return self::SUCCESS;
        }

        $baru = $push->kumpulkan();
        $h = $push->kirim(max(1, (int) $this->option('batas')));

        if (array_sum($baru) || $h['diproses'] || ($h['menunggu'] ?? 0) > 0) {
            $this->line(now()->format('Y-m-d H:i:s')
                . "  antre baru: alpa {$baru['alpa']}, pengumuman {$baru['pengumuman']}, poin {$baru['poin']}"
                . " | diproses {$h['diproses']}, terkirim {$h['terkirim']}, tanpa HP {$h['tanpa_hp']}, ulang {$h['ulang']}, gagal {$h['gagal']}, token dibuang {$h['token_dibuang']}"
                . ($h['fcm_siap'] ? '' : " | FCM BELUM DIATUR ({$h['menunggu']} menunggu)"));
        }

        return self::SUCCESS;
    }
}
