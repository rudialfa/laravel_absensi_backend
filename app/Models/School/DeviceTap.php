<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Catatan satu tap kartu beserta hasilnya (result_code). Ditulis oleh TapProcessor. */
class DeviceTap extends Model
{
    use BelongsToSchool;

    protected $guarded = ['id'];

    protected $casts = [
        'tapped_at'  => 'datetime',
        'is_offline' => 'boolean',
        'queue_id'   => 'integer',
        'seq'        => 'integer',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(SchoolDevice::class, 'device_id');
    }

    public function cardable(): MorphTo
    {
        return $this->morphTo();
    }
}
