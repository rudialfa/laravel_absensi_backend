<?php

namespace App\Support\School;

/**
 * Keterangan tambahan untuk audit log yang sedang berjalan:
 * - sumber perubahan (web / api / artisan / perangkat / sistem)
 * - akun yang dianggap pelaku (misalnya admin yang memicu impor dari antrean)
 * - mematikan audit sementara (hanya untuk proses yang memang tidak perlu dicatat)
 */
final class AuditContext
{
    private static ?string $sumber = null;

    private static ?int $userId = null;

    private static bool $mati = false;

    /** Jalankan $fn dengan sumber / pelaku tertentu, lalu kembalikan keadaan sebelumnya. */
    public static function run(string $sumber, ?int $userId, callable $fn): mixed
    {
        [$s, $u] = [self::$sumber, self::$userId];
        self::$sumber = $sumber;
        self::$userId = $userId;
        try {
            return $fn();
        } finally {
            [self::$sumber, self::$userId] = [$s, $u];
        }
    }

    public static function tanpaAudit(callable $fn): mixed
    {
        $lama = self::$mati;
        self::$mati = true;
        try {
            return $fn();
        } finally {
            self::$mati = $lama;
        }
    }

    public static function sumber(): ?string
    {
        return self::$sumber;
    }

    public static function userId(): ?int
    {
        return self::$userId;
    }

    public static function mati(): bool
    {
        return self::$mati;
    }
}
