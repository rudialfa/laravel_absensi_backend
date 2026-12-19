<?php

namespace App\Models\School;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** S4c/S4d: satu notifikasi untuk satu akun (wali murid atau pegawai sekolah). Diproses global oleh school:push, jadi tanpa filter sekolah. */
class PushOutbox extends Model
{
    protected $table = 'school_push_outbox';

    /** Untuk wali murid (S4c). */
    public const KINDS = ['absen_masuk', 'absen_pulang', 'terlambat', 'alpa', 'izin', 'izin_asrama', 'asrama_terlambat', 'pengumuman', 'poin_ambang'];

    /** Untuk guru / pegawai sekolah (S4d). */
    public const KINDS_PEGAWAI = ['izin_siswa_baru', 'izin_asrama_baru', 'izin_pegawai_baru', 'izin_pegawai', 'asrama_terlambat_pegawai'];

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
