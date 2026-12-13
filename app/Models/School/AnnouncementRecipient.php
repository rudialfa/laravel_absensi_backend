<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Penerima pengumuman per wali (tahap S7d): status dibaca & antrean notifikasi. Tidak diaudit (volume besar). */
class AnnouncementRecipient extends Model
{
    use BelongsToSchool;

    protected $table = 'school_announcement_recipients';

    protected $guarded = ['id'];

    protected $casts = [
        'read_at'     => 'datetime',
        'notified_at' => 'datetime',
    ];

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
