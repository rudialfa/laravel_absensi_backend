<?php

namespace App\Models\School;

use App\Models\School\Concerns\Auditable;
use App\Models\School\Concerns\BelongsToSchool;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Data wali murid MILIK SATU SEKOLAH (dicatat oleh admin sekolah itu).
 *
 * - Satu orang tua dengan anak di 2 sekolah = 2 baris guardians (satu per sekolah).
 * - Kedua baris itu menunjuk ke SATU akun wali global (users: role 'wali', company_id NULL),
 *   setelah orang tua memasukkan kode aktivasi dari masing-masing sekolah.
 * - Sekolah A tidak bisa melihat data guardians / anak milik sekolah B.
 */
class Guardian extends Model
{
    use Auditable, BelongsToSchool;

    public const RELATIONSHIPS = ['ayah', 'ibu', 'wali', 'kakek', 'nenek', 'saudara', 'lainnya'];

    protected $fillable = ['name', 'phone', 'email', 'occupation', 'address'];

    protected $hidden = ['activation_code_hash'];

    protected $casts = [
        'activation_code_expires_at' => 'datetime',
        'activated_at'               => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Guardian $wali) {
            if ($wali->isDirty('user_id') && $wali->user_id !== null) {
                $akun = User::whereKey($wali->user_id)->first(['role', 'company_id']);
                if (!$akun || $akun->role !== 'wali' || $akun->company_id !== null) {
                    throw new LogicException('Guardian hanya boleh terhubung ke akun wali global (role wali, tanpa lembaga).');
                }
            }
        });
    }

    public function setPhoneAttribute(?string $nilai): void
    {
        $this->attributes['phone'] = $nilai === null ? null : self::normalizePhone($nilai);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'guardian_student')
            ->withPivot(['company_id', 'relationship', 'is_primary', 'receive_notifications'])
            ->withTimestamps();
    }

    public function isActivated(): bool
    {
        return $this->user_id !== null;
    }

    /** Hubungkan wali ini dengan siswa (harus dari sekolah yang sama). */
    public function linkStudent(Student $siswa, string $hubungan = 'wali', bool $utama = false, bool $terimaNotifikasi = true): void
    {
        if ((int) $siswa->company_id !== (int) $this->company_id) {
            throw new LogicException('Siswa dan wali harus dari sekolah yang sama.');
        }
        if (!in_array($hubungan, self::RELATIONSHIPS, true)) {
            throw new \InvalidArgumentException("Hubungan '{$hubungan}' tidak dikenal.");
        }

        DB::transaction(function () use ($siswa, $hubungan, $utama, $terimaNotifikasi) {
            if ($utama) {
                DB::table('guardian_student')
                    ->where('student_id', $siswa->id)
                    ->where('guardian_id', '!=', $this->id)
                    ->update(['is_primary' => false, 'updated_at' => now()]);
            }

            $this->students()->syncWithoutDetaching([
                $siswa->id => [
                    'company_id'            => $this->company_id,
                    'relationship'          => $hubungan,
                    'is_primary'            => $utama,
                    'receive_notifications' => $terimaNotifikasi,
                ],
            ]);
        });
    }

    /** "0812-3456-7890" / "+62 812 3456 7890" / "812345678" -> "6281234567890" */
    public static function normalizePhone(string $nomor): string
    {
        $angka = preg_replace('/\D+/', '', $nomor);

        if (str_starts_with($angka, '0')) {
            $angka = '62' . substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62' . $angka;
        }

        if (!str_starts_with($angka, '62') || strlen($angka) < 10 || strlen($angka) > 15) {
            throw new \InvalidArgumentException("Nomor HP '{$nomor}' tidak valid.");
        }

        return $angka;
    }
}
