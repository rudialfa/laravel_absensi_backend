<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\School\Concerns\BiodataPegawai;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data kepegawaian sekolah untuk akun users (admin, kepsek, guru, staf, musyrif).
 * Role tetap disimpan di users.role. Tabel ini menyimpan unit tempat bertugas,
 * NIP, dan jabatan. school_unit_id kosong = bertugas di semua unit (misalnya admin yayasan).
 */
class SchoolStaff extends Model
{
    use Auditable, BelongsToSchool, BiodataPegawai;

    protected $table = 'school_staff';

    /** Role users yang termasuk pegawai sekolah. Murid tidak punya akun (cukup kartu RFID). */
    public const ROLES = ['admin', 'kepsek', 'guru', 'staf', 'musyrif'];

    protected $fillable = ['user_id', 'school_unit_id', 'nip', 'position', 'employment_status', 'joined_at', 'is_active'];

    protected $casts = [
        'joined_at' => 'date',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        $cek = function (SchoolStaff $staf) {
            $staf->assertSameSchool([
                User::class       => $staf->user_id,
                SchoolUnit::class => $staf->school_unit_id,
            ]);

            $role = User::whereKey($staf->user_id)->value('role');
            if (!in_array($role, self::ROLES, true)) {
                throw new \InvalidArgumentException("Role '{$role}' bukan role pegawai sekolah.");
            }
        };

        static::creating($cek);
        static::updating($cek);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }
}
