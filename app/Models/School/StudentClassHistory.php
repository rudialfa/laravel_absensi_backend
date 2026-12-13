<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat kelas siswa: kapan masuk dan keluar dari setiap kelas. ended_at kosong = masih di kelas itu. */
class StudentClassHistory extends Model
{
    use BelongsToSchool;

    public const REASONS = ['masuk', 'naik', 'tinggal', 'pindah_kelas', 'lulus', 'keluar'];

    protected $fillable = ['student_id', 'school_class_id', 'academic_year_id', 'started_at', 'ended_at', 'reason'];

    protected $casts = [
        'started_at' => 'date',
        'ended_at'   => 'date',
    ];

    protected static function booted(): void
    {
        $cek = function (StudentClassHistory $riwayat) {
            $riwayat->assertSameSchool([
                Student::class      => $riwayat->student_id,
                SchoolClass::class  => $riwayat->school_class_id,
                AcademicYear::class => $riwayat->academic_year_id,
            ]);
        };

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

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
