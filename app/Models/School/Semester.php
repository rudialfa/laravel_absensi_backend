<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Semester 1 (Ganjil) dan 2 (Genap) di dalam satu tahun ajaran. */
class Semester extends Model
{
    use BelongsToSchool;

    protected $fillable = ['academic_year_id', 'number', 'name', 'start_date', 'end_date', 'is_active'];

    protected $casts = [
        'number'     => 'integer',
        'start_date' => 'date',
        'end_date'   => 'date',
        'is_active'  => 'boolean',
    ];

    protected static function booted(): void
    {
        $cek = function (Semester $semester) {
            if (!in_array((int) $semester->number, [1, 2], true)) {
                throw new \InvalidArgumentException('Nomor semester hanya 1 atau 2.');
            }
            $semester->assertSameSchool([AcademicYear::class => $semester->academic_year_id]);
        };

        static::creating($cek);
        static::updating($cek);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** Jadikan semester ini satu-satunya yang aktif di lembaganya. */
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
