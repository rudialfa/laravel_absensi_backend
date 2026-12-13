<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu catatan perubahan data (ditulis oleh App\Services\School\AuditService; hanya dibaca lewat model ini). */
class AuditLog extends Model
{
    use BelongsToSchool;

    protected $table = 'school_audit_logs';

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Nama pendek jenis data, misalnya "StudentAttendance". */
    public function getJenisAttribute(): string
    {
        return class_basename($this->auditable_type);
    }
}
