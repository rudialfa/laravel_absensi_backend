<?php

namespace App\Http\Controllers\Web\Santri;

use App\Http\Controllers\Api\Santri\SantriDailyReportController;
use App\Http\Controllers\Api\Santri\SantriMonthlyReportController;
use App\Http\Controllers\Api\Santri\SantriPermissionController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\DailyReport;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

/**
 * C10: izin, laporan harian & bulanan santri di web — disimpan oleh API santri yang sama dengan aplikasi HP.
 * Aturan web mengikuti standar web karyawan (yang lebih lengkap): alasan wajib bila target tidak tercapai,
 * laporan harian bisa diisi sampai akhir hari berikutnya, laporan bulan depan tidak bisa dibuat.
 */
class SantriLaporanController extends Controller
{
    use PanggilApi;

    private function bulan(Request $r): Carbon
    {
        $b = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('bulan')) ? Carbon::parse($r->query('bulan') . '-01') : now()->startOfMonth();

        return $b->greaterThan(now()) ? now()->startOfMonth() : $b;
    }

    private function pesan(array $h, string $bawaan): string
    {
        $e = $h['body']['errors'] ?? null;
        if (is_array($e) && $e) {
            $pertama = reset($e);

            return (string) (is_array($pertama) ? reset($pertama) : $pertama);
        }

        return (string) ($h['body']['message'] ?? $bawaan);
    }

    private function hasil(array $h, string $route, string $ok, array $param = [])
    {
        abort_if(($h['code'] ?? 0) === 404, 404);

        return $h['ok'] ? redirect()->route($route, $param)->with('success', ApiBridge::pesan($h, $ok))
            : redirect()->route($route, $param)->withInput()->with('error', $this->pesan($h, 'Permintaan tidak bisa diproses.'));
    }

    private function unduh(string $kelas, array $isi, string $kembali)
    {
        try {
            $h = $this->unduhApi($kelas, 'export', $isi);
        } catch (Throwable $e) {
            report($e);
            $h = ['ok' => false, 'body' => ['message' => 'PDF gagal dibuat. Coba lagi atau unduh dari aplikasi HP.']];
        }

        return is_array($h) ? redirect()->route($kembali)->with('error', ApiBridge::pesan($h, 'PDF gagal dibuat.')) : $h;
    }

    // ---------------- IZIN ----------------
    public function izin(Request $request)
    {
        $pg = $this->api(SantriPermissionController::class, 'index', ['page' => max(1, (int) $request->query('page', 1))])['body']['data'] ?? [];

        return view('pages.santri.izin', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg)]);
    }

    public function izinStore(Request $request)
    {
        return $this->hasil($this->api(SantriPermissionController::class, 'store', $this->isi($request->only(['date_permission', 'reason']))), 'santri.web.izin', 'Izin diajukan ke ustadz.');
    }

    public function izinCancel(int $id)
    {
        return $this->hasil($this->api(SantriPermissionController::class, 'cancel', [], ['id' => $id]), 'santri.web.izin', 'Izin dibatalkan.');
    }

    // ---------------- LAPORAN HARIAN ----------------
    public function harian(Request $request)
    {
        $b = $this->bulan($request);
        $hariIni = $this->api(SantriDailyReportController::class, 'today')['body'] ?? [];
        $isi = $this->api(SantriDailyReportController::class, 'index', ['month' => $b->month, 'year' => $b->year, 'per_page' => 31])['body']['data']['data'] ?? [];
        $ringkas = (array) ($this->api(SantriDailyReportController::class, 'summary', ['month' => $b->month, 'year' => $b->year])['body']['data'] ?? []);
        $kemarin = DailyReport::where('company_id', $request->user()->company_id)->where('user_id', $request->user()->id)
            ->whereDate('date', now()->subDay()->toDateString())->whereNull('achievement')->first();

        return view('pages.santri.harian', ['hariIni' => $hariIni, 'isi' => $isi, 'ringkas' => $ringkas, 'bulan' => $b, 'kemarin' => $kemarin]);
    }

    public function harianStore(Request $request)
    {
        $request->validate(['target' => ['required', 'string', 'min:3', 'max:5000']], ['target.required' => 'Target hari ini wajib diisi.', 'target.min' => 'Target minimal 3 karakter.']);

        return $this->hasil($this->api(SantriDailyReportController::class, 'store', ['target' => (string) $request->input('target')]), 'santri.web.harian', 'Target pagi disimpan.');
    }

    public function harianUpdate(Request $request, int $id)
    {
        $r = DailyReport::where('company_id', $request->user()->company_id)->where('user_id', $request->user()->id)->findOrFail($id);
        if (! $r->can_update) {
            return redirect()->route('santri.web.harian')->with('error', 'Laporan tanggal ' . $r->date->format('d/m/Y') . ' sudah tidak bisa diubah.');
        }
        $request->validate([
            'achievement' => ['required', 'string', 'min:3', 'max:5000'],
            'is_achieved' => ['required', 'in:0,1'],
            'reason_not_achieved' => ['nullable', 'required_if:is_achieved,0', 'string', 'max:2000'],
        ], ['achievement.required' => 'Pencapaian hari ini wajib diisi.', 'reason_not_achieved.required_if' => 'Alasan wajib diisi kalau target tidak tercapai.']);
        $tercapai = $request->input('is_achieved') === '1';

        return $this->hasil($this->api(SantriDailyReportController::class, 'update', [
            'achievement' => (string) $request->input('achievement'), 'is_achieved' => $tercapai ? '1' : '0',
            'reason_not_achieved' => $tercapai ? null : (string) $request->input('reason_not_achieved'),
        ], ['id' => $id]), 'santri.web.harian', 'Pencapaian sore disimpan.');
    }

    public function harianExport(Request $request)
    {
        $b = $this->bulan($request);

        return $this->unduh(SantriDailyReportController::class, ['month' => $b->month, 'year' => $b->year], 'santri.web.harian');
    }

    // ---------------- LAPORAN BULANAN ----------------
    public function bulanan(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $tahun = $tahun >= 2020 && $tahun <= now()->year ? $tahun : now()->year;
        $isi = $this->api(SantriMonthlyReportController::class, 'index', ['year' => $tahun, 'per_page' => 24])['body']['data']['data'] ?? [];
        $ringkas = $this->api(SantriMonthlyReportController::class, 'summary', ['year' => $tahun])['body']['data'] ?? [];
        $sampai = $tahun < now()->year ? 12 : now()->month;
        $ada = array_map(fn ($x) => (int) ($x['month'] ?? 0), $isi);
        $belum = array_values(array_diff(range(1, $sampai), $ada));

        return view('pages.santri.bulanan', ['isi' => $isi, 'ringkas' => $ringkas, 'tahun' => $tahun, 'belum' => $belum]);
    }

    public function bulananCreate(Request $request)
    {
        return view('pages.santri.bulanan-form', ['r' => null, 'bulan' => $this->bulan($request)->format('Y-m')]);
    }

    public function bulananStore(Request $request)
    {
        $request->validate(['bulan' => ['required', 'date_format:Y-m']], ['bulan.required' => 'Bulan laporan wajib dipilih.'], ['bulan' => 'bulan']);
        $b = Carbon::parse($request->input('bulan') . '-01');
        if ($b->gt(now()->startOfMonth())) {
            return redirect()->route('santri.web.bulanan.create')->withInput()->with('error', 'Laporan untuk bulan yang belum berjalan tidak bisa dibuat.');
        }
        $h = $this->api(SantriMonthlyReportController::class, 'store', $this->isi($request->only(['target', 'achievement', 'problem', 'solution'])) + ['month' => $b->month, 'year' => $b->year]);
        if (! $h['ok']) {
            return redirect()->route('santri.web.bulanan.create', ['bulan' => $b->format('Y-m')])->withInput()->with('error', $this->pesan($h, 'Laporan gagal disimpan.'));
        }
        $id = (int) ($h['body']['data']['id'] ?? 0);
        if ($request->boolean('submit')) {
            $k = $this->api(SantriMonthlyReportController::class, 'submit', [], ['id' => $id]);

            return redirect()->route('santri.web.bulanan.edit', $id)->with($k['ok'] ? 'success' : 'error', $k['ok'] ? 'Laporan dikirim ke ustadz.' : $this->pesan($k, 'Laporan tersimpan sebagai draft, tapi gagal dikirim.'));
        }

        return redirect()->route('santri.web.bulanan.edit', $id)->with('success', 'Laporan disimpan sebagai draft.');
    }

    public function bulananEdit(int $id)
    {
        $h = $this->api(SantriMonthlyReportController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.santri.bulanan-form', ['r' => $h['body']['data'] ?? [], 'bulan' => null]);
    }

    public function bulananUpdate(Request $request, int $id)
    {
        $h = $this->api(SantriMonthlyReportController::class, 'update', $this->isi($request->only(['target', 'achievement', 'problem', 'solution'])), ['id' => $id]);
        if ($h['ok'] && $request->boolean('submit')) {
            $h = $this->api(SantriMonthlyReportController::class, 'submit', [], ['id' => $id]);
            if ($h['ok']) {
                $h['body']['message'] = 'Laporan dikirim ke ustadz.';
            }
        }

        return $this->hasil($h, 'santri.web.bulanan.edit', 'Laporan disimpan.', [$id]);
    }

    public function bulananDestroy(int $id)
    {
        $h = $this->api(SantriMonthlyReportController::class, 'destroy', [], ['id' => $id]);
        abort_if(($h['code'] ?? 0) === 404, 404);

        return $h['ok'] ? redirect()->route('santri.web.bulanan')->with('success', 'Laporan dihapus.')
            : redirect()->route('santri.web.bulanan.edit', $id)->with('error', $this->pesan($h, 'Laporan gagal dihapus.'));
    }

    public function bulananExport(Request $request)
    {
        return $this->unduh(SantriMonthlyReportController::class, ['year' => (int) $request->query('tahun', now()->year)], 'santri.web.bulanan');
    }
}
