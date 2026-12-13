<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rombongan belajar per tahun ajaran, misalnya "7A" tahun 2026/2027.
 * Tahun ajaran berikutnya dibuat kelas baru; riwayat siswa ada di student_class_histories.
 */
class SchoolClass extends Model
{
    use Auditable, BelongsToSchool;

    protected $fillable = [
        'school_unit_id', 'academic_year_id', 'name', 'grade_level', 'major',
        'homeroom_user_id', 'capacity', 'is_active', 'school_shift_id',
    ];

    protected $casts = [
        'grade_level' => 'integer',
        'capacity'    => 'integer',
        'is_active'   => 'boolean',
    ];

    protected static function booted(): void
    {
        $cek = function (SchoolClass $kelas) {
            if ((int) $kelas->grade_level < 0 || (int) $kelas->grade_level > 12) {
                throw new \InvalidArgumentException('Tingkat kelas harus 0 (TK) sampai 12.');
            }
            $kelas->assertSameSchool([
                SchoolUnit::class   => $kelas->school_unit_id,
                AcademicYear::class => $kelas->academic_year_id,
                User::class         => $kelas->homeroom_user_id,
                SchoolShift::class  => $kelas->school_shift_id,
            ]);
        };

        static::creating($cek);
        static::updating($cek);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(SchoolShift::class, 'school_shift_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'homeroom_user_id');
    }

    /** Siswa yang SAAT INI berada di kelas ini. */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'current_class_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(StudentClassHistory::class);
    }
}
