<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Siswa mencapai ambang poin pada satu periode (tahap S7d). */
class PointThresholdHit extends Model
{
    use Auditable, BelongsToSchool;

    protected $table = 'school_point_threshold_hits';

    protected $guarded = ['id'];

    protected $casts = [
        'total_points' => 'integer',
        'reached_at'   => 'datetime',
        'handled_at'   => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function threshold(): BelongsTo
    {
        return $this->belongsTo(PointThreshold::class, 'threshold_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
