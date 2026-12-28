<?php

namespace App\Models\CompanyScan;

use App\Models\Company;
use App\Models\Hardware\Device;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H3: stasiun scan (kios web atau alat dari inventaris). */
class ScanStation extends Model
{
    protected $table = 'company_scan_stations';

    public const KINDS = ['kiosk' => 'Kios web (PC/tablet + scanner USB)', 'device' => 'Alat scanner (inventaris)'];

    protected $guarded = ['id'];

    protected $hidden = ['key_hash', 'claim_hash'];

    protected $casts = ['is_active' => 'boolean', 'last_seen_at' => 'datetime', 'company_id' => 'integer', 'hardware_device_id' => 'integer',
        'firmware_build' => 'integer', 'battery_pct' => 'integer', 'charging' => 'boolean', 'pending_scans' => 'integer', 'rssi' => 'integer', 'status_at' => 'datetime', 'ota_at' => 'datetime',
        'alert_offline_at' => 'datetime', 'alert_battery_at' => 'datetime', 'alert_queue_at' => 'datetime',
        'claim_expires_at' => 'datetime', 'claimed_at' => 'datetime']; // C17 + C18 + C20

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'hardware_device_id');
    }
}
