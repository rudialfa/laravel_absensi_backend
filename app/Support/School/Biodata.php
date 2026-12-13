<?php

namespace App\Support\School;

use InvalidArgumentException;

/**
 * Perapian & pemeriksaan isian biodata standar Dapodik. Semua method menerima teks bebas
 * (dari form atau Excel) dan mengembalikan nilai baku, null untuk isian kosong,
 * atau melempar InvalidArgumentException dengan pesan yang bisa ditampilkan ke pengguna.
 */
final class Biodata
{
    public const AGAMA = ['islam', 'kristen', 'katolik', 'hindu', 'buddha', 'konghucu', 'lainnya'];

    public const JENIS_TINGGAL = ['orang_tua', 'wali', 'asrama', 'kos', 'panti', 'lainnya'];

    public const PENDIDIKAN = ['sd', 'smp', 'sma', 'd1', 'd2', 'd3', 'd4', 's1', 's2', 's3', 'lainnya'];

    public static function kosong(mixed $v): bool
    {
        return $v === null || trim((string) $v) === '';
    }

    /** 16 digit angka (spasi, titik, tanda hubung diabaikan). */
    public static function enamBelasDigit(mixed $v, string $label): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $teks = trim((string) $v);
        if (preg_match('/^\d(\.\d+)?E\+?\d+$/i', str_replace(',', '.', $teks))) {
            throw new InvalidArgumentException("{$label} tersimpan sebagai angka di Excel ({$teks}). Ubah format kolom {$label} menjadi Teks lalu isi ulang.");
        }
        $angka = preg_replace('/[\s.\-]/', '', $teks);
        if (!preg_match('/^\d{16}$/', $angka)) {
            throw new InvalidArgumentException("{$label} harus 16 digit angka (\"{$teks}\").");
        }

        return $angka;
    }

    public static function nik(mixed $v): ?string
    {
        return self::enamBelasDigit($v, 'NIK');
    }

    public static function nomorKk(mixed $v): ?string
    {
        return self::enamBelasDigit($v, 'Nomor KK');
    }

    public static function nuptk(mixed $v): ?string
    {
        return self::enamBelasDigit($v, 'NUPTK');
    }

    public static function agama(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = strtolower(trim((string) $v));
        $a = match (true) {
            str_contains($a, 'protestan'), $a === 'kristen protestan' => 'kristen',
            str_contains($a, 'katholik'), str_contains($a, 'katolik') => 'katolik',
            str_contains($a, 'budha'), str_contains($a, 'buddha') => 'buddha',
            str_contains($a, 'khonghucu'), str_contains($a, 'konghucu') => 'konghucu',
            str_contains($a, 'kepercayaan') => 'lainnya',
            default => $a,
        };
        if (!in_array($a, self::AGAMA, true)) {
            throw new InvalidArgumentException("Agama \"{$v}\" tidak dikenal (" . implode(' / ', self::AGAMA) . ').');
        }

        return $a;
    }

    public static function jenisTinggal(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = strtolower(trim((string) $v));

        return match (true) {
            in_array($a, self::JENIS_TINGGAL, true) => $a,
            str_contains($a, 'orang tua'), str_contains($a, 'orangtua'), str_contains($a, 'ortu') => 'orang_tua',
            str_contains($a, 'asrama'), str_contains($a, 'pondok'), str_contains($a, 'pesantren') => 'asrama',
            str_contains($a, 'panti') => 'panti',
            str_contains($a, 'kos') => 'kos',
            str_contains($a, 'wali') => 'wali',
            default => 'lainnya',
        };
    }

    public static function pendidikan(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = strtolower(preg_replace('/[\s.\-\/]/', '', (string) $v));
        $a = match ($a) {
            'sltp', 'mts' => 'smp',
            'slta', 'smk', 'ma', 'smu' => 'sma',
            'di' => 'd1', 'dii' => 'd2', 'diii' => 'd3', 'div' => 'd4',
            'sarjana' => 's1', 'magister' => 's2', 'doktor' => 's3',
            default => $a,
        };
        if (!in_array($a, self::PENDIDIKAN, true)) {
            throw new InvalidArgumentException("Pendidikan terakhir \"{$v}\" tidak dikenal (" . implode(' / ', self::PENDIDIKAN) . ').');
        }

        return $a;
    }

    public static function kewarganegaraan(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = strtoupper(trim((string) $v));
        $a = match (true) {
            $a === 'WNI', str_contains($a, 'INDONESIA') => 'WNI',
            $a === 'WNA', str_contains($a, 'ASING') => 'WNA',
            default => $a,
        };
        if (!in_array($a, ['WNI', 'WNA'], true)) {
            throw new InvalidArgumentException("Kewarganegaraan \"{$v}\" tidak dikenal (WNI / WNA).");
        }

        return $a;
    }

    /** RT / RW: 1-3 digit, disimpan 3 digit ("5" -> "005"). */
    public static function rtRw(mixed $v, string $label): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = trim((string) $v);
        if (!preg_match('/^\d{1,3}$/', $a)) {
            throw new InvalidArgumentException("{$label} harus 1-3 digit angka (\"{$a}\").");
        }

        return str_pad($a, 3, '0', STR_PAD_LEFT);
    }

    public static function kodePos(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = trim((string) $v);
        if (!preg_match('/^\d{5}$/', $a)) {
            throw new InvalidArgumentException("Kode pos harus 5 digit angka (\"{$a}\").");
        }

        return $a;
    }

    public static function anakKe(mixed $v): ?int
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = trim((string) $v);
        if (!ctype_digit($a) || (int) $a < 1 || (int) $a > 30) {
            throw new InvalidArgumentException("Anak ke- harus angka 1-30 (\"{$a}\").");
        }

        return (int) $a;
    }

    public static function jenisKelamin(mixed $v): ?string
    {
        if (self::kosong($v)) {
            return null;
        }
        $a = strtolower(trim((string) $v));

        return match (true) {
            in_array($a, ['l', 'lk', 'laki', 'laki-laki', 'laki laki', 'pria', 'putra'], true) => 'L',
            in_array($a, ['p', 'pr', 'perempuan', 'wanita', 'putri'], true) => 'P',
            default => throw new InvalidArgumentException("Jenis kelamin \"{$v}\" tidak dikenal (L / P)."),
        };
    }

    /** Teks biasa: dirapikan spasinya, dipotong sesuai panjang kolom. */
    public static function teks(mixed $v, int $maks): ?string
    {
        if (self::kosong($v)) {
            return null;
        }

        return mb_substr(preg_replace('/\s+/', ' ', trim((string) $v)), 0, $maks);
    }

    /** "3374010101010001" -> "3374********0001" (untuk log & tampilan). */
    public static function samarkan(?string $v): ?string
    {
        if ($v === null || strlen($v) < 8) {
            return $v === null ? null : str_repeat('*', strlen($v));
        }

        return substr($v, 0, 4) . str_repeat('*', strlen($v) - 8) . substr($v, -4);
    }
}
