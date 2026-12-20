<?php

namespace App\Models\Hardware;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** H1: jenis alat (RFID Reader, Barcode / QR Scanner, perangkat tambahan). */
class DeviceType extends Model
{
    protected $table = 'hardware_device_types';

    protected $fillable = ['code', 'name', 'customer_type', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'device_type_id');
    }
}
