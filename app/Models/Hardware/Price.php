<?php

namespace App\Models\Hardware;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H1: harga hardware per jenis pelanggan (school / company) dan jenis alat. Diatur superadmin. */
class Price extends Model
{
    protected $table = 'hardware_prices';

    protected $fillable = ['customer_type', 'device_type_id', 'setup_fee', 'monthly_fee', 'free_months', 'updated_by'];

    protected $casts = ['setup_fee' => 'decimal:2', 'monthly_fee' => 'decimal:2'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }
}
