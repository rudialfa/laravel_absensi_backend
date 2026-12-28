<?php

namespace App\Support;

/** C19: pilihan lampu flash alat scan QR. Dikirim ke alat lewat ping (device.lamp). */
class LampuAlat
{
    public const MODES = [
        'mati' => 'Mati',
        'redup' => 'Redup (ruangan agak gelap)',
        'terang' => 'Terang (ruangan gelap)',
    ];

    public static function rapikan($nilai, ?string $lama = null): string
    {
        $nilai = is_string($nilai) ? strtolower(trim($nilai)) : '';

        return array_key_exists($nilai, self::MODES) ? $nilai : (array_key_exists((string) $lama, self::MODES) ? (string) $lama : 'mati');
    }
}
