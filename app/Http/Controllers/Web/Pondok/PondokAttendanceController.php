<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenUstadzAttendanceController;
use App\Http\Controllers\Controller;
use App\Services\Pondok\PondokAttendanceReport;
use App\Support\Web\ApiBridge;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * W9a: absensi santri (web ustadz) - harian, rekap bulanan, Excel, PDF (pembuat PDF sama dengan aplikasi HP).
 * Absen masuk / pulang santri tetap lewat aplikasi (lokasi + wajah); web hanya melihat & mengunduh.
 */
class PondokAttendanceController extends Controller
{
    public const STATUS = ['' => 'Semua', 'hadir' => 'Hadir (termasuk terlambat)', 'terlambat' => 'Terlambat', 'izin' => 'Izin',
        'belum' => 'Belum absen', 'tidak_hadir' => 'Tidak hadir', 'libur' => 'Libur'];

    public function __construct(private PondokAttendanceReport $laporan) {}

    public static function tanggalDari(Request $request): Carbon
    {
        $t = (string) $request->query('tanggal', '');
        try {
            $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) ? Carbon::createFromFormat('!Y-m-d', $t) : Carbon::today();
        } catch (\Throwable) {
            $d = Carbon::today();
        }

        return $d->gt(Carbon::today()) ? Carbon::today() : $d;
    }

    /** @return array{0: int, 1: int} tahun, bulan (bulan depan dikembalikan ke bulan ini) */
    public static function bulanDari(Request $request): array
    {
        $b = (string) $request->query('bulan', '');
        $ini = Carbon::today()->format('Y-m');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $b) || $b > $ini) {
            $b = $ini;
        }

        return [(int) substr($b, 0, 4), (int) substr($b, 5, 2)];
    }

    private function hari(Request $request): array
    {
        $hari = $this->laporan->hari($request->user()->company, self::tanggalDari($request));
        $filter = array_key_exists((string) $request->query('status'), self::STATUS) ? (string) $request->query('status') : '';
        $cari = mb_strtolower(trim((string) $request->query('q', '')));
        $rows = collect($hari['rows'])
            ->when($filter !== '', fn ($r) => $r->filter(fn ($x) => $filter === 'hadir' ? in_array($x['kode'], ['hadir', 'terlambat'], true) : $x['kode'] === $filter))
            ->when($request->filled('kelas'), fn ($r) => $r->filter(fn ($x) => $x['user']->department === $request->query('kelas')))
            ->when($cari !== '', fn ($r) => $r->filter(fn ($x) => str_contains(mb_strtolower($x['user']->name . ' ' . $x['user']->position), $cari)))
            ->values();

        return [$hari, $rows, $filter];
    }

    public function index(Request $request)
    {
        [$hari, $rows, $filter] = $this->hari($request);

        return view('pages.pondok.attendance.daily', ['hari' => $hari, 'rows' => $rows, 'filter' => $filter, 'cari' => (string) $request->query('q', ''),
            'kelas' => PondokSantriController::daftarPilihan((int) $request->user()->company_id)['kelas']]);
    }

    public function export(Request $request)
    {
        [$hari, $rows] = $this->hari($request);

        return \App\Support\Pdf\PdfTabel::unduh('absensi-santri-' . $hari['tanggal']->toDateString(), 'Absensi ' . $hari['tanggal']->format('d-m-Y'),
            ['Nama', 'Kelas', 'Kamar', 'Status', 'Jam masuk', 'Jam pulang', 'Telat (menit)', 'Pulang cepat (menit)', 'Cara', 'Keterangan izin'],
            $rows->map(fn ($r) => [$r['user']->name, $r['user']->department, $r['user']->position, $r['label'], $r['masuk'], $r['pulang'],
                $r['telat'], $r['pulang_cepat'], $r['cara'], $r['izin']]));
    }

    public function recap(Request $request)
    {
        [$tahun, $bulan] = self::bulanDari($request);

        return view('pages.pondok.attendance.recap', ['rekap' => $this->laporan->bulan($request->user()->company, $tahun, $bulan),
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan)]);
    }

    public function recapExport(Request $request)
    {
        [$tahun, $bulan] = self::bulanDari($request);
        $r = $this->laporan->bulan($request->user()->company, $tahun, $bulan);

        return \App\Support\Pdf\PdfTabel::unduh(sprintf('rekap-absensi-santri-%04d-%02d', $tahun, $bulan), sprintf('Rekap %02d-%04d', $bulan, $tahun),
            ['Nama', 'Kelas', 'Kamar', 'Hadir (hari)', 'Tepat waktu', 'Terlambat (kali)', 'Total telat (menit)', 'Pulang cepat (kali)', 'Izin (hari)', 'Tanpa keterangan (hari)'],
            collect($r['rows'])->map(fn ($x) => [$x['user']->name, $x['user']->department, $x['user']->position, $x['hadir'], $x['tepat'], $x['terlambat'],
                $x['menit_telat'], $x['pulang_cepat'], $x['izin'], $x['tanpa_keterangan']]));
    }

    public function recapPdf(Request $request)
    {
        [$tahun, $bulan] = self::bulanDari($request);
        $request->merge(['month' => $bulan, 'year' => $tahun]);

        return self::pdfAman(fn () => app()->call([app(PesantrenUstadzAttendanceController::class), 'exportAllPdf']));
    }

    /**
     * PDF dibuat oleh controller API ustadz yang sama dengan aplikasi HP. Bila pembuat PDF itu gagal,
     * halaman kembali dengan pesan (bukan halaman error 500) dan kesalahannya dicatat di log server.
     */
    public static function pdfAman(callable $buat)
    {
        try {
            $hasil = ApiBridge::unduh($buat);
        } catch (\Throwable $e) {
            report($e);

            return tap(back()->with('error', 'PDF gagal dibuat. Coba lagi; bila berulang hubungi admin.'), fn () => report($e)); // C15: tanpa detail galat PDF
        }

        return is_array($hasil) ? back()->with('error', ApiBridge::pesan($hasil, 'PDF gagal dibuat.')) : $hasil;
    }
}
