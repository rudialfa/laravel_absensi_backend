<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\Announcement;
use App\Services\School\AnnouncementService;
use Illuminate\Console\Command;

/**
 * Daftar pengumuman sekolah beserta jumlah penerima & yang sudah membaca.
 * (Membuat & menerbitkan pengumuman dilakukan dari aplikasi admin/guru di tahap S4.)
 *
 *   php artisan school:announcements
 *   php artisan school:announcements --limit=50
 */
class SchoolAnnouncements extends Command
{
    use PilihLembaga;

    protected $signature = 'school:announcements {--company= : ID / nama lembaga} {--limit=20 : Jumlah pengumuman terbaru}';

    protected $description = 'Sekolah: daftar pengumuman ke wali beserta statistik dibaca';

    public function handle(AnnouncementService $pengumuman): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }
        $daftar = Announcement::forSchool($cid)->orderByDesc('id')->limit(max(1, (int) $this->option('limit')))->get();
        if ($daftar->isEmpty()) {
            $this->line('(belum ada pengumuman)');

            return self::SUCCESS;
        }
        $this->table(['ID', 'Judul', 'Sasaran', 'Status', 'Tayang', 'Sampai', 'Penerima', 'Dibaca', 'Antrean notif'], $daftar->map(function (Announcement $p) use ($pengumuman) {
            $s = $pengumuman->statistik($p);

            return [
                $p->id,
                mb_substr($p->title, 0, 40),
                $p->audience,
                $p->status,
                $p->publish_at?->format('Y-m-d H:i'),
                $p->expires_at?->format('Y-m-d H:i') ?? '-',
                $s['penerima'],
                $s['dibaca'] . ($s['persen_dibaca'] !== null ? " ({$s['persen_dibaca']}%)" : ''),
                $s['antrean'],
            ];
        })->all());

        return self::SUCCESS;
    }
}
