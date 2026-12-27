<?php

namespace App\Services\CompanyScan;

use App\Models\CompanyScan\ScanStation;
use Illuminate\Http\Request;

/**
 * C17: terakhir terhubung + kondisi alat scan dari header yang dikirim ESP32 di setiap permintaan:
 *   X-Firmware-Build, X-Firmware-Version, X-Battery (0-100, -1 = tanpa modul), X-Charging (0/1), X-Pending, X-Rssi.
 * Kios web tidak mengirim header ini; hanya "terakhir terhubung" yang diperbarui.
 */
class StatusAlat
{
    /** Alat ping tiap 60 detik; dianggap offline bila 3 menit tanpa kabar. */
    public const ONLINE_MENIT = 3;

    public static function catat(ScanStation $st, Request $r): void
    {
        $isi = [];
        if (! $st->last_seen_at || $st->last_seen_at->lt(now()->subMinute()) || $st->last_ip !== $r->ip()) {
            $isi['last_seen_at'] = now();
            $isi['last_ip'] = $r->ip();
        }

        $status = [];
        $v = $r->headers->get('X-Firmware-Build');
        if ($v !== null && ctype_digit($v) && strlen($v) <= 9) {
            $status['firmware_build'] = (int) $v;
        }
        $v = $r->headers->get('X-Firmware-Version');
        if ($v !== null) {
            $v = mb_substr((string) preg_replace('/[^A-Za-z0-9._+\- ]/', '', $v), 0, 30);
            $status['firmware_version'] = $v !== '' ? $v : null;
        }
        $v = $r->headers->get('X-Battery');
        if ($v !== null && preg_match('/^-?\d{1,3}$/', $v)) {
            $status['battery_pct'] = (int) $v >= 0 && (int) $v <= 100 ? (int) $v : null;
        }
        $v = $r->headers->get('X-Charging');
        if ($v !== null) {
            $status['charging'] = in_array($v, ['1', 'true'], true) ? true : (in_array($v, ['0', 'false'], true) ? false : null);
        }
        $v = $r->headers->get('X-Pending');
        if ($v !== null && ctype_digit($v) && strlen($v) <= 7) {
            $status['pending_scans'] = (int) $v;
        }
        $v = $r->headers->get('X-Rssi');
        if ($v !== null && preg_match('/^-?\d{1,3}$/', $v)) {
            $status['rssi'] = max(-127, min(0, (int) $v));
        }

        if ($status) {
            foreach ($status as $k => $nilai) {
                if ($st->getAttribute($k) !== $nilai) {
                    $isi[$k] = $nilai;
                }
            }
            if ($isi || ! $st->status_at || $st->status_at->lt(now()->subMinute())) {
                $isi['status_at'] = now();
            }
        }

        if ($isi) {
            $st->forceFill($isi)->saveQuietly();
        }
    }

    public static function online(ScanStation $st): bool
    {
        return $st->last_seen_at !== null && $st->last_seen_at->gt(now()->subMinutes(self::ONLINE_MENIT));
    }
}
