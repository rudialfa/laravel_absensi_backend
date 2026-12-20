<?php

namespace App\Models\Hardware;

use App\Models\Company;
use App\Models\School\SchoolDevice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** H1: satu unit alat milik penyedia Absen Pintar. Tidak pernah dihapus. */
class Device extends Model
{
    protected $table = 'hardware_devices';

    public const STATUS = ['available', 'assigned', 'active', 'return_requested', 'returned', 'maintenance', 'damaged', 'lost'];

    public const STATUS_LABEL = [
        'available'        => 'Tersedia',
        'assigned'         => 'Diserahkan',
        'active'           => 'Aktif dipakai',
        'return_requested' => 'Harus ditarik',
        'returned'         => 'Sudah kembali',
        'maintenance'      => 'Perbaikan',
        'damaged'          => 'Rusak',
        'lost'             => 'Hilang',
    ];

    public const STATUS_BADGE = [
        'available' => 'success', 'assigned' => 'info', 'active' => 'primary', 'return_requested' => 'warning',
        'returned' => 'secondary', 'maintenance' => 'dark', 'damaged' => 'danger', 'lost' => 'danger',
    ];

    public const CONDITIONS = ['baru', 'baik', 'cukup', 'rusak'];

    /** Status saat alat sedang dipegang pelanggan. */
    public const DI_PELANGGAN = ['assigned', 'active', 'return_requested'];

    protected $fillable = ['code', 'serial_number', 'device_type_id', 'brand', 'model', 'purchase_cost', 'purchase_date', 'condition', 'notes'];

    protected $casts = [
        'purchase_cost' => 'decimal:2',
        'purchase_date' => 'date',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function currentAssignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'current_assignment_id');
    }

    public function schoolDevice(): BelongsTo
    {
        return $this->belongsTo(SchoolDevice::class, 'school_device_id')->withoutGlobalScope('school');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'hardware_device_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeviceLog::class, 'hardware_device_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABEL[$this->status] ?? $this->status;
    }
}
