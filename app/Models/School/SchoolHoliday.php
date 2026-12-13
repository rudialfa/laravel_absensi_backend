<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hari libur sekolah. school_unit_id kosong = berlaku untuk semua unit di lembaga itu. */
class SchoolHoliday extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_unit_id', 'name', 'start_date', 'end_date'];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolHoliday $libur) {
            $libur->end_date = $libur->end_date ?? $libur->start_date;
            if ($libur->end_date->lt($libur->start_date)) {
                throw new \InvalidArgumentException('Tanggal selesai libur harus sama atau sesudah tanggal mulai.');
            }
        });

        $cek = fn (SchoolHoliday $libur) => $libur->assertSameSchool([SchoolUnit::class => $libur->school_unit_id]);
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    /** Apakah tanggal (lokal) ini libur untuk unit tersebut? */
    public static function isHoliday(int $companyId, ?int $unitId, CarbonInterface|string $tanggal): bool
    {
        $tgl = $tanggal instanceof CarbonInterface ? $tanggal->toDateString() : $tanggal;

        return static::forSchool($companyId)
            ->where('start_date', '<=', $tgl)
            ->where('end_date', '>=', $tgl)
            ->where(fn ($q) => $q->whereNull('school_unit_id')->orWhere('school_unit_id', $unitId))
            ->exists();
    }
}
