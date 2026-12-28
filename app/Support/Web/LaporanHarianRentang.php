<?php

namespace App\Support\Web;

use App\Models\DailyReport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * C2: laporan harian dengan rentang tanggal (web HR & web ustadz).
 *   ?dari=YYYY-MM-DD&sampai=YYYY-MM-DD  (alamat lama ?tanggal=YYYY-MM-DD tetap jalan = satu hari)
 *   Paling lama 92 hari; tanggal yang akan datang dikembalikan ke hari ini; dari > sampai ditukar.
 */
class LaporanHarianRentang
{
    public const MAKS_HARI = 92;

    public const STATUS = ['' => 'Semua status', 'tercapai' => 'Tercapai', 'tidak' => 'Tidak tercapai', 'sore' => 'Menunggu capaian sore'];

    private static function tgl($s): ?Carbon
    {
        if (! is_string($s) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $s);
        } catch (\Throwable) {
            return null;
        }

        return ($d && $d->format('Y-m-d') === $s) ? $d : null;
    }

    /** @return array{dari: Carbon, sampai: Carbon, satu: bool, pesan: ?string, hari: int} */
    public static function rentang(Request $request): array
    {
        $hariIni = Carbon::today();
        $tanggal = self::tgl($request->query('tanggal'));
        $dari = self::tgl($request->query('dari')) ?? $tanggal ?? $hariIni->copy();
        $sampai = self::tgl($request->query('sampai')) ?? $tanggal ?? $dari->copy();
        $pesan = null;
        if ($dari->gt($hariIni)) {
            $dari = $hariIni->copy();
        }
        if ($sampai->gt($hariIni)) {
            $sampai = $hariIni->copy();
        }
        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ((int) $dari->diffInDays($sampai, true) + 1 > self::MAKS_HARI) {
            $sampai = $dari->copy()->addDays(self::MAKS_HARI - 1);
            $pesan = 'Rentang paling lama ' . self::MAKS_HARI . ' hari (±3 bulan). Tanggal akhir disesuaikan menjadi ' . $sampai->translatedFormat('d F Y') . '.';
        }

        return ['dari' => $dari->startOfDay(), 'sampai' => $sampai->startOfDay(), 'satu' => $dari->isSameDay($sampai), 'pesan' => $pesan,
            'hari' => (int) $dari->diffInDays($sampai, true) + 1];
    }

    public static function status(Request $request): string
    {
        $s = (string) $request->query('status', '');

        return array_key_exists($s, self::STATUS) ? $s : '';
    }

    /** Laporan dalam rentang untuk orang-orang tertentu (semua karyawan / santri aktif lembaga ini). */
    public static function query(int $companyId, Collection $orangId, Carbon $dari, Carbon $sampai, string $status = ''): Builder
    {
        return DailyReport::query()->where('company_id', $companyId)->whereIn('user_id', $orangId->all())
            ->whereBetween('date', [$dari->toDateString(), $sampai->toDateString()])
            ->when($status === 'tercapai', fn ($q) => $q->whereNotNull('achievement')->where('is_achieved', true))
            ->when($status === 'tidak', fn ($q) => $q->whereNotNull('achievement')->where('is_achieved', false))
            ->when($status === 'sore', fn ($q) => $q->whereNull('achievement'));
    }

    /**
     * Ringkasan per orang (termasuk yang tidak pernah mengisi).
     *
     * @return Collection<int, array{user: mixed, isi: int, tercapai: int, tidak: int, sore: int, kosong: int, persen: ?float}>
     */
    public static function ringkas(int $companyId, Collection $orang, Carbon $dari, Carbon $sampai, int $hari): Collection
    {
        $agg = self::query($companyId, $orang->pluck('id'), $dari, $sampai)
            ->selectRaw('user_id, COUNT(*) as isi,
                SUM(CASE WHEN achievement IS NOT NULL AND is_achieved = 1 THEN 1 ELSE 0 END) as tercapai,
                SUM(CASE WHEN achievement IS NOT NULL AND is_achieved = 0 THEN 1 ELSE 0 END) as tidak,
                SUM(CASE WHEN achievement IS NULL THEN 1 ELSE 0 END) as sore')
            ->groupBy('user_id')->get()->keyBy('user_id');

        return $orang->map(function ($u) use ($agg, $hari) {
            $a = $agg->get($u->id);
            $t = (int) ($a->tercapai ?? 0);
            $n = (int) ($a->tidak ?? 0);

            return ['user' => $u, 'isi' => (int) ($a->isi ?? 0), 'tercapai' => $t, 'tidak' => $n, 'sore' => (int) ($a->sore ?? 0),
                'kosong' => max(0, $hari - (int) ($a->isi ?? 0)), 'persen' => ($t + $n) ? round($t / ($t + $n) * 100, 1) : null];
        })->values();
    }

    /** Teks periode: "19 Desember 2026" atau "1 - 19 Desember 2026". */
    public static function label(Carbon $dari, Carbon $sampai): string
    {
        if ($dari->isSameDay($sampai)) {
            return $dari->translatedFormat('d F Y');
        }

        return $dari->translatedFormat($dari->year === $sampai->year ? 'd F' : 'd F Y') . ' - ' . $sampai->translatedFormat('d F Y');
    }

    public static function statusLaporan($r): string
    {
        if ($r->achievement === null) {
            return 'Menunggu sore';
        }

        return $r->is_achieved ? 'Tercapai' : 'Tidak tercapai';
    }
}
