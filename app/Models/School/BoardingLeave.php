<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Izin keluar / pulang santri. Dibuat & diputuskan lewat App\Services\School\BoardingService.
 *
 * Alur status: menunggu -> disetujui -> keluar (saat tap keluar) -> selesai (saat tap kembali)
 *              menunggu -> ditolak / dibatalkan;  disetujui -> dibatalkan (selama belum keluar)
 */
class BoardingLeave extends Model
{
    use Auditable, BelongsToSchool;

    public const TYPES = ['keluar', 'pulang'];

    public const STATUS = ['menunggu', 'disetujui', 'ditolak', 'dibatalkan', 'keluar', 'selesai'];

    /** Status yang masih "memakai" rentang waktunya (untuk cek bentrok). */
    public const STATUS_BERJALAN = ['menunggu', 'disetujui', 'keluar'];

    protected $guarded = ['id'];

    protected $casts = [
        'depart_at'           => 'datetime',
        'return_due_at'       => 'datetime',
        'decided_at'          => 'datetime',
        'cancelled_at'        => 'datetime',
        'out_at'              => 'datetime',
        'in_at'               => 'datetime',
        'late_minutes'        => 'integer',
        'overdue_notified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (BoardingLeave $l) {
            if (!in_array($l->type, self::TYPES, true)) {
                throw new \InvalidArgumentException("Jenis izin asrama '{$l->type}' tidak dikenal (keluar / pulang).");
            }
            if (!in_array($l->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status izin asrama '{$l->status}' tidak dikenal.");
            }
        });

        $cek = fn (BoardingLeave $l) => $l->assertSameSchool([
            Student::class   => $l->student_id,
            Dormitory::class => $l->dormitory_id,
            Guardian::class  => $l->guardian_id,
        ]);
        static::creating($cek);
        static::updating($cek);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(DormMovement::class);
    }
}
