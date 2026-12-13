<?php

namespace App\Services\School;

use App\Models\School\Guardian;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Alur akun wali murid:
 *
 * 1. Admin sekolah mencatat wali (nama + nomor HP) lalu menekan "Buat kode aktivasi".
 *    issueCode() menghasilkan kode 8 karakter. Kode hanya ditampilkan SEKALI;
 *    yang disimpan di database hanya hash-nya. Berlaku 7 hari.
 * 2. Orang tua membuka aplikasi, memasukkan nomor HP + kode.
 *    activate() mencari data wali dengan nomor itu, mencocokkan kode, lalu
 *    menghubungkannya ke akun wali GLOBAL (dibuat otomatis kalau belum ada).
 * 3. Kalau anaknya juga sekolah di lembaga lain, orang tua cukup memasukkan
 *    kode dari sekolah kedua. Akunnya tetap satu.
 */
class GuardianActivationService
{
    public const CODE_LENGTH = 8;

    public const CODE_TTL_DAYS = 7;

    /** Tanpa huruf/angka yang mirip (0/O, 1/I/L) supaya mudah dibacakan lewat telepon. */
    private const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Buat kode aktivasi baru. Kode lama otomatis tidak berlaku. Kembalikan kode asli (tampilkan sekali). */
    public function issueCode(Guardian $wali): string
    {
        $kode = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $kode .= self::ALFABET[random_int(0, strlen(self::ALFABET) - 1)];
        }

        $wali->forceFill([
            'activation_code_hash'       => Hash::make($kode),
            'activation_code_expires_at' => now()->addDays(self::CODE_TTL_DAYS),
        ])->save();

        return $kode;
    }

    /**
     * Aktivasi dari aplikasi wali. Mengembalikan akun wali global.
     *
     * @throws DomainException kalau nomor/kode salah atau kode kedaluwarsa
     */
    public function activate(string $nomorHp, string $kode, ?string $password = null): User
    {
        $nomorHp = Guardian::normalizePhone($nomorHp);
        $kode    = strtoupper(preg_replace('/[\s\-]+/', '', $kode));

        $calon = Guardian::query()
            ->withoutGlobalScope('school')
            ->where('phone', $nomorHp)
            ->whereNotNull('activation_code_hash')
            ->where('activation_code_expires_at', '>', now())
            ->get();

        $wali = $calon->first(fn (Guardian $g) => Hash::check($kode, $g->activation_code_hash));

        if (!$wali) {
            throw new DomainException('Nomor HP atau kode aktivasi salah, atau kode sudah kedaluwarsa.');
        }

        return DB::transaction(function () use ($wali, $nomorHp, $password) {
            $akun = $this->findOrCreateWaliUser($nomorHp, $wali->name, $password);

            $wali->forceFill([
                'user_id'                    => $akun->id,
                'activated_at'               => now(),
                'activation_code_hash'       => null,
                'activation_code_expires_at' => null,
            ])->save();

            return $akun;
        });
    }

    /** Cari akun wali global berdasarkan nomor HP; buat baru kalau belum ada. Password lama TIDAK ditimpa. */
    public function findOrCreateWaliUser(string $nomorHp, string $nama, ?string $password = null): User
    {
        $nomorHp = Guardian::normalizePhone($nomorHp);

        $akun = User::query()
            ->where('role', 'wali')
            ->whereNull('company_id')
            ->where('phone', $nomorHp)
            ->first();

        if ($akun) {
            return $akun;
        }

        $akun = new User();
        $akun->forceFill([
            'name'       => $nama,
            // users.email wajib & unik; wali login dengan nomor HP, jadi email dibuat otomatis.
            'email'      => "wali.{$nomorHp}@wali.local",
            'phone'      => $nomorHp,
            'role'       => 'wali',
            'company_id' => null,
            'is_active'  => true,
            // Kolom password memakai cast 'hashed', jadi teks asli otomatis di-hash.
            'password'   => $password ?? Str::random(40),
        ])->save();

        return $akun;
    }
}
