<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Santri\SantriPrayerController;
use App\Http\Controllers\Api\Ustadz\PesantrenAnalyticsController;
use App\Http\Controllers\Api\Ustadz\PesantrenDashboardController;
use App\Http\Controllers\Api\Ustadz\PesantrenPrayerController;
use App\Http\Controllers\Api\Ustadz\Pesantrenqurancontroller;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\User;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * C10b: fitur aplikasi HP ustadz yang belum ada di web pondok — ringkasan hari ini, analitik bulanan & per santri,
 * jadwal sholat, Al-Qur'an (daftar surah, baca, cari, halaman yang sudah dibaca santri). Data dari API ustadz yang sama.
 */
class PondokUstadzLainController extends Controller
{
    use PanggilApi;

    private function bulan(Request $r): Carbon
    {
        $b = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('bulan')) ? Carbon::parse($r->query('bulan') . '-01') : now()->startOfMonth();

        return $b->greaterThan(now()) ? now()->startOfMonth() : $b;
    }

    private function santriPondok(Request $r, int $id): User
    {
        return User::where('company_id', $r->user()->company_id)->where('role', 'santri')->findOrFail($id);
    }

    public function ringkasan()
    {
        return view('pages.pondok.c10b.ringkasan', ['d' => $this->api(PesantrenDashboardController::class, 'ustadz')['body']['data'] ?? []]);
    }

    public function analitik(Request $request)
    {
        $b = $this->bulan($request);
        $d = $this->api(PesantrenAnalyticsController::class, 'monthly', ['month' => $b->month, 'year' => $b->year])['body']['data'] ?? [];
        $santri = User::where('company_id', $request->user()->company_id)->where('role', 'santri')->orderBy('name')->get(['id', 'name', 'department']);

        return view('pages.pondok.c10b.analitik', ['d' => $d, 'bulan' => $b, 'santri' => $santri]);
    }

    public function analitikSantri(Request $request, int $id)
    {
        $this->santriPondok($request, $id);
        $b = $this->bulan($request);
        $h = $this->api(PesantrenAnalyticsController::class, 'santriDetail', ['month' => $b->month, 'year' => $b->year], ['santriId' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.pondok.c10b.analitik-santri', ['d' => $h['body']['data'] ?? [], 'bulan' => $b]);
    }

    public function sholat(Request $request)
    {
        $b = $this->bulan($request);
        $hariIni = $this->api(SantriPrayerController::class, 'today');
        $sebulan = $this->api(PesantrenPrayerController::class, 'monthly', ['month' => $b->month, 'year' => $b->year]);

        return view('pages.pondok.c10b.sholat', ['ok' => $hariIni['ok'], 'd' => $hariIni['body']['data'] ?? [], 'pesan' => ApiBridge::pesan($hariIni, 'Jadwal sholat tidak tersedia.'),
            'bulanan' => $sebulan['ok'] ? ($sebulan['body']['data']['prayers'] ?? []) : [], 'bulan' => $b, 'kota' => $request->user()->company?->city]);
    }

    public function quran()
    {
        $h = $this->api(Pesantrenqurancontroller::class, 'surahList');
        $santri = User::where('company_id', request()->user()->company_id)->where('role', 'santri')->orderBy('name')->get(['id', 'name', 'department']);

        return view('pages.pondok.c10b.quran', ['ok' => $h['ok'], 'surah' => $h['body']['data']['surah'] ?? [], 'pesan' => ApiBridge::pesan($h, 'Daftar surah belum bisa diambil.'), 'santri' => $santri]);
    }

    public function quranCari(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $h = $q === '' ? ['ok' => false, 'body' => ['message' => '']] : $this->api(Pesantrenqurancontroller::class, 'search', ['q' => $q]);

        return view('pages.pondok.c10b.quran-cari', ['q' => $q, 'ok' => $h['ok'], 'd' => $h['body']['data'] ?? [], 'pesan' => (string) ($h['body']['message'] ?? '')]);
    }

    public function quranSurah(int $number)
    {
        abort_if($number < 1 || $number > 114, 404);
        $h = $this->api(Pesantrenqurancontroller::class, 'surahDetail', [], ['number' => $number]);

        return view('pages.pondok.c10b.surah', ['ok' => $h['ok'], 's' => $h['body']['data'] ?? [], 'nomor' => $number, 'pesan' => ApiBridge::pesan($h, 'Surah belum bisa diambil.')]);
    }

    public function quranSantri(Request $request, int $id)
    {
        $s = $this->santriPondok($request, $id);
        $kartu = $this->api(Pesantrenqurancontroller::class, 'kartuSantri', [], ['santriId' => $id])['body']['data'] ?? [];
        $dibaca = $this->api(Pesantrenqurancontroller::class, 'halamanDibaca', [], ['santriId' => $id])['body']['data'] ?? [];

        return view('pages.pondok.c10b.quran-santri', ['s' => $s, 'k' => $kartu, 'b' => $dibaca]);
    }
}
