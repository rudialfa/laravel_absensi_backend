<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal kerja pribadi pegawai per hari. Pegawai yang punya jadwal hanya wajib masuk di hari-hari itu.
 * Kolom jam kosong = memakai jam pegawai bawaan unit.
 */
class StaffSchedule extends Model
{
    use Auditable, BelongsToSchool;

    public const JAM = ['check_in_time', 'late_after', 'check_out_earliest', 'check_out_time'];

    protected $fillable = ['user_id', 'day_of_week', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time'];

    protected $casts = ['day_of_week' => 'integer'];

    protected static function booted(): void
    {
        static::saving(function (StaffSchedule $j) {
            if ($j->day_of_week === null || $j->day_of_week < 1 || $j->day_of_week > 7) {
                throw new \InvalidArgumentException('Hari jadwal kerja harus 1 (Senin) sampai 7 (Minggu).');
            }
            foreach (self::JAM as $k) {
                if ($j->{$k} === '') {
                    $j->{$k} = null;
                }
                if ($j->{$k} !== null) {
                    $j->{$k} = ActivitySchedule::rapikanJam((string) $j->{$k});
                }
            }
            if ($j->check_in_time && $j->late_after && $j->late_after < $j->check_in_time) {
                throw new \InvalidArgumentException('Batas terlambat tidak boleh sebelum jam masuk.');
            }
        });

        $cek = function (StaffSchedule $j) {
            $j->assertSameSchool([User::class => $j->user_id]);
            $role = User::whereKey($j->user_id)->value('role');
            if (!in_array($role, SchoolStaff::ROLES, true)) {
                throw new \InvalidArgumentException('Jadwal kerja hanya untuk akun pegawai sekolah.');
            }
        };
        static::creating($cek);
        static::updating($cek);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
