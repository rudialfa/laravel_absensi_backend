<?php

namespace App\Services\CompanyScan;

use App\Models\CompanyScan\ScanStation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * C20: kode setup alat scan QR.
 *  - HR membuat kode (12 huruf, 15 menit, sekali pakai) untuk stasiun jenis "device" miliknya.
 *  - Aplikasi menampilkan QR "AQ1<TAB>kode<TAB>wifi<TAB>password"; kamera alat membacanya, menyambung Wi-Fi,
 *    lalu menukar kode ke server (POST /api/company/scan/v1/klaim) dan menerima kunci stasiun BARU.
 *  - Kunci lama baru tidak berlaku saat kode ditukar. Kunci asli tidak pernah ada di QR.
 */
class KlaimAlat
{
    public const MENIT = 15;

    public const HURUF = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';   // 32 huruf, tanpa 0/O/1/I

    public const PANJANG = 12;

    public function __construct(private StationService $stations) {}

    /** @return array{0: string, 1: Carbon} kode asli & kedaluwarsa */
    public function buatKode(ScanStation $st, int $oleh): array
    {
        $kode = '';
        for ($i = 0; $i < self::PANJANG; $i++) {
            $kode .= self::HURUF[random_int(0, strlen(self::HURUF) - 1)];
        }
        $habis = now()->addMinutes(self::MENIT);
        $st->forceFill(['claim_hash' => self::hash($kode), 'claim_expires_at' => $habis, 'claim_by' => $oleh])->save();

        return [$kode, $habis];
    }

    public static function rapikan(?string $kode): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $kode) ?? '');
    }

    public static function hash(string $kode): string
    {
        return hash('sha256', 'klaim-alat|' . self::rapikan($kode));
    }

    /** @return array{0: ScanStation, 1: string}|null stasiun & kunci baru; null bila kode salah / kedaluwarsa / sudah dipakai */
    public function tukar(?string $kode, ?string $ip = null): ?array
    {
        $kode = self::rapikan($kode);
        if (strlen($kode) !== self::PANJANG) {
            return null;
        }

        return DB::transaction(function () use ($kode, $ip) {
            $st = ScanStation::where('claim_hash', self::hash($kode))->lockForUpdate()->first();
            if (! $st || ! $st->claim_expires_at || Carbon::parse($st->claim_expires_at)->lte(now()) || $st->kind !== 'device') {
                return null;
            }
            $kunci = $this->stations->gantiKunci($st);
            $st->forceFill(['claim_hash' => null, 'claim_expires_at' => null, 'claimed_at' => now()])->save();
            Log::info('C20 alat scan dipasang lewat QR setup', ['station_id' => $st->id, 'company_id' => $st->company_id, 'oleh' => $st->claim_by, 'ip' => $ip]);

            return [$st->fresh('company'), $kunci];
        });
    }

    public static function menunggu(ScanStation $st): bool
    {
        return $st->claim_hash !== null && $st->claim_expires_at !== null && Carbon::parse($st->claim_expires_at)->gt(now());
    }
}
