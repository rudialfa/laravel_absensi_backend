<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peserta kegiatan berjenis "anggota". left_at kosong = masih aktif. */
class ActivityMember extends Model
{
    use BelongsToSchool;

    protected $fillable = ['school_activity_id', 'student_id', 'joined_at', 'left_at'];

    protected $casts = [
        'joined_at' => 'date',
        'left_at'   => 'date',
    ];

    protected static function booted(): void
    {
        $cek = fn (ActivityMember $m) => $m->assertSameSchool([
            SchoolActivity::class => $m->school_activity_id,
            Student::class        => $m->student_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(SchoolActivity::class, 'school_activity_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
