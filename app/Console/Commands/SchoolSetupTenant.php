<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\School\SchoolUnit;
use App\Services\School\SchoolTenantService;
use Illuminate\Console\Command;

/**
 * Siapkan lembaga bertipe sekolah yang belum punya unit (misalnya dibuat sebelum tahap S8a).
 * Lembaga sekolah baru disiapkan otomatis; perintah ini untuk yang lama atau bila penyiapan otomatis gagal.
 *
 *   php artisan school:setup-tenant                      (semua sekolah yang belum punya unit)
 *   php artisan school:setup-tenant --company=12 --jenjang=smp
 */
class SchoolSetupTenant extends Command
{
    protected $signature = 'school:setup-tenant
        {--company= : ID lembaga (bawaan: semua sekolah yang belum punya unit)}
        {--jenjang= : Jenjang unit pertama: tk, sd, mi, smp, mts, sma, ma, smk, lainnya}';

    protected $description = 'Sekolah: buat unit pertama untuk lembaga sekolah yang belum disiapkan';

    public function handle(SchoolTenantService $layanan): int
    {
        $jenjang = $this->option('jenjang') ? strtolower((string) $this->option('jenjang')) : null;
        if ($jenjang !== null && !array_key_exists($jenjang, SchoolUnit::JENJANG)) {
            $this->error('Jenjang tidak dikenal. Pilih: ' . implode(', ', array_keys(SchoolUnit::JENJANG)));

            return self::FAILURE;
        }
        $daftar = Company::query()->where('type', 'school')
            ->when($this->option('company'), fn ($q) => $q->whereKey((int) $this->option('company')))
            ->orderBy('id')->get();
        if ($daftar->isEmpty()) {
            $this->line('Tidak ada lembaga bertipe sekolah' . ($this->option('company') ? ' dengan ID itu.' : '.'));

            return $this->option('company') ? self::FAILURE : self::SUCCESS;
        }

        $baris = [];
        foreach ($daftar as $c) {
            $unit = $layanan->siapkan($c, $jenjang);
            $baris[] = [$c->id, $c->name, $unit ? "dibuat: {$unit->name} ({$unit->jenjang}, hari {$unit->school_days})" : 'sudah punya unit (dilewati)'];
        }
        $this->table(['ID', 'Lembaga', 'Hasil'], $baris);

        return self::SUCCESS;
    }
}
