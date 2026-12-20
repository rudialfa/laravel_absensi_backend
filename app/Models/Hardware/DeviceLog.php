<?php

namespace App\Models\Hardware;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H1: catatan setiap kejadian alat (dibuat, diserahkan, aktif, ditarik, kembali, rusak, hilang, ...). */
class DeviceLog extends Model
{
    protected $table = 'hardware_device_logs';

    public const UPDATED_AT = null;

    public const ACTION_LABEL = [
        'created'          => 'Dicatat di inventaris',
        'updated'          => 'Data alat diubah',
        'assigned'         => 'Diserahkan ke pelanggan',
        'activated'        => 'Terpasang & aktif',
        'return_requested' => 'Ditandai harus ditarik',
        'return_cancelled' => 'Penarikan dibatalkan',
        'returned'         => 'Diterima kembali',
        'status'           => 'Status diubah',
        'lost'             => 'Dilaporkan hilang',
        'damaged'          => 'Dilaporkan rusak',
    ];

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
