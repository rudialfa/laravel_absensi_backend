<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Asrama / pondok. gender: L = putra, P = putri, null = campur.
 * curfew_time = jam malam; masuk sesudah jam ini tanpa izin ditandai terlambat.
 * Penghuni dikelola lewat App\Services\School\DormitoryService.
 */
class Dormitory extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_unit_id', 'name', 'gender', 'supervisor_user_id', 'curfew_time', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** Bawaan saat dibuat lewat create() (sama dengan default kolom di database). */
    protected $attributes = ['is_active' => true];

    protected static function booted(): void
    {
        static::saving(function (Dormitory $d) {
            $d->name = trim((string) $d->name);
            if ($d->name === '') {
                throw new \InvalidArgumentException('Nama asrama wajib diisi.');
            }
            if ($d->gender === '') {
                $d->gender = null;
            }
            if ($d->gender !== null && !in_array($d->gender, ['L', 'P'], true)) {
                throw new \InvalidArgumentException("Jenis asrama harus 'L' (putra), 'P' (putri), atau kosong (campur).");
            }
            if ($d->isDirty('curfew_time') && $d->curfew_time !== null && $d->curfew_time !== '') {
                $d->curfew_time = ActivitySchedule::rapikanJam((string) $d->curfew_time);
            }
            if ($d->curfew_time === '') {
                $d->curfew_time = null;
            }
        });

        $cek = fn (Dormitory $d) => $d->assertSameSchool([
            SchoolUnit::class => $d->school_unit_id,
            User::class       => $d->supervisor_user_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_user_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(DormRoom::class);
    }

    public function residents(): HasMany
    {
        return $this->hasMany(DormResident::class);
    }

    public function activeResidents(): HasMany
    {
        return $this->hasMany(DormResident::class)->whereNull('end_date');
    }

    public function genderLabel(): string
    {
        return match ($this->gender) {
            'L'     => 'putra',
            'P'     => 'putri',
            default => 'campur',
        };
    }
}
