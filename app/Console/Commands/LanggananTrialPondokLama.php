<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;

/**
 * C4: pondok / TPQ lama (aktif, belum pernah berlangganan) diberi masa coba sekali, sebelum gerbang langganan API pondok berlaku.
 *
 *   php artisan langganan:trial-pondok-lama              -> hanya menampilkan daftar (tidak mengubah)
 *   php artisan langganan:trial-pondok-lama --jalankan   -> memberi masa coba (paket trial di superadmin)
 */
class LanggananTrialPondokLama extends Command
{
    protected $signature = 'langganan:trial-pondok-lama {--jalankan : benar-benar memberi masa coba}';

    protected $description = 'C4: beri masa coba pondok / TPQ lama yang belum pernah berlangganan';

    public function handle(SubscriptionService $layanan): int
    {
        $daftar = Company::where('type', 'pesantren')->where('is_active', true)->whereDoesntHave('subscriptions')->orderBy('id')->get(['id', 'name']);
        $this->line('Pondok / TPQ aktif tanpa langganan: ' . $daftar->count());
        if (! $this->option('jalankan')) {
            foreach ($daftar as $c) {
                $this->line("  #{$c->id} {$c->name}");
            }
            $this->line('Belum ada yang diubah. Tambahkan --jalankan untuk memberi masa coba.');

            return self::SUCCESS;
        }

        $ok = 0;
        $gagal = 0;
        foreach ($daftar as $c) {
            try {
                $s = $layanan->startTrial($c);
                $ok++;
                $this->line("  #{$c->id} {$c->name}: masa coba sampai " . $s->expires_at?->format('d-m-Y'));
            } catch (\Throwable $e) {
                $gagal++;
                $this->line("  #{$c->id} {$c->name}: GAGAL " . $e->getMessage());
            }
        }
        $this->line("Masa coba diberikan: {$ok} | gagal: {$gagal}");

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
