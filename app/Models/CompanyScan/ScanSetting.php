<?php

namespace App\Models\CompanyScan;

use Illuminate\Database\Eloquent\Model;

/** H3: pengaturan absen scan per perusahaan. Tidak ada baris = mati. */
class ScanSetting extends Model
{
    protected $table = 'company_scan_settings';

    public const PHONE_MODES = ['dinas_luar' => 'HP hanya untuk dinas luar', 'bebas' => 'HP tetap boleh untuk semua'];

    public const QR_MODES = ['kartu_dan_aplikasi' => 'Kartu cetak & QR aplikasi', 'hanya_aplikasi' => 'Hanya QR aplikasi (anti titip absen)']; // C17

    public const DEFAULTS = ['enabled' => false, 'phone_mode' => 'dinas_luar', 'kiosk_photo' => true, 'min_out_minutes' => 60, 'qr_mode' => 'kartu_dan_aplikasi', 'alert_enabled' => true]; // C18: alert_enabled

    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean', 'kiosk_photo' => 'boolean', 'min_out_minutes' => 'integer', 'company_id' => 'integer', 'alert_enabled' => 'boolean']; // C18

    /** Pengaturan perusahaan, atau bawaan (tidak disimpan) bila belum pernah diatur. */
    public static function untuk(int $companyId): self
    {
        return static::where('company_id', $companyId)->first()
            ?? (new static())->forceFill(self::DEFAULTS + ['company_id' => $companyId]);
    }
}
