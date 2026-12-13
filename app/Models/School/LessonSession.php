<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu pertemuan pelajaran pada satu tanggal = jurnal mengajar (tahap S7c).
 * Dibuat lewat App\Services\School\LessonService (jangan langsung), supaya pemeriksaan hak & tanggal berjalan.
 *
 * status: terlaksana (diajar guru sesuai jadwal), diganti (diajar guru pengganti), kosong (tidak ada pelajaran).
 */
class LessonSession extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['terlaksana', 'diganti', 'kosong'];

    protected $table = 'school_lesson_sessions';

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ClassSchedule::class, 'class_schedule_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_user_id');
    }

    public function taughtBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taught_by_user_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(LessonAttendance::class);
    }
}
