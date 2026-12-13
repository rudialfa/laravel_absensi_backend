<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu catatan keluar / masuk asrama. flag: tanpa_izin, terlambat, atau kosong. */
class DormMovement extends Model
{
    use BelongsToSchool;

    public const DIRECTIONS = ['keluar', 'masuk'];

    public const FLAGS = ['tanpa_izin', 'terlambat'];

    protected $guarded = ['id'];

    protected $casts = [
        'moved_at'     => 'datetime',
        'is_offline'   => 'boolean',
        'late_minutes' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (DormMovement $m) {
            if (!in_array($m->direction, self::DIRECTIONS, true)) {
                throw new \InvalidArgumentException("Arah '{$m->direction}' tidak dikenal (keluar / masuk).");
            }
            if ($m->flag !== null && !in_array($m->flag, self::FLAGS, true)) {
                throw new \InvalidArgumentException("Tanda '{$m->flag}' tidak dikenal.");
            }
        });

        $cek = fn (DormMovement $m) => $m->assertSameSchool([
            Student::class       => $m->student_id,
            Dormitory::class     => $m->dormitory_id,
            SchoolDevice::class  => $m->device_id,
            BoardingLeave::class => $m->boarding_leave_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(SchoolDevice::class, 'device_id');
    }

    public function leave(): BelongsTo
    {
        return $this->belongsTo(BoardingLeave::class, 'boarding_leave_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
