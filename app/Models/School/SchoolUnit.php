<?php

namespace App\Models\School;

use App\Models\School\Concerns\BelongsToSchool;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Unit/jenjang di dalam satu lembaga. Contoh: yayasan "Al Hikmah" punya unit
 * "SD Al Hikmah", "SMP Al Hikmah", dan "MA Al Hikmah (Pondok)".
 * Sekolah biasa cukup punya satu unit.
 *
 * Pengaturan absensi disimpan per unit dalam kolom bertipe (bukan JSON),
 * karena jam masuk SD dan SMA biasanya berbeda.
 */
class SchoolUnit extends Model
{
    use BelongsToSchool;

    public const JENJANG = [
        'tk'      => 'TK/RA',
        'sd'      => 'SD',
        'mi'      => 'MI',
        'smp'     => 'SMP',
        'mts'     => 'MTs',
        'sma'     => 'SMA',
        'ma'      => 'MA',
        'smk'     => 'SMK',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'name', 'jenjang', 'is_boarding', 'npsn', 'address', 'phone', 'timezone',
        'school_days', 'gate_open_at', 'check_in_time', 'late_after',
        'check_out_earliest', 'check_out_time', 'auto_absent_at', 'tap_cooldown_seconds',
        'staff_check_in_time', 'staff_late_after', 'staff_check_out_time',
        'staff_work_days', 'staff_check_out_earliest', 'staff_auto_absent_at',
        'notify_guardian_check_in', 'notify_guardian_check_out',
        'notify_guardian_late', 'notify_guardian_absent', 'is_active',
    ];

    protected $casts = [
        'is_boarding'               => 'boolean',
        'is_active'                 => 'boolean',
        'tap_cooldown_seconds'      => 'integer',
        'notify_guardian_check_in'  => 'boolean',
        'notify_guardian_check_out' => 'boolean',
        'notify_guardian_late'      => 'boolean',
        'notify_guardian_absent'    => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (SchoolUnit $unit) {
            if (!array_key_exists($unit->jenjang, self::JENJANG)) {
                throw new \InvalidArgumentException("Jenjang '{$unit->jenjang}' tidak dikenal.");
            }
            if ($unit->school_days !== null) {
                $hari = self::parseSchoolDays((string) $unit->school_days);
                if (!$hari) {
                    throw new \InvalidArgumentException('Hari sekolah minimal satu hari (1=Senin ... 7=Minggu).');
                }
                $unit->school_days = implode(',', $hari);
            }
            if ($unit->staff_work_days !== null && trim((string) $unit->staff_work_days) !== '') {
                $hariKerja = self::parseSchoolDays((string) $unit->staff_work_days);
                if (!$hariKerja) {
                    throw new \InvalidArgumentException('Hari kerja pegawai minimal satu hari (1=Senin ... 7=Minggu).');
                }
                $unit->staff_work_days = implode(',', $hariKerja);
            } elseif ($unit->staff_work_days !== null) {
                $unit->staff_work_days = null;
            }
        });

        static::creating(function (SchoolUnit $unit) {
            $jenis = DB::table('companies')->where('id', $unit->company_id)->value('type');
            if ($jenis !== 'school') {
                throw new \LogicException("Unit sekolah hanya boleh dibuat di lembaga bertipe school (lembaga #{$unit->company_id} bertipe '{$jenis}').");
            }
        });
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(SchoolStaff::class);
    }

    public function getJenjangLabelAttribute(): string
    {
        return self::JENJANG[$this->jenjang] ?? $this->jenjang;
    }

    /** Hari sekolah sebagai angka ISO: 1 = Senin ... 7 = Minggu. */
    public function getSchoolDaysArrayAttribute(): array
    {
        return self::parseSchoolDays((string) $this->school_days);
    }

    public function isSchoolDay(CarbonInterface $tanggal): bool
    {
        return in_array($tanggal->isoWeekday(), $this->school_days_array, true);
    }

    /** "1, 2,3,3,9" -> [1, 2, 3] */
    public static function parseSchoolDays(string $teks): array
    {
        $hari = array_map('intval', preg_split('/\D+/', $teks, -1, PREG_SPLIT_NO_EMPTY));
        $hari = array_values(array_unique(array_filter($hari, fn ($h) => $h >= 1 && $h <= 7)));
        sort($hari);

        return $hari;
    }
}
