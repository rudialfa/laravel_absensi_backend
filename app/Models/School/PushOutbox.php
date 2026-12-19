<?php

namespace App\Models\School;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** S4c: satu notifikasi untuk satu akun wali. Diproses global oleh school:push, jadi tanpa filter sekolah. */
class PushOutbox extends Model
{
    protected $table = 'school_push_outbox';

    public const KINDS = ['absen_masuk', 'absen_pulang', 'terlambat', 'alpa', 'izin', 'izin_asrama', 'asrama_terlambat', 'pengumuman', 'poin_ambang'];

    public const MAKS_COBA = 5;

    protected $guarded = ['id'];

    protected $casts = [
        'data'         => 'array',
        'available_at' => 'datetime',
        'sent_at'      => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
