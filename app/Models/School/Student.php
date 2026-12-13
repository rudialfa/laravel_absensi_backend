<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\School\Concerns\BiodataSiswa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Siswa / santri. Siswa TIDAK punya akun login; identitasnya di sistem absensi adalah kartu RFID.
 * current_class_id = kelas saat ini (salinan cepat dari riwayat yang masih terbuka).
 */
class Student extends Model
{
    use Auditable, BelongsToSchool, BiodataSiswa, SoftDeletes;

    public const STATUS = ['aktif', 'lulus', 'pindah', 'keluar', 'nonaktif'];

    protected $fillable = [
        'school_unit_id', 'nis', 'nisn', 'name', 'gender', 'birth_place', 'birth_date',
        'address', 'photo_path', 'is_boarding', 'status', 'entered_at', 'left_at', 'notes',
    ];

    protected $casts = [
        'birth_date'  => 'date',
        'entered_at'  => 'date',
        'left_at'     => 'date',
        'is_boarding' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Student $siswa) {
            $siswa->nis = trim((string) $siswa->nis);
            if ($siswa->nis === '') {
                throw new \InvalidArgumentException('NIS wajib diisi.');
            }
            if (!in_array($siswa->gender, ['L', 'P'], true)) {
                throw new \InvalidArgumentException("Jenis kelamin harus 'L' atau 'P'.");
            }
            $siswa->status = $siswa->status ?: 'aktif';
            if (!in_array($siswa->status, self::STATUS, true)) {
                throw new \InvalidArgumentException("Status siswa '{$siswa->status}' tidak dikenal.");
            }
        });

        $cek = function (Student $siswa) {
            $siswa->assertSameSchool([
                SchoolUnit::class  => $siswa->school_unit_id,
                SchoolClass::class => $siswa->current_class_id,
            ]);
        };

        static::creating($cek);
        static::updating($cek);
    }

    // -- Relasi -------------------------------------------------------

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SchoolUnit::class, 'school_unit_id');
    }

    public function currentClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'current_class_id');
    }

    public function classHistories(): HasMany
    {
        return $this->hasMany(StudentClassHistory::class)->orderByDesc('started_at');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'guardian_student')
            ->withPivot(['company_id', 'relationship', 'is_primary', 'receive_notifications'])
            ->withTimestamps();
    }

    public function rfidCards(): MorphMany
    {
        return $this->morphMany(RfidCard::class, 'cardable');
    }

    public function activeCard(): MorphOne
    {
        return $this->morphOne(RfidCard::class, 'cardable')->whereNotNull('active_uid');
    }

    // -- Query --------------------------------------------------------

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'aktif');
    }

    /**
     * Semua anak milik akun wali global, dari SEMUA sekolah tempat wali itu sudah aktivasi.
     * Sengaja tanpa filter lembaga, karena satu wali bisa punya anak di beberapa sekolah.
     */
    public static function forGuardianUser(int $userId): Builder
    {
        return static::query()
            ->withoutGlobalScope('school')
            ->whereHas('guardians', function (Builder $q) use ($userId) {
                $q->withoutGlobalScope('school')->where('guardians.user_id', $userId);
            });
    }

    // -- Aksi ---------------------------------------------------------

    /**
     * Masukkan siswa ke kelas. Riwayat kelas lain yang masih terbuka ditutup,
     * current_class_id dan unit siswa ikut diperbarui.
     */
    public function assignToClass(SchoolClass $kelas, string $alasan = 'masuk', ?CarbonInterface $tanggal = null): StudentClassHistory
    {
        if ((int) $kelas->company_id !== (int) $this->company_id) {
            throw new LogicException('Kelas bukan milik lembaga siswa ini.');
        }
        if (!in_array($alasan, StudentClassHistory::REASONS, true)) {
            throw new \InvalidArgumentException("Alasan '{$alasan}' tidak dikenal.");
        }

        $tgl = ($tanggal ?? now())->toDateString();

        return DB::transaction(function () use ($kelas, $alasan, $tgl) {
            StudentClassHistory::forSchool($this->company_id)
                ->where('student_id', $this->id)
                ->whereNull('ended_at')
                ->where('school_class_id', '!=', $kelas->id)
                ->update(['ended_at' => $tgl, 'updated_at' => now()]);

            $riwayat = StudentClassHistory::forSchool($this->company_id)
                ->where('student_id', $this->id)
                ->where('school_class_id', $kelas->id)
                ->first();

            if ($riwayat) {
                $riwayat->forceFill(['ended_at' => null])->save();
            } else {
                $riwayat = new StudentClassHistory();
                $riwayat->forceFill([
                    'company_id'       => $this->company_id,
                    'student_id'       => $this->id,
                    'school_class_id'  => $kelas->id,
                    'academic_year_id' => $kelas->academic_year_id,
                    'started_at'       => $tgl,
                    'reason'           => $alasan,
                ])->save();
            }

            $this->forceFill([
                'current_class_id' => $kelas->id,
                'school_unit_id'   => $kelas->school_unit_id,
            ])->save();

            return $riwayat;
        });
    }

    /**
     * Siswa lulus / pindah / keluar: tutup kelas, simpan tanggal keluar,
     * dan nonaktifkan kartu RFID-nya supaya tidak bisa dipakai tap lagi.
     */
    public function markLeft(string $status, ?CarbonInterface $tanggal = null): void
    {
        if (!in_array($status, ['lulus', 'pindah', 'keluar', 'nonaktif'], true)) {
            throw new \InvalidArgumentException("Status keluar '{$status}' tidak dikenal.");
        }

        $tgl = ($tanggal ?? now())->toDateString();

        DB::transaction(function () use ($status, $tgl) {
            StudentClassHistory::forSchool($this->company_id)
                ->where('student_id', $this->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => $tgl, 'updated_at' => now()]);

            RfidCard::forSchool($this->company_id)
                ->where('cardable_type', $this->getMorphClass())
                ->where('cardable_id', $this->id)
                ->whereNotNull('active_uid')
                ->get()
                ->each(fn (RfidCard $kartu) => $kartu->deactivate('nonaktif', "siswa {$status}"));

            $this->forceFill([
                'status'           => $status,
                'left_at'          => $tgl,
                'current_class_id' => null,
            ])->save();
        });
    }
}
