<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * C12a: pencocokan wajah di server — rumus SAMA dengan aplikasi HP (lib/core/helper/hr_employee_matcher.dart):
 *   kedua vektor dinormalisasi L2, lalu jarak Euclid; ambil jarak terkecil; cocok bila jarak <= ambang (0,85).
 * Data wajah = teks angka dipisah koma ("0.123,-0.045,...", 192 angka dari MobileFaceNet).
 */
final class FaceMatch
{
    public const HEADER = 'X-Face-Match';

    /** Boleh mengirim data wajah mentah ke aplikasi? (hanya aplikasi lama, selama masa peralihan) */
    public static function kirimMentah(?Request $r = null): bool
    {
        $r ??= request();

        return (bool) config('face.legacy_embedding', true) && strtolower(trim((string) $r->header(self::HEADER))) !== 'server';
    }

    /** Tombol tandai lama (tanpa bukti wajah) masih boleh? Lewat /mark-face selalu boleh. */
    public static function bolehTandaiLama(?Request $r = null): bool
    {
        $r ??= request();

        return (bool) config('face.legacy_embedding', true) || $r->attributes->get('face_matched') === true;
    }

    public static function tolakLama()
    {
        return response()->json([
            'status'  => false,
            'success' => false,
            'code'    => 'PERBARUI_APLIKASI',
            'message' => 'Versi aplikasi ini sudah tidak bisa menandai absen dengan scan wajah. Perbarui aplikasi dari Play Store.',
        ], 422);
    }

    /** @return array<int, float> kosong bila tidak sah */
    public static function parse(mixed $nilai): array
    {
        if (is_array($nilai)) {
            $bagian = $nilai;
        } else {
            $teks = str_replace(['[', ']'], '', trim((string) $nilai));
            if ($teks === '') {
                return [];
            }
            $bagian = explode(',', $teks);
        }
        $hasil = [];
        foreach ($bagian as $b) {
            $b = is_string($b) ? trim($b) : $b;
            if (! is_numeric($b)) {
                return [];
            }
            $f = (float) $b;
            if (! is_finite($f)) {
                return [];
            }
            $hasil[] = $f;
        }

        return count($hasil) >= 64 && count($hasil) <= 1024 ? $hasil : [];
    }

    /** @param array<int, float> $v */
    public static function normalisasi(array $v): array
    {
        $n = sqrt(array_reduce($v, fn ($s, $x) => $s + $x * $x, 0.0));

        return $n == 0.0 ? $v : array_map(fn ($x) => $x / $n, $v);
    }

    public static function jarak(array $a, array $b): ?float
    {
        if (count($a) !== count($b) || ! $a) {
            return null;
        }
        $s = 0.0;
        foreach ($a as $i => $x) {
            $d = $x - $b[$i];
            $s += $d * $d;
        }

        return sqrt($s);
    }

    /**
     * Cari yang paling cocok.
     *
     * @param  array<int, float>  $probe   hasil kamera
     * @param  iterable<int, string>  $kandidat  id => data wajah tersimpan
     * @return array{id: ?int, distance: ?float, cocok: bool}
     */
    public static function cari(array $probe, iterable $kandidat): array
    {
        $p = self::normalisasi($probe);
        $terbaik = null;
        $jarakTerbaik = INF;
        foreach ($kandidat as $id => $simpan) {
            $v = self::parse($simpan);
            if (! $v) {
                continue;
            }
            $d = self::jarak(self::normalisasi($v), $p);
            if ($d !== null && $d < $jarakTerbaik) {
                $jarakTerbaik = $d;
                $terbaik = (int) $id;
            }
        }
        if ($terbaik === null) {
            return ['id' => null, 'distance' => null, 'cocok' => false];
        }

        return ['id' => $terbaik, 'distance' => round($jarakTerbaik, 4), 'cocok' => $jarakTerbaik <= (float) config('face.threshold', 0.85)];
    }
}
