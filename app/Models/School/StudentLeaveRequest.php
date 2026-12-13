<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengajuan izin/sakit siswa. Dibuat & diputuskan lewat App\Services\School\LeaveRequestService. */
class StudentLeaveRequest extends Model
{
    use Auditable, BelongsToSchool;

    public const TYPES = ['izin', 'sakit'];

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
        $cek = fn (StudentLeaveRequest $r) => $r->assertSameSchool([
            Student::class    => $r->student_id,
            SchoolUnit::class => $r->school_unit_id,
            Guardian::class   => $r->guardian_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Baris absensi yang diisi oleh izin ini. */
    public function attendances(): HasMany
    {
        return $this->hasMany(StudentAttendance::class, 'leave_request_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'menunggu');
    }
}
