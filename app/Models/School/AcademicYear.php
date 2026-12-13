<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Tahun ajaran, misalnya "2026/2027". Satu lembaga hanya punya SATU tahun ajaran aktif. */
class AcademicYear extends Model
{
    use BelongsToSchool;

    protected $fillable = ['name', 'start_date', 'end_date', 'is_active'];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
        'is_active'  => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (AcademicYear $tahun) {
            if ($tahun->start_date && $tahun->end_date && $tahun->end_date->lt($tahun->start_date)) {
                throw new \InvalidArgumentException('Tanggal selesai tahun ajaran harus sesudah tanggal mulai.');
            }
        });
    }

    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class)->orderBy('number');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Jadikan tahun ajaran ini satu-satunya yang aktif di lembaganya. */
    public function activate(): void
    {
        DB::transaction(function () {
            static::forSchool($this->company_id)
                ->whereKeyNot($this->getKey())
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $this->forceFill(['is_active' => true])->save();
        });
    }
}
