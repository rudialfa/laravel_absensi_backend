<?php

namespace App\Support;

/**
 * Lembaga sekolah (companies.id dengan type = school) yang sedang aktif.
 *
 * - Diisi oleh middleware API sekolah (tahap S4) dari akun yang login,
 *   atau manual dengan SchoolContext::run() di command / job / test.
 * - Selama terisi, semua model sekolah otomatis hanya membaca dan menulis
 *   data lembaga ini (lihat trait BelongsToSchool).
 * - Kalau kosong, model sekolah TIDAK difilter. Ini dipakai oleh akun wali
 *   global (anaknya bisa di beberapa sekolah) dan oleh perintah artisan.
 */
class SchoolContext
{
    private static ?int $companyId = null;

    public static function set(?int $companyId): void
    {
        self::$companyId = $companyId;
    }

    public static function id(): ?int
    {
        return self::$companyId;
    }

    public static function has(): bool
    {
        return self::$companyId !== null;
    }

    public static function clear(): void
    {
        self::$companyId = null;
    }

    /**
     * Jalankan $callback dengan lembaga tertentu, lalu kembalikan konteks sebelumnya.
     * Wajib dipakai di job antrean, karena worker berjalan lama dan tidak lewat middleware.
     */
    public static function run(?int $companyId, callable $callback): mixed
    {
        $sebelumnya = self::$companyId;
        self::$companyId = $companyId;

        try {
            return $callback();
        } finally {
            self::$companyId = $sebelumnya;
        }
    }
}
