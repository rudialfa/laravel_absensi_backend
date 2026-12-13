<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pengumuman sekolah untuk wali (tahap S7d). Dibuat & diterbitkan lewat App\Services\School\AnnouncementService.
 * audience: semua, unit, tingkat, kelas, siswa. Waktu publish_at / expires_at disimpan dalam zona waktu aplikasi.
 */
class Announcement extends Model
{
    use Auditable, BelongsToSchool;

    public const AUDIENCE = ['semua', 'unit', 'tingkat', 'kelas', 'siswa'];

    public const STATUS = ['draf', 'terbit', 'dibatalkan'];

    protected $table = 'school_announcements';

    protected $guarded = ['id'];

    protected $casts = [
        'target_student_ids' => 'array',
        'grade_level'        => 'integer',
        'publish_at'         => 'datetime',
        'expires_at'         => 'datetime',
        'published_at'       => 'datetime',
        'cancelled_at'       => 'datetime',
    ];

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }
}
