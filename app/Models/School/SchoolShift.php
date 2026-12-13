<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shift sekolah (misalnya Pagi / Siang). Jamnya diatur lewat SchoolHourRule dengan target "shift". */
class SchoolShift extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_unit_id', 'name'];

    protected static function booted(): void
    {
        static::saving(function (SchoolShift $s) {
            $s->name = trim((string) $s->name);
            if ($s->name === '') {
                throw new \InvalidArgumentException('Nama shift wajib diisi.');
            }
        });

        $cek = fn (SchoolShift $s) => $s->assertSameSchool([SchoolUnit::class => $s->school_unit_id]);
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }
}
