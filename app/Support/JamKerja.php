<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Shift;
use Carbon\Carbon;

/**
 * C16: jam kerja per hari untuk perusahaan & pondok / TPQ.
 *
 * Disimpan di companies.work_hours (JSON), hanya hari yang berbeda dari jam bawaan:
 *   {"6": {"in": "08:00", "out": "12:00"}}     -> Sabtu 08:00-12:00, hari lain time_in / time_out.
 * Hari kerja tetap dari companies.work_days (CompanySettings).
 *
 * Shift: karyawan dengan shift khusus / grup shift (termasuk shift malam) tetap memakai jam shift-nya.
 * Shift BAWAAN perusahaan (is_default) memakai jam per hari untuk hari yang diatur.
 */
class JamKerja
{
    private static function peta(Company $c): array
    {
        $v = $c->getAttribute('work_hours');
        if (is_string($v) && $v !== '') {
            $v = json_decode($v, true);
        }
        if (! is_array($v)) {
            return [];
        }
        $hasil = [];
        foreach ($v as $hari => $j) {
            $h = (int) $hari;
            if ($h >= 1 && $h <= 7 && is_array($j) && self::jamSah($j['in'] ?? null) && self::jamSah($j['out'] ?? null)) {
                $hasil[$h] = ['in' => substr((string) $j['in'], 0, 5), 'out' => substr((string) $j['out'], 0, 5)];
            }
        }

        return $hasil;
    }

    private static function jamSah($v): bool
    {
        return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $v) === 1;
    }

    private static function hari($tanggal): int
    {
        return ($tanggal instanceof Carbon ? $tanggal : Carbon::parse((string) $tanggal))->dayOfWeekIso;
    }

    private static function detik(?string $jam): ?string
    {
        if (! $jam) {
            return null;
        }

        return strlen($jam) === 5 ? $jam . ':00' : substr($jam, 0, 8);
    }

    /** Hari ini diatur khusus? */
    public static function khusus(Company $c, $tanggal): bool
    {
        return isset(self::peta($c)[self::hari($tanggal)]);
    }

    /** Jam masuk lembaga di tanggal itu ("HH:MM:SS") atau null. */
    public static function masuk(Company $c, $tanggal): ?string
    {
        $p = self::peta($c)[self::hari($tanggal)] ?? null;

        return self::detik($p['in'] ?? ($c->time_in ? (string) $c->time_in : null));
    }

    /** Jam pulang lembaga di tanggal itu ("HH:MM:SS") atau null. */
    public static function pulang(Company $c, $tanggal): ?string
    {
        $p = self::peta($c)[self::hari($tanggal)] ?? null;

        return self::detik($p['out'] ?? ($c->time_out ? (string) $c->time_out : null));
    }

    public static function waktuMasuk(Company $c, string $tanggal): ?Carbon
    {
        $j = self::masuk($c, $tanggal);

        return $j ? Carbon::parse($tanggal . ' ' . $j) : null;
    }

    public static function waktuPulang(Company $c, string $tanggal): ?Carbon
    {
        $j = self::pulang($c, $tanggal);

        return $j ? Carbon::parse($tanggal . ' ' . $j) : null;
    }

    /** Jam untuk penghitung absen karyawan: shift khusus / grup menang; shift bawaan & tanpa shift ikut jam per hari. */
    public static function untukShift(?Shift $shift, Company $c, string $tanggal, string $jenis): ?string
    {
        $pakaiShift = $shift && (! $shift->is_default || ! self::khusus($c, $tanggal));
        if ($pakaiShift) {
            return $jenis === 'masuk' ? $shift->start_time : $shift->end_time;
        }

        return $jenis === 'masuk' ? self::masuk($c, $tanggal) : self::pulang($c, $tanggal);
    }

    /** Daftar Senin-Minggu untuk halaman pengaturan & API. */
    public static function daftar(Company $c): array
    {
        $peta = self::peta($c);
        $kerja = CompanySettings::workDays($c);
        $bawaanIn = $c->time_in ? substr((string) $c->time_in, 0, 5) : null;
        $bawaanOut = $c->time_out ? substr((string) $c->time_out, 0, 5) : null;
        $hari = [];
        foreach (CompanySettings::DAY_LABELS as $n => $label) {
            $hari[] = [
                'day' => $n, 'label' => $label, 'is_work_day' => in_array($n, $kerja, true),
                'custom' => isset($peta[$n]),
                'time_in' => $peta[$n]['in'] ?? $bawaanIn, 'time_out' => $peta[$n]['out'] ?? $bawaanOut,
            ];
        }

        return ['default_time_in' => $bawaanIn, 'default_time_out' => $bawaanOut, 'work_days' => $kerja, 'days' => $hari];
    }

    /**
     * Simpan dari isian [{day, is_work_day, time_in, time_out}] (atau peta hari => isian).
     * Jam kosong / sama dengan bawaan = memakai jam bawaan. Minimal 1 hari kerja.
     *
     * @throws \InvalidArgumentException pesan untuk pengguna
     */
    public static function simpan(Company $c, array $isian): void
    {
        $bawaanIn = $c->time_in ? substr((string) $c->time_in, 0, 5) : null;
        $bawaanOut = $c->time_out ? substr((string) $c->time_out, 0, 5) : null;
        $peta = [];
        $kerja = [];
        foreach ($isian as $k => $baris) {
            if (! is_array($baris)) {
                continue;
            }
            $h = (int) ($baris['day'] ?? $k);
            if ($h < 1 || $h > 7) {
                continue;
            }
            $label = CompanySettings::DAY_LABELS[$h];
            if (filter_var($baris['is_work_day'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $kerja[] = $h;
            }
            $in = trim((string) ($baris['time_in'] ?? ''));
            $out = trim((string) ($baris['time_out'] ?? ''));
            if ($in === '' && $out === '') {
                continue;
            }
            if (! self::jamSah($in) || ! self::jamSah($out)) {
                throw new \InvalidArgumentException("Jam {$label} harus diisi keduanya dengan format JJ:MM (mis. 08:00 dan 12:00).");
            }
            $in = substr($in, 0, 5);
            $out = substr($out, 0, 5);
            if ($in === $out) {
                throw new \InvalidArgumentException("Jam masuk dan pulang {$label} tidak boleh sama.");
            }
            if ($in !== $bawaanIn || $out !== $bawaanOut) {
                $peta[(string) $h] = ['in' => $in, 'out' => $out];
            }
        }
        $kerja = array_values(array_unique($kerja));
        sort($kerja);
        if (! $kerja) {
            throw new \InvalidArgumentException('Pilih minimal satu hari kerja.');
        }
        ksort($peta);
        $c->forceFill(['work_hours' => $peta ? json_encode($peta) : null])->save();
        CompanySettings::save($c, $kerja, null);
    }

    public static function ringkas(Company $c): string
    {
        $d = self::daftar($c);
        $bagian = [];
        foreach ($d['days'] as $h) {
            if ($h['is_work_day']) {
                $bagian[] = mb_substr($h['label'], 0, 3) . ' ' . ($h['time_in'] ?? '--') . '-' . ($h['time_out'] ?? '--');
            }
        }

        return implode(', ', $bagian);
    }
}
