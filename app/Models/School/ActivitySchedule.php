<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jadwal berulang kegiatan. day_of_week kosong = setiap hari. */
class ActivitySchedule extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_activity_id', 'day_of_week', 'start_time', 'end_time'];

    protected $casts = ['day_of_week' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (ActivitySchedule $j) {
            if ($j->day_of_week !== null && ((int) $j->day_of_week < 1 || (int) $j->day_of_week > 7)) {
                throw new \InvalidArgumentException('Hari harus 1 (Senin) sampai 7 (Minggu), atau kosong untuk setiap hari.');
            }
            $j->start_time = self::rapikanJam((string) $j->start_time);
            $j->end_time   = self::rapikanJam((string) $j->end_time);
            if ($j->end_time <= $j->start_time) {
                throw new \InvalidArgumentException('Jam selesai harus sesudah jam mulai.');
            }
        });

        $cek = fn (ActivitySchedule $j) => $j->assertSameSchool([SchoolActivity::class => $j->school_activity_id]);
        static::creating($cek);
        static::updating($cek);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(SchoolActivity::class, 'school_activity_id');
    }

    /** "7:5" / "07:05" / "07:05:00" -> "07:05:00" */
    public static function rapikanJam(string $jam): string
    {
        if (!preg_match('/^(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?$/', trim($jam), $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            throw new \InvalidArgumentException("Jam '{$jam}' tidak valid.");
        }

        return sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0);
    }
}
