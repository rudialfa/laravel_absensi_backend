<?php

namespace App\Services\School;

use App\Models\Company;
use App\Models\School\SchoolUnit;
use App\Support\SchoolContext;

/**
 * Penyiapan lembaga bertipe "school" supaya modul sekolah langsung bisa dipakai (tahap S8a).
 * Dipanggil otomatis saat lembaga sekolah dibuat (panel super admin / pendaftaran aplikasi),
 * atau manual lewat: php artisan school:setup-tenant
 *
 * Membuat unit pertama dari data lembaga: nama, zona waktu, hari kerja -> hari sekolah, berasrama.
 * Jenjang diisi "lainnya" (bisa diatur dengan --jenjang atau diubah admin sekolah).
 */
class SchoolTenantService
{
    public function siapkan(Company $lembaga, ?string $jenjang = null): ?SchoolUnit
    {
        if ($lembaga->type !== 'school') {
            return null;
        }
        if (SchoolUnit::forSchool((int) $lembaga->id)->exists()) {
            return null;
        }

        return SchoolContext::run((int) $lembaga->id, function () use ($lembaga, $jenjang) {
            $unit = new SchoolUnit();
            $unit->forceFill([
                'company_id'  => $lembaga->id,
                'name'        => mb_substr((string) $lembaga->name, 0, 150),
                'jenjang'     => $jenjang && array_key_exists($jenjang, SchoolUnit::JENJANG) ? $jenjang : 'lainnya',
                'is_boarding' => (bool) $lembaga->is_boarding,
                'timezone'    => $lembaga->timezone ?: 'Asia/Jakarta',
                'school_days' => $this->hariSekolah($lembaga->work_days),
            ])->save();

            return $unit;
        });
    }

    /** work_days lembaga ("[1,2,3,4,5]" / array) -> "1,2,3,4,5"; kosong / rusak = Senin-Jumat. */
    private function hariSekolah(mixed $hariKerja): string
    {
        $daftar = is_array($hariKerja) ? $hariKerja : json_decode((string) $hariKerja, true);
        $hari = is_array($daftar) ? array_values(array_unique(array_filter(array_map('intval', $daftar), fn ($d) => $d >= 1 && $d <= 7))) : [];
        sort($hari);

        return $hari ? implode(',', $hari) : '1,2,3,4,5';
    }
}
