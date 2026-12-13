<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perangkat ESP32 pembaca kartu. Dibuat lewat App\Services\School\DeviceService
 * (kunci rahasia dibuat di sana dan hanya ditampilkan sekali).
 *
 * Mode:
 * - gerbang  : absensi harian masuk/pulang (tahap S2)
 * - kegiatan : absensi kegiatan/ekskul (tahap S5)
 * - asrama   : absensi asrama/pondok (tahap S5)
 */
class SchoolDevice extends Model
{
    use BelongsToSchool;

    public const MODES = ['gerbang', 'kegiatan', 'asrama'];

    /** Dianggap online kalau menghubungi server dalam 7 menit terakhir (ESP32 mengambil config tiap 5 menit). */
    public const ONLINE_MINUTES = 7;

    protected $fillable = ['school_unit_id', 'name', 'mode', 'location', 'is_active', 'ota_channel'];

    protected $hidden = ['api_key_hash'];

    protected $casts = [
        'is_active'      => 'boolean',
        'last_seen_at'   => 'datetime',
        'pending_taps'   => 'integer',
        'firmware_build' => 'integer',
        'ota_at'         => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolDevice $alat) {
            $alat->mode = $alat->mode ?: 'gerbang';
            if (!in_array($alat->mode, self::MODES, true)) {
                throw new \InvalidArgumentException("Mode perangkat '{$alat->mode}' tidak dikenal.");
            }
        });

        $cek = fn (SchoolDevice $alat) => $alat->assertSameSchool([SchoolUnit::class => $alat->school_unit_id]);
        static::creating($cek);
        static::updating($cek);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function taps(): HasMany
    {
        return $this->hasMany(DeviceTap::class, 'device_id');
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }
}
