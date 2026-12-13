<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPlan;
use Illuminate\Console\Command;

/**
 * Atur batas siswa & jenis lembaga pada paket langganan (sementara form panel super admin belum memuatnya).
 *
 *   php artisan school:plan-quota                                   (daftar paket)
 *   php artisan school:plan-quota sekolah-300 --max-students=300 --type=school
 *   php artisan school:plan-quota sekolah-300 --tanpa-batas         (hapus batas siswa)
 *   php artisan school:plan-quota trial --semua-jenis               (paket berlaku untuk semua jenis lembaga)
 */
class SchoolPlanQuota extends Command
{
    protected $signature = 'school:plan-quota
        {paket? : ID atau slug paket}
        {--max-students= : Batas siswa aktif}
        {--tanpa-batas : Hapus batas siswa}
        {--type= : Jenis lembaga khusus paket ini: school, company, pesantren}
        {--semua-jenis : Paket berlaku untuk semua jenis lembaga}';

    protected $description = 'Langganan: atur batas siswa dan jenis lembaga pada paket';

    private const JENIS = ['school', 'company', 'pesantren'];

    public function handle(): int
    {
        $kunci = $this->argument('paket');
        if ($kunci !== null) {
            $paket = SubscriptionPlan::query()->where('slug', $kunci)->orWhere('id', ctype_digit((string) $kunci) ? (int) $kunci : 0)->first();
            if (!$paket) {
                $this->error("Paket \"{$kunci}\" tidak ditemukan.");

                return self::FAILURE;
            }
            $ubah = [];
            if ($this->option('tanpa-batas')) {
                $ubah['max_students'] = null;
            } elseif ($this->option('max-students') !== null) {
                $n = (string) $this->option('max-students');
                if (!ctype_digit($n) || (int) $n < 1) {
                    $this->error('--max-students harus angka bulat >= 1.');

                    return self::FAILURE;
                }
                $ubah['max_students'] = (int) $n;
            }
            if ($this->option('semua-jenis')) {
                $ubah['company_type'] = null;
            } elseif ($this->option('type') !== null) {
                $t = strtolower((string) $this->option('type'));
                if (!in_array($t, self::JENIS, true)) {
                    $this->error('--type harus: ' . implode(', ', self::JENIS));

                    return self::FAILURE;
                }
                $ubah['company_type'] = $t;
            }
            if (!$ubah) {
                $this->error('Tidak ada yang diubah. Pakai --max-students, --tanpa-batas, --type, atau --semua-jenis.');

                return self::FAILURE;
            }
            $paket->forceFill($ubah)->save();
            $this->info("Paket {$paket->name} diperbarui.");
        }

        $this->table(['ID', 'Paket', 'Slug', 'Gratis', 'Aktif', 'Durasi', 'Untuk', 'Batas siswa'], SubscriptionPlan::orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => [
            $p->id, $p->name, $p->slug, $p->is_free ? 'ya' : 'tidak', $p->is_active ? 'ya' : 'tidak', $p->duration_days . ' hari',
            $p->company_type ?? 'semua', $p->max_students ?? 'tanpa batas',
        ])->all());

        return self::SUCCESS;
    }
}
