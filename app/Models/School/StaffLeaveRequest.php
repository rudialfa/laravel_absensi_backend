<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengajuan izin/sakit/dinas pegawai sekolah. Dibuat & diputuskan lewat LeaveRequestService. */
class StaffLeaveRequest extends Model
{
    use Auditable, BelongsToSchool;

    public const TYPES = ['izin', 'sakit', 'dinas'];

    public const STATUS = ['menunggu', 'disetujui', 'ditolak', 'dibatalkan'];

    protected $guarded = ['id'];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'decided_at'   => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        $cek = fn (StaffLeaveRequest $r) => $r->assertSameSchool([
            User::class       => $r->user_id,
            SchoolUnit::class => $r->school_unit_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class, 'leave_request_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'menunggu');
    }
}
