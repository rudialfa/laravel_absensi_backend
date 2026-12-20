<?php

namespace App\Models\CompanyScan;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** H3: riwayat setiap scan. */
class ScanLog extends Model
{
    protected $table = 'company_scan_logs';

    public const RESULT_LABEL = ['masuk' => 'Masuk', 'pulang' => 'Pulang', 'ulang' => 'Scan ulang', 'ditolak' => 'Ditolak'];

    protected $guarded = ['id'];

    protected $casts = ['scanned_at' => 'datetime', 'company_id' => 'integer', 'user_id' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(ScanStation::class, 'station_id');
    }
}
