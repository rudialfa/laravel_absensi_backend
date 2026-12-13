<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kehadiran satu siswa di satu sesi kegiatan (jadwal + tanggal). */
class ActivityAttendance extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];

    protected $guarded = ['id'];

    protected $casts = [
        'date'         => 'date',
        'late_minutes' => 'integer',
        'tapped_at'    => 'datetime',
        'is_offline'   => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (ActivityAttendance $a) {
            if (!in_array($a->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status kehadiran kegiatan '{$a->status}' tidak dikenal.");
            }
        });

        $cek = fn (ActivityAttendance $a) => $a->assertSameSchool([
            SchoolActivity::class   => $a->school_activity_id,
            ActivitySchedule::class => $a->activity_schedule_id,
            Student::class          => $a->student_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(SchoolActivity::class, 'school_activity_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
