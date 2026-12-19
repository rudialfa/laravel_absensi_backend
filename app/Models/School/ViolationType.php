<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Jenis pelanggaran / prestasi (tahap S7d).
 * auto_source: terlambat (absensi harian), alpa (absensi harian), alpa_pelajaran (alpa di jam pelajaran padahal hadir di sekolah).
 * Satu sumber otomatis hanya boleh dipakai satu jenis per sekolah.
 */
class ViolationType extends Model
{
    use Auditable, BelongsToSchool;

    public const KATEGORI = ['pelanggaran', 'prestasi'];

    public const SUMBER_OTOMATIS = ['terlambat', 'alpa', 'alpa_pelajaran'];

    protected $table = 'school_violation_types';

    protected $fillable = ['school_unit_id', 'code', 'name', 'category', 'points', 'auto_source', 'effective_from', 'description', 'is_active'];

    protected $attributes = ['is_active' => true, 'category' => 'pelanggaran'];

    protected $casts = ['points' => 'integer', 'is_active' => 'boolean', 'effective_from' => 'date'];

    protected static function booted(): void
    {
        static::saving(function (ViolationType $t) {
            $t->name = trim(preg_replace('/\s+/', ' ', (string) $t->name));
            if ($t->name === '') {
                throw new InvalidArgumentException('Nama jenis pelanggaran wajib diisi.');
            }
            $t->name = mb_substr($t->name, 0, 150);
            $kode = strtoupper(trim((string) $t->code));
            $t->code = $kode === '' ? null : mb_substr($kode, 0, 30);
            $t->category = strtolower(trim((string) $t->category));
            if (!in_array($t->category, self::KATEGORI, true)) {
                throw new InvalidArgumentException("Kategori '{$t->category}' tidak dikenal (pelanggaran / prestasi).");
            }
            $poin = $t->getAttributes()['points'] ?? null;
            if (!is_numeric($poin) || (int) $poin < 1 || (int) $poin > 1000 || (int) $poin != $poin) {
                throw new InvalidArgumentException('Poin harus angka bulat 1 - 1000.');
            }
            $sumber = trim((string) $t->auto_source);
            $t->auto_source = $sumber === '' ? null : $sumber;
            if ($t->auto_source !== null) {
                if (!in_array($t->auto_source, self::SUMBER_OTOMATIS, true)) {
                    throw new InvalidArgumentException("Sumber otomatis '{$t->auto_source}' tidak dikenal (" . implode(' / ', self::SUMBER_OTOMATIS) . ').');
                }
                if ($t->category !== 'pelanggaran') {
                    throw new InvalidArgumentException('Poin otomatis dari absensi hanya untuk kategori pelanggaran.');
                }
            }
        });

        $cek = function (ViolationType $t) {
            $t->assertSameSchool([SchoolUnit::class => $t->school_unit_id]);
            $sama = static::forSchool((int) $t->company_id)
                ->where(fn ($q) => $q->where('name', $t->name)->when($t->auto_source !== null, fn ($w) => $w->orWhere('auto_source', $t->auto_source)))
                ->when($t->exists, fn ($q) => $q->whereKeyNot($t->getKey()))
                ->first(['name', 'auto_source']);
            if ($sama) {
                throw new InvalidArgumentException(strcasecmp($sama->name, $t->name) === 0
                    ? "Jenis \"{$t->name}\" sudah ada."
                    : "Sumber otomatis '{$t->auto_source}' sudah dipakai jenis \"{$sama->name}\".");
            }
        };

        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function berlakuUntukUnit(?int $unitId): bool
    {
        return $this->school_unit_id === null || (int) $this->school_unit_id === (int) $unitId;
    }

    /** S4a-3: poin otomatis hanya untuk absensi mulai effective_from (kosong = semua tanggal). */
    public function berlakuPadaTanggal(string $tanggal): bool
    {
        return $this->effective_from === null || $tanggal >= $this->effective_from->toDateString();
    }
}
