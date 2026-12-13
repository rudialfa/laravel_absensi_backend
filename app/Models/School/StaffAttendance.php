<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Absensi harian pegawai sekolah: satu baris per pegawai per tanggal (lokal unit). */
class StaffAttendance extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['hadir', 'terlambat', 'izin', 'sakit', 'dinas', 'alpa'];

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
        static::saving(function (StaffAttendance $absen) {
            if (!in_array($absen->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status absensi pegawai '{$absen->status}' tidak dikenal.");
            }
        });

        $cek = fn (StaffAttendance $absen) => $absen->assertSameSchool([
            User::class       => $absen->user_id,
            SchoolUnit::class => $absen->school_unit_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }
}
