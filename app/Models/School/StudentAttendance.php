<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Absensi harian siswa: satu baris per siswa per tanggal (lokal unit). */
class StudentAttendance extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];

    protected $guarded = ['id'];

    protected $casts = [
        'date'              => 'date',
        'late_minutes'      => 'integer',
        'check_in_at'       => 'datetime',
        'check_out_at'      => 'datetime',
        'check_in_offline'  => 'boolean',
        'check_out_offline' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (StudentAttendance $absen) {
            if (!in_array($absen->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status absensi siswa '{$absen->status}' tidak dikenal.");
            }
        });

        $cek = fn (StudentAttendance $absen) => $absen->assertSameSchool([
            Student::class     => $absen->student_id,
            SchoolUnit::class  => $absen->school_unit_id,
            SchoolClass::class => $absen->school_class_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
