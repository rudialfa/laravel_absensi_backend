<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeDailyReportController;
use App\Http\Controllers\Api\Employee\EmployeeMonthlyReportController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\MonthlyReport;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** C8: laporan harian (target pagi + pencapaian sore) & laporan bulanan karyawan di web — lewat API yang sama dengan aplikasi HP. */
class KaryawanLaporanController extends Controller
{
    use PanggilApi;

    private function bulan(Request $r): Carbon
    {
        $b = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('bulan')) ? Carbon::parse($r->query('bulan') . '-01') : now()->startOfMonth();

        return $b->greaterThan(now()) ? now()->startOfMonth() : $b;
    }

    // ---------------- HARIAN ----------------
    public function harian(Request $request)
    {
        $b = $this->bulan($request);
        $hariIni = $this->api(EmployeeDailyReportController::class, 'today')['body'] ?? [];
        $isi = $this->api(EmployeeDailyReportController::class, 'index', ['month' => $b->month, 'year' => $b->year, 'per_page' => 31])['body']['data']['data'] ?? [];
        $ringkas = $this->api(EmployeeDailyReportController::class, 'summary', ['month' => $b->month, 'year' => $b->year])['body']['data'] ?? [];

        return view('pages.karyawan.c8.harian', ['hariIni' => $hariIni, 'isi' => $isi, 'ringkas' => $ringkas, 'bulan' => $b]);
    }

    public function harianStore(Request $request)
    {
        return $this->selesai($this->api(EmployeeDailyReportController::class, 'store', $this->isi($request->only(['target']))), 'karyawan.harian', 'Target pagi disimpan.');
    }

    public function harianUpdate(Request $request, int $id)
    {
        $d = $request->input('mode') === 'target'
            ? $request->only(['target'])
            : $request->only(['achievement', 'is_achieved', 'reason_not_achieved']);
        if (($d['is_achieved'] ?? null) === '1') {
            unset($d['reason_not_achieved']);
        }

        return $this->selesai($this->api(EmployeeDailyReportController::class, 'update', $this->isi($d), ['id' => $id]), 'karyawan.harian', 'Laporan disimpan.');
    }

    public function harianExport(Request $request)
    {
        $b = $this->bulan($request);
        $h = $this->unduhApi(EmployeeDailyReportController::class, 'export', ['month' => $b->month, 'year' => $b->year]);

        return is_array($h) ? redirect()->route('karyawan.harian')->with('error', ApiBridge::pesan($h, 'PDF gagal dibuat.')) : $h;
    }

    // ---------------- BULANAN ----------------
    public function bulanan(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $tahun = $tahun >= 2020 && $tahun <= now()->year ? $tahun : now()->year;
        $isi = $this->api(EmployeeMonthlyReportController::class, 'index', ['year' => $tahun, 'per_page' => 24])['body']['data']['data'] ?? [];
        $ringkas = $this->api(EmployeeMonthlyReportController::class, 'summary', ['year' => $tahun])['body']['data'] ?? [];

        return view('pages.karyawan.c8.bulanan', ['isi' => $isi, 'ringkas' => $ringkas, 'tahun' => $tahun]);
    }

    public function bulananCreate(Request $request)
    {
        return view('pages.karyawan.c8.bulanan-form', ['r' => null, 'bulan' => $this->bulan($request)->format('Y-m')]);
    }

    public function bulananStore(Request $request)
    {
        $request->validate(['bulan' => ['required', 'date_format:Y-m']], ['bulan.required' => 'Bulan laporan wajib dipilih.'], ['bulan' => 'bulan']);
        $b = Carbon::parse($request->input('bulan') . '-01');
        $d = $this->isi($request->only(['target', 'achievement', 'problem', 'solution'])) + ['month' => $b->month, 'year' => $b->year, 'submit' => $request->boolean('submit') ? 1 : 0];
        $h = $this->api(EmployeeMonthlyReportController::class, 'store', $d);
        if (! $h['ok']) {
            return redirect()->route('karyawan.bulanan.create', ['bulan' => $b->format('Y-m')])->withInput()->with('error', ApiBridge::pesan($h, 'Laporan gagal disimpan.'));
        }

        return redirect()->route('karyawan.bulanan.edit', (int) ($h['body']['data']['id'] ?? 0))->with('success', ApiBridge::pesan($h, 'Laporan disimpan.'));
    }

    public function bulananEdit(int $id)
    {
        $h = $this->api(EmployeeMonthlyReportController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.karyawan.c8.bulanan-form', ['r' => $h['body']['data'] ?? [], 'bulan' => null]);
    }

    public function bulananUpdate(Request $request, int $id)
    {
        $d = $this->isi($request->only(['target', 'achievement', 'problem', 'solution'])) + ['submit' => $request->boolean('submit') ? 1 : 0, 'remove_attachment' => $request->boolean('remove_attachment') ? 1 : 0];

        return $this->selesai($this->api(EmployeeMonthlyReportController::class, 'update', $d, ['id' => $id]), 'karyawan.bulanan.edit', 'Laporan disimpan.', [$id]);
    }

    public function bulananDestroy(int $id)
    {
        $h = $this->api(EmployeeMonthlyReportController::class, 'destroy', [], ['id' => $id]);
        abort_if(($h['code'] ?? 0) === 404, 404);

        return $h['ok'] ? redirect()->route('karyawan.bulanan')->with('success', 'Laporan dihapus.')
            : redirect()->route('karyawan.bulanan.edit', $id)->with('error', ApiBridge::pesan($h, 'Laporan gagal dihapus.'));
    }

    public function bulananExport(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $h = $this->unduhApi(EmployeeMonthlyReportController::class, 'export', ['year' => $tahun]);

        return is_array($h) ? redirect()->route('karyawan.bulanan')->with('error', ApiBridge::pesan($h, 'PDF gagal dibuat.')) : $h;
    }

    public static function namaBulan(int $m): string
    {
        return MonthlyReport::MONTH_NAMES[$m] ?? (string) $m;
    }
}
