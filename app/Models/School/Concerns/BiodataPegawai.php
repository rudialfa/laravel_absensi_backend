<?php

namespace App\Models\School\Concerns;

use App\Support\School\Biodata;
use App\Support\SchoolContext;
use InvalidArgumentException;

/** Biodata pegawai standar Dapodik (tahap S7b). Dipakai model SchoolStaff. */
trait BiodataPegawai
{
    public static function bootBiodataPegawai(): void
    {
        static::saving(fn ($staf) => $staf->rapikanBiodataPegawai());
    }

    public function initializeBiodataPegawai(): void
    {
        $this->mergeFillable(['nik', 'nuptk', 'gender', 'birth_place', 'birth_date', 'religion', 'education_level']);
        $this->mergeCasts(['birth_date' => 'date']);
    }

    public function rapikanBiodataPegawai(): void
    {
        $isi = $this->getAttributes();
        $aturan = [
            'nik'             => fn ($v) => Biodata::nik($v),
            'nuptk'           => fn ($v) => Biodata::nuptk($v),
            'gender'          => fn ($v) => Biodata::jenisKelamin($v),
            'birth_place'     => fn ($v) => Biodata::teks($v, 100),
            'religion'        => fn ($v) => Biodata::agama($v),
            'education_level' => fn ($v) => Biodata::pendidikan($v),
        ];
        foreach ($aturan as $kolom => $fn) {
            if (array_key_exists($kolom, $isi)) {
                $baru = $fn($isi[$kolom]);
                if ($baru !== $isi[$kolom]) {
                    $this->setAttribute($kolom, $baru);
                }
            }
        }

        $lembaga = $this->company_id ?: (SchoolContext::has() ? SchoolContext::id() : null);
        if (!$lembaga) {
            return;
        }
        foreach (['nik' => 'NIK', 'nuptk' => 'NUPTK'] as $kolom => $label) {
            if (($this->getAttributes()[$kolom] ?? null) === null || !$this->isDirty($kolom)) {
                continue;
            }
            $dipakai = static::withoutGlobalScope('school')
                ->where('company_id', $lembaga)
                ->where($kolom, $this->{$kolom})
                ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
                ->exists();
            if ($dipakai) {
                throw new InvalidArgumentException("{$label} {$this->{$kolom}} sudah dipakai pegawai lain di sekolah ini.");
            }
        }
    }
}
