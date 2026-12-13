<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Jadwal pelajaran mingguan (tahap S7c): kelas + mapel + guru + hari + jam, berlaku untuk satu semester.
 *
 * Pemeriksaan otomatis setiap disimpan:
 * - kelas, mapel, guru, semester milik sekolah yang sama; mapel dari unit yang sama dengan kelas;
 *   semester dari tahun ajaran yang sama dengan kelas; guru ber-role pegawai sekolah;
 * - BENTROK: kelas yang sama atau guru yang sama tidak boleh punya dua jadwal aktif yang jamnya bertumpuk
 *   pada hari yang sama di semester yang sama.
 */
class ClassSchedule extends Model
{
    use Auditable, BelongsToSchool;

    public const HARI = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $table = 'school_class_schedules';

    protected $fillable = [
        'semester_id', 'school_class_id', 'subject_id', 'teacher_user_id', 'day_of_week',
        'period_start', 'period_end', 'start_time', 'end_time', 'room', 'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected $casts = [
        'day_of_week'  => 'integer',
        'period_start' => 'integer',
        'period_end'   => 'integer',
        'is_active'    => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (ClassSchedule $j) {
            $j->day_of_week = self::hari($j->getAttributes()['day_of_week'] ?? null); // nilai mentah: "Senin" tidak boleh lewat cast integer dulu
            $j->start_time = self::jam($j->start_time, 'Jam mulai');
            $j->end_time = self::jam($j->end_time, 'Jam selesai');
            if ($j->start_time >= $j->end_time) {
                throw new InvalidArgumentException("Jam selesai ({$j->end_time}) harus sesudah jam mulai ({$j->start_time}).");
            }
            if ($j->period_start !== null && $j->period_end === null) {
                $j->period_end = $j->period_start;
            }
            if ($j->period_start !== null && ((int) $j->period_start < 1 || (int) $j->period_end < (int) $j->period_start || (int) $j->period_end > 20)) {
                throw new InvalidArgumentException('Jam pelajaran ke- harus 1-20 dan "sampai" tidak boleh lebih kecil dari "mulai".');
            }
            $ruang = trim((string) $j->room);
            $j->room = $ruang === '' ? null : mb_substr($ruang, 0, 50);
            $kelas = SchoolClass::withoutGlobalScope('school')->find($j->school_class_id);
            if (!$kelas) {
                throw new InvalidArgumentException('Kelas jadwal tidak ditemukan.');
            }
            $j->school_unit_id = $kelas->school_unit_id;
        });

        $cek = function (ClassSchedule $j) {
            $j->assertSameSchool([
                Semester::class    => $j->semester_id,
                SchoolClass::class => $j->school_class_id,
                Subject::class     => $j->subject_id,
                User::class        => $j->teacher_user_id,
            ]);
            $kelas = SchoolClass::withoutGlobalScope('school')->find($j->school_class_id);
            $semester = Semester::withoutGlobalScope('school')->find($j->semester_id);
            $mapel = Subject::withoutGlobalScope('school')->find($j->subject_id);
            $guru = User::query()->find($j->teacher_user_id);

            if ((int) $semester->academic_year_id !== (int) $kelas->academic_year_id) {
                throw new InvalidArgumentException("Semester {$semester->name} bukan bagian dari tahun ajaran kelas {$kelas->name}.");
            }
            if ((int) $mapel->school_unit_id !== (int) $kelas->school_unit_id) {
                throw new InvalidArgumentException("Mapel {$mapel->name} bukan milik unit kelas {$kelas->name}.");
            }
            if (!in_array($guru->role, SchoolStaff::ROLES, true)) {
                throw new InvalidArgumentException("{$guru->name} bukan guru/pegawai sekolah (role '{$guru->role}').");
            }
            if ($j->is_active) {
                $j->cekBentrok($kelas, $guru);
            }
        };

        static::creating($cek);
        static::updating($cek);
    }

    private function cekBentrok(SchoolClass $kelas, User $guru): void
    {
        $lain = static::forSchool((int) $this->company_id)
            ->with(['subject:id,name', 'teacher:id,name', 'schoolClass:id,name'])
            ->where('semester_id', $this->semester_id)
            ->where('day_of_week', $this->day_of_week)
            ->where('is_active', true)
            ->where('start_time', '<', $this->end_time)
            ->where('end_time', '>', $this->start_time)
            ->where(fn ($q) => $q->where('school_class_id', $this->school_class_id)->orWhere('teacher_user_id', $this->teacher_user_id))
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->orderBy('start_time')
            ->first();
        if (!$lain) {
            return;
        }
        $hari = self::HARI[$this->day_of_week];
        $jamLain = substr($lain->start_time, 0, 5) . '-' . substr($lain->end_time, 0, 5);
        if ((int) $lain->school_class_id === (int) $this->school_class_id) {
            throw new InvalidArgumentException("Bentrok: kelas {$kelas->name} hari {$hari} jam {$jamLain} sudah ada {$lain->subject?->name} ({$lain->teacher?->name}).");
        }
        throw new InvalidArgumentException("Bentrok: {$guru->name} hari {$hari} jam {$jamLain} sudah mengajar {$lain->subject?->name} di kelas {$lain->schoolClass?->name}.");
    }

    /** "Senin" / "sen" / "1" / 1 -> 1 */
    public static function hari(mixed $v): int
    {
        $a = strtolower(trim((string) $v));
        if (ctype_digit($a) && (int) $a >= 1 && (int) $a <= 7) {
            return (int) $a;
        }
        $alias = ['ahad' => 7, 'jum\'at' => 5, 'jumat' => 5];
        if (isset($alias[$a])) {
            return $alias[$a];
        }
        foreach (self::HARI as $n => $nama) {
            if ($a !== '' && (strtolower($nama) === $a || (strlen($a) >= 3 && str_starts_with(strtolower($nama), $a)))) {
                return $n;
            }
        }
        throw new InvalidArgumentException("Hari \"{$v}\" tidak dikenal (Senin ... Minggu).");
    }

    /** "7:00" / "07.00" / "07:00:00" -> "07:00:00" */
    public static function jam(mixed $v, string $label = 'Jam'): string
    {
        $a = str_replace('.', ':', trim((string) $v));
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $a, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            throw new InvalidArgumentException("{$label} \"{$v}\" tidak valid (contoh 07:00).");
        }

        return sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_user_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(LessonSession::class);
    }

    /** "Senin 07:00-08:20 (jam 1-2)" */
    public function getWaktuAttribute(): string
    {
        $jamKe = $this->period_start ? ' (jam ' . $this->period_start . ($this->period_end && $this->period_end !== $this->period_start ? '-' . $this->period_end : '') . ')' : '';

        return self::HARI[$this->day_of_week] . ' ' . substr((string) $this->start_time, 0, 5) . '-' . substr((string) $this->end_time, 0, 5) . $jamKe;
    }
}
