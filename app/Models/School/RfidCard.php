<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Satu tabel untuk SEMUA kartu RFID: kartu siswa (cardable = Student) dan
 * kartu pegawai (cardable = User role guru/staf/...).
 *
 * active_uid = uid selama kartu aktif, dan NULL kalau kartu dinonaktifkan.
 * Indeks unik (company_id, active_uid) menjamin satu UID hanya aktif untuk satu
 * orang di satu lembaga, sementara riwayat kartu lama tetap tersimpan.
 * Pakai App\Services\School\RfidCardService untuk memberi kartu.
 */
class RfidCard extends Model
{
    use Auditable, BelongsToSchool;

    public const STATUS = ['aktif', 'hilang', 'rusak', 'nonaktif'];

    protected $guarded = ['id'];

    protected $casts = [
        'issued_at'      => 'datetime',
        'deactivated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (RfidCard $kartu) {
            $kartu->uid = self::normalizeUid((string) $kartu->uid);
            $kartu->status = $kartu->status ?: 'aktif';

            if (!in_array($kartu->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status kartu '{$kartu->status}' tidak dikenal.");
            }

            $kartu->active_uid = $kartu->status === 'aktif' ? $kartu->uid : null;
        });

        static::creating(function (RfidCard $kartu) {
            if (!in_array($kartu->cardable_type, [Student::class, User::class], true)) {
                throw new \InvalidArgumentException('Pemegang kartu hanya siswa atau pegawai.');
            }
            $kartu->assertSameSchool([$kartu->cardable_type => $kartu->cardable_id]);
        });
    }

    public function cardable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('active_uid');
    }

    public function isActive(): bool
    {
        return $this->active_uid !== null;
    }

    /** Nonaktifkan kartu (hilang / rusak / nonaktif). Riwayatnya tetap disimpan. */
    public function deactivate(string $status = 'nonaktif', ?string $alasan = null): void
    {
        if ($status === 'aktif' || !in_array($status, self::STATUS, true)) {
            throw new \InvalidArgumentException("Status nonaktif '{$status}' tidak dikenal.");
        }

        $this->forceFill([
            'status'             => $status,
            'deactivated_at'     => now(),
            'deactivated_reason' => $alasan,
        ])->save();
    }

    /**
     * " 04:a1-b2 c3 " -> "04A1B2C3". Pemisah yang diterima: spasi, titik dua, tanda minus.
     * UID kartu Mifare 4-7 byte = 8-14 karakter hex.
     */
    public static function normalizeUid(string $uid): string
    {
        $hex = strtoupper(preg_replace('/[\s:\-]+/', '', $uid));

        if (!ctype_xdigit($hex) || strlen($hex) < 4 || strlen($hex) > 32) {
            throw new \InvalidArgumentException("UID kartu '{$uid}' tidak valid.");
        }

        return $hex;
    }
}
