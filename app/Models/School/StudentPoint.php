<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu catatan poin siswa (tahap S7d). Dibuat lewat App\Services\School\PointService.
 * Tidak pernah dihapus: pembatalan memakai voided_at (supaya jejaknya tetap ada).
 */
class StudentPoint extends Model
{
    use Auditable, BelongsToSchool;

    protected $table = 'school_student_points';

    protected $guarded = ['id'];

    protected $casts = [
        'date'      => 'date',
        'points'    => 'integer',
        'voided_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ViolationType::class, 'violation_type_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeBerlaku(Builder $q): Builder
    {
        return $q->whereNull('voided_at');
    }

    /** Pelanggaran = positif, prestasi = negatif (mengurangi). */
    public function getNilaiAttribute(): int
    {
        return $this->category === 'prestasi' ? -$this->points : $this->points;
    }
}
