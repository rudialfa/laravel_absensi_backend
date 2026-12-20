<?php

namespace App\Models\Hardware;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H1: satu periode alat dipegang satu pelanggan (penyerahan s/d pengembalian). */
class Assignment extends Model
{
    protected $table = 'hardware_assignments';

    public const OPEN = ['assigned', 'active', 'return_requested'];

    public const REASONS = [
        'langganan_berakhir'   => 'Langganan berakhir',
        'permintaan_pelanggan' => 'Permintaan pelanggan',
        'penggantian'          => 'Penggantian alat',
        'lainnya'              => 'Lainnya',
    ];

    protected $guarded = ['id'];

    protected $casts = [
        'assigned_at'         => 'datetime',
        'activated_at'        => 'datetime',
        'return_requested_at' => 'datetime',
        'returned_at'         => 'datetime',
        'setup_paid_at'       => 'datetime',
        'free_until'          => 'date',
        'billed_until'        => 'date',
        'setup_fee'           => 'decimal:2',
        'monthly_fee'         => 'decimal:2',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'hardware_device_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
