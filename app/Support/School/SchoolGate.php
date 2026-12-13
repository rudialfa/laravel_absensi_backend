<?php

namespace App\Support\School;

use App\Models\CompanySubscription;
use Illuminate\Support\Facades\DB;

/**
 * Gerbang operasional sekolah (tahap S8a): satu tempat untuk menjawab "sekolah ini boleh beroperasi?".
 *
 * Boleh beroperasi bila: lembaga bertipe school, tidak disuspend (companies.is_active), dan langganannya
 * aktif / trial / masih dalam masa toleransi (memakai CompanySubscription::isActive() milik modul langganan).
 *
 * Dipakai oleh: scheduler sekolah (alpa otomatis, kegiatan, asrama, poin), dan nanti oleh API sekolah,
 * endpoint perangkat tap, serta akses wali (tahap S4).
 */
final class SchoolGate
{
    public const OK = 'OK';
    public const TOLERANSI = 'MASA_TOLERANSI';
    public const NONAKTIF = 'SEKOLAH_NONAKTIF';
    public const BELUM = 'BELUM_BERLANGGANAN';
    public const HABIS = 'LANGGANAN_HABIS';
    public const BUKAN = 'BUKAN_SEKOLAH';

    /**
     * @return array{boleh: bool, kode: string, pesan: string, langganan: ?string, berakhir: ?string}
     */
    public static function status(int $companyId): array
    {
        $lembaga = DB::table('companies')->where('id', $companyId)->first(['id', 'type', 'is_active', 'suspend_reason']);
        if (!$lembaga || $lembaga->type !== 'school') {
            return self::hasil(false, self::BUKAN, 'Lembaga ini bukan sekolah.');
        }
        if (!$lembaga->is_active) {
            $alasan = trim((string) $lembaga->suspend_reason);

            return self::hasil(false, self::NONAKTIF, 'Sekolah sedang dinonaktifkan oleh pengelola aplikasi' . ($alasan !== '' ? " ({$alasan})" : '') . '. Hubungi admin pusat.');
        }

        $langganan = CompanySubscription::where('company_id', $companyId)->first();
        if (!$langganan) {
            return self::hasil(false, self::BELUM, 'Sekolah belum berlangganan. Admin sekolah dapat memulai trial atau memilih paket di menu Langganan.');
        }
        $langganan->syncStatus();
        $berakhir = $langganan->expires_at?->toIso8601String();
        if (!$langganan->isActive()) {
            return self::hasil(false, self::HABIS, 'Langganan sekolah sudah berakhir (termasuk masa toleransi ' . CompanySubscription::graceDays() . ' hari). Admin sekolah perlu memperpanjang di menu Langganan.', $langganan->status, $berakhir);
        }
        if ($langganan->isGrace()) {
            return self::hasil(true, self::TOLERANSI, 'Langganan sekolah sudah berakhir dan sedang dalam masa toleransi. Segera perpanjang supaya layanan tidak terhenti.', $langganan->status, $berakhir);
        }

        return self::hasil(true, self::OK, 'Aktif', $langganan->status, $berakhir);
    }

    public static function boleh(int $companyId): bool
    {
        return self::status($companyId)['boleh'];
    }

    /**
     * ID sekolah yang boleh beroperasi (untuk scheduler). Bila $hanya diisi, hanya lembaga itu yang diperiksa.
     *
     * @param  array<int, array<string, mixed>>|null $dilewati diisi daftar sekolah yang dilewati beserta kodenya
     * @return array<int, int>
     */
    public static function idAktif(?int $hanya = null, ?array &$dilewati = null): array
    {
        $dilewati = [];
        $boleh = [];
        $daftar = DB::table('companies')->where('type', 'school')
            ->when($hanya, fn ($q) => $q->where('id', $hanya))
            ->orderBy('id')->pluck('id');
        foreach ($daftar as $id) {
            $s = self::status((int) $id);
            if ($s['boleh']) {
                $boleh[] = (int) $id;
            } else {
                $dilewati[] = ['company_id' => (int) $id, 'kode' => $s['kode']];
            }
        }

        return $boleh;
    }

    /** @return array{boleh: bool, kode: string, pesan: string, langganan: ?string, berakhir: ?string} */
    private static function hasil(bool $boleh, string $kode, string $pesan, ?string $langganan = null, ?string $berakhir = null): array
    {
        return compact('boleh', 'kode', 'pesan', 'langganan', 'berakhir');
    }
}
