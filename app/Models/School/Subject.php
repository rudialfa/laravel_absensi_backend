<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/** Mata pelajaran (tahap S7c). Nama & kode unik per unit. */
class Subject extends Model
{
    use Auditable, BelongsToSchool;

    protected $table = 'school_subjects';

    protected $fillable = ['school_unit_id', 'code', 'name', 'group', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (Subject $m) {
            $m->name = trim(preg_replace('/\s+/', ' ', (string) $m->name));
            if ($m->name === '') {
                throw new InvalidArgumentException('Nama mata pelajaran wajib diisi.');
            }
            $m->name = mb_substr($m->name, 0, 100);
            $kode = strtoupper(preg_replace('/\s+/', '', (string) $m->code));
            $m->code = $kode === '' ? null : mb_substr($kode, 0, 20);
            $grup = trim((string) $m->group);
            $m->group = $grup === '' ? null : mb_substr($grup, 0, 50);
        });

        $cek = function (Subject $m) {
            $m->assertSameSchool([SchoolUnit::class => $m->school_unit_id]);
            $sama = static::forSchool((int) $m->company_id)
                ->where('school_unit_id', $m->school_unit_id)
                ->where(fn ($q) => $q->where('name', $m->name)->when($m->code !== null, fn ($w) => $w->orWhere('code', $m->code)))
                ->when($m->exists, fn ($q) => $q->whereKeyNot($m->getKey()))
                ->first(['name', 'code']);
            if ($sama) {
                throw new InvalidArgumentException(strcasecmp($sama->name, $m->name) === 0
                    ? "Mata pelajaran \"{$m->name}\" sudah ada di unit ini."
                    : "Kode mapel {$m->code} sudah dipakai \"{$sama->name}\".");
            }
        };

        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    /** "Matematika (MTK)" */
    public function getLabelAttribute(): string
    {
        return $this->code ? "{$this->name} ({$this->code})" : $this->name;
    }
}
