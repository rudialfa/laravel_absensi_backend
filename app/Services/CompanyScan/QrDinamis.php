<?php

namespace App\Services\CompanyScan;

use App\Models\CompanyScan\ScanSetting;
use App\Modules\NameCard\Models\EmployeeCard;
use App\Modules\NameCard\Services\QrCardService;
use Carbon\CarbonInterface;

/**
 * C17: QR dinamis kartu nama di aplikasi HP / web karyawan.
 *
 * Isi QR : DQ1-{id kartu}-{langkah}-{tanda}
 *   langkah = floor(jam Unix / 30)  -> QR berganti tiap 30 detik
 *   tanda   = 10 huruf dari HMAC-SHA256(rahasia kartu, "{id}.{langkah}"), huruf ke-i = ALFABET[byte ke-i % 32]
 *   rahasia = HMAC-SHA256(APP_KEY, "qr-dinamis|{id}|{token kartu}") dalam hex, dikirim ke aplikasi pemilik kartu saja.
 * Aplikasi menghitung QR sendiri (tetap jalan tanpa internet). Kartu diganti HR -> id baru -> QR lama mati.
 * Diperiksa terhadap JAM SCAN (bukan jam server), jadi scan dari antrean offline alat tetap sah.
 * Kartu cetak (token 16 huruf) tetap berlaku, kecuali HR memilih "Hanya QR aplikasi".
 */
class QrDinamis
{
    public const PREFIX = 'DQ1';

    public const PERIODE = 30;

    /** Selisih langkah yang masih diterima (2 x 30 detik ke depan / belakang): jam HP / alat sedikit meleset. */
    public const TOLERANSI = 2;

    public const PANJANG = 10;

    public const ALFABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function rahasia(EmployeeCard $kartu): string
    {
        return hash_hmac('sha256', 'qr-dinamis|' . $kartu->id . '|' . $kartu->token, (string) config('app.key'));
    }

    public static function langkah(CarbonInterface|int $waktu): int
    {
        $ts = $waktu instanceof CarbonInterface ? $waktu->getTimestamp() : $waktu;

        return intdiv($ts, self::PERIODE);
    }

    public static function tanda(string $rahasiaHex, int $id, int $langkah): string
    {
        $h = hash_hmac('sha256', $id . '.' . $langkah, (string) hex2bin($rahasiaHex), true);
        $s = '';
        for ($i = 0; $i < self::PANJANG; $i++) {
            $s .= self::ALFABET[ord($h[$i]) % 32];
        }

        return $s;
    }

    public static function kode(EmployeeCard $kartu, int $langkah): string
    {
        return self::PREFIX . '-' . $kartu->id . '-' . $langkah . '-' . self::tanda(self::rahasia($kartu), (int) $kartu->id, $langkah);
    }

    /** Untuk aplikasi / web pemilik kartu. */
    public static function info(EmployeeCard $kartu): array
    {
        $s = ScanSetting::untuk((int) $kartu->company_id);

        return [
            'prefix' => self::PREFIX,
            'card_id' => (int) $kartu->id,
            'secret' => self::rahasia($kartu),
            'period' => self::PERIODE,
            'length' => self::PANJANG,
            'alphabet' => self::ALFABET,
            'server_time' => now()->getTimestamp(),
            'mode' => $s->qr_mode ?: 'kartu_dan_aplikasi',
            'scan_enabled' => (bool) $s->enabled,
        ];
    }

    public static function dinamis(string $qr): bool
    {
        return str_starts_with(strtoupper(trim($qr)), self::PREFIX . '-');
    }

    /**
     * @return array{0: ?EmployeeCard, 1: ?string} kartu (bila dikenali) dan alasan ditolak (null = sah)
     */
    public function periksa(string $qr, int $companyId, CarbonInterface $waktuScan): array
    {
        $qr = strtoupper(trim($qr));

        if (self::dinamis($qr)) {
            if (! preg_match('/^' . self::PREFIX . '-(\d{1,10})-(\d{1,12})-([' . self::ALFABET . ']{' . self::PANJANG . '})$/D', $qr, $m)) {
                return [null, 'kartu_tidak_dikenal'];
            }
            $kartu = EmployeeCard::where('id', (int) $m[1])->where('company_id', $companyId)->where('active', 1)->first();
            if (! $kartu || ! hash_equals(self::tanda(self::rahasia($kartu), (int) $kartu->id, (int) $m[2]), $m[3])) {
                return [null, 'kartu_tidak_dikenal'];
            }
            if (abs((int) $m[2] - self::langkah($waktuScan)) > self::TOLERANSI) {
                return [$kartu, 'qr_kedaluwarsa'];
            }

            return [$kartu, null];
        }

        $kartu = app(QrCardService::class)->resolve($qr, $companyId);
        if (! $kartu) {
            return [null, 'kartu_tidak_dikenal'];
        }
        if (ScanSetting::untuk($companyId)->qr_mode === 'hanya_aplikasi') {
            return [$kartu, 'kartu_cetak_dimatikan'];
        }

        return [$kartu, null];
    }
}
