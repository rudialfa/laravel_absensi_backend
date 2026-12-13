<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kehadiran satu siswa pada satu pertemuan pelajaran (tahap S7c).
 *
 * source: awal (isian bawaan saat sesi dibuka), otomatis (mengikuti absensi harian: izin/sakit/alpa),
 *         guru (sudah diisi/dikonfirmasi guru; tidak akan ditimpa otomatis).
 * no_gate_tap: siswa belum tap di gerbang hari itu, jadi guru perlu memastikan.
 */
class LessonAttendance extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['hadir', 'terlambat', 'izin', 'sakit', 'alpa'];

    protected $table = 'school_lesson_attendances';

    protected $guarded = ['id'];

    protected $casts = ['no_gate_tap' => 'boolean'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(LessonSession::class, 'lesson_session_id');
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
