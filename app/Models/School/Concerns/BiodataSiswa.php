<?php

namespace App\Models\School\Concerns;

use App\Support\School\Biodata;
use App\Support\SchoolContext;
use InvalidArgumentException;

/**
 * Biodata siswa standar Dapodik (tahap S7b). Dipakai model Student.
 * Semua isian opsional; dirapikan & diperiksa otomatis setiap kali disimpan.
 */
trait BiodataSiswa
{
    public static function bootBiodataSiswa(): void
    {
        static::saving(fn ($siswa) => $siswa->rapikanBiodataSiswa());
    }

    public function initializeBiodataSiswa(): void
    {
        $this->mergeFillable([
            'nik', 'kk_number', 'religion', 'citizenship', 'child_order', 'father_name', 'mother_name', 'living_with',
            'rt', 'rw', 'village', 'district', 'regency', 'province', 'postal_code',
        ]);
        $this->mergeCasts(['child_order' => 'integer']);
    }

    public function rapikanBiodataSiswa(): void
    {
        // Hanya kolom yang memang terisi di model ini yang dirapikan (model yang dimuat sebagian kolom tidak tersentuh).
        $this->rapikanKolomBiodata([
            'nik'         => fn ($v) => Biodata::nik($v),
            'kk_number'   => fn ($v) => Biodata::nomorKk($v),
            'religion'    => fn ($v) => Biodata::agama($v),
            'citizenship' => fn ($v) => Biodata::kewarganegaraan($v) ?? 'WNI',
            'child_order' => fn ($v) => Biodata::anakKe($v),
            'father_name' => fn ($v) => Biodata::teks($v, 150),
            'mother_name' => fn ($v) => Biodata::teks($v, 150),
            'living_with' => fn ($v) => Biodata::jenisTinggal($v),
            'rt'          => fn ($v) => Biodata::rtRw($v, 'RT'),
            'rw'          => fn ($v) => Biodata::rtRw($v, 'RW'),
            'village'     => fn ($v) => Biodata::teks($v, 100),
            'district'    => fn ($v) => Biodata::teks($v, 100),
            'regency'     => fn ($v) => Biodata::teks($v, 100),
            'province'    => fn ($v) => Biodata::teks($v, 100),
            'postal_code' => fn ($v) => Biodata::kodePos($v),
        ]);

        $lembaga = $this->company_id ?: (SchoolContext::has() ? SchoolContext::id() : null);
        if ($this->getAttributes()['nik'] ?? null) {
            if (!$lembaga || !$this->isDirty('nik')) {
                return;
            }
            $dipakai = static::withoutGlobalScope('school')->withTrashed()
                ->where('company_id', $lembaga)
                ->where('nik', $this->nik)
                ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
                ->value('name');
            if ($dipakai !== null) {
                throw new InvalidArgumentException("NIK {$this->nik} sudah dipakai siswa lain ({$dipakai}).");
            }
        }
    }

    /** @param array<string, callable> $aturan kolom => fungsi perapi */
    private function rapikanKolomBiodata(array $aturan): void
    {
        $isi = $this->getAttributes();
        foreach ($aturan as $kolom => $fn) {
            if (!array_key_exists($kolom, $isi)) {
                continue;
            }
            $baru = $fn($isi[$kolom]);
            if ($baru !== $isi[$kolom]) {
                $this->setAttribute($kolom, $baru);
            }
        }
    }
}
