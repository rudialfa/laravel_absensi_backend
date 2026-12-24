<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenDailyReportController;
use App\Http\Controllers\Api\Ustadz\PesantrenMonthlyReportController;
use App\Http\Controllers\Api\Ustadz\PesantrenPerformanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\DailyReport;
use App\Models\MonthlyReport;
use App\Models\PerformanceScore;
use App\Models\User;
use App\Support\Web\LaporanHarianRentang;
use Illuminate\Http\Request;

/**
 * W9b: laporan santri (web ustadz).
 *   Harian  : target pagi & capaian sore yang diisi santri di aplikasi (ustadz melihat).
 *   Bulanan : laporan bulanan santri; ustadz menyetujui dengan nilai 0-100 atau menolak (API ustadz yang sama).
 *   Nilai   : skor dari capaian laporan harian (dihitung lewat API generate yang sama).
 */
class PondokReportController extends Controller
{
    use PakaiApi;

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function santri(Request $request)
    {
        return User::where('company_id', $this->cid($request))->where('role', 'santri')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'department', 'position']);
    }

    /** C2: laporan harian santri satu tanggal (seperti dulu) atau rentang tanggal (?dari=&sampai=), saring santri & status. */
    public function index(Request $request)
    {
        $cid = $this->cid($request);
        $rg = LaporanHarianRentang::rentang($request);
        $status = LaporanHarianRentang::status($request);
        $orang = $this->santri($request);
        $pilih = (int) $request->query('santri', 0);
        $pilih = $orang->contains('id', $pilih) ? $pilih : 0;
        $dasar = ['rg' => $rg, 'tgl' => $rg['dari'], 'status' => $status, 'pilih' => $pilih, 'orangList' => $orang];

        if ($rg['satu'] && ! $pilih && $status === '') {
            $tgl = $rg['dari'];
            $lap = DailyReport::where('company_id', $cid)->whereDate('date', $tgl->toDateString())
                ->whereIn('user_id', $orang->pluck('id'))->get()->keyBy('user_id');

            return view('pages.pondok.reports.daily', $dasar + [
                'mode' => 'hari', 'rows' => $orang->map(fn ($u) => ['user' => $u, 'r' => $lap->get($u->id)]),
                'ringkas' => ['total' => $orang->count(), 'pagi' => $lap->count(), 'sore' => $lap->whereNotNull('achievement')->count(),
                    'tercapai' => $lap->whereNotNull('achievement')->where('is_achieved', true)->count()],
            ]);
        }

        $dipilih = $pilih ? $orang->where('id', $pilih)->values() : $orang;

        return view('pages.pondok.reports.daily', $dasar + [
            'mode' => 'rentang',
            'ringkasan' => LaporanHarianRentang::ringkas($cid, $dipilih, $rg['dari'], $rg['sampai'], $rg['hari']),
            'laporan' => LaporanHarianRentang::query($cid, $dipilih->pluck('id'), $rg['dari'], $rg['sampai'], $status)
                ->with('user:id,name,department')->orderByDesc('date')->orderBy('user_id')->paginate(50)->withQueryString(),
        ]);
    }

    public function dailyShow(Request $request, int $id)
    {
        $r = DailyReport::with('user:id,name,department,position')->where('company_id', $this->cid($request))
            ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->findOrFail($id);

        return view('pages.pondok.reports.daily-show', ['r' => $r,
            'riwayat' => DailyReport::where('company_id', $this->cid($request))->where('user_id', $r->user_id)->where('id', '!=', $r->id)
                ->orderByDesc('date')->limit(10)->get()]);
    }

    public function monthly(Request $request)
    {
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $semua = MonthlyReport::with(['user:id,name,department', 'approver:id,name'])->where('company_id', $this->cid($request))
            ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->where('year', $tahun)->where('month', $bulan)->where('status', '!=', 'draft')->get();

        return view('pages.pondok.reports.monthly', [
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'periode' => (MonthlyReport::MONTH_NAMES[$bulan] ?? $bulan) . ' ' . $tahun,
            'rows' => $semua->sortBy(fn ($r) => [$r->status === 'submitted' ? 0 : 1, $r->user?->name])->values(),
            'belum' => $this->santri($request)->whereNotIn('id', $semua->pluck('user_id')->all())->values(),
        ]);
    }

    private function bulanan(Request $request, int $id): MonthlyReport
    {
        return MonthlyReport::with(['user:id,name,department,position', 'approver:id,name'])->where('company_id', $this->cid($request))
            ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->findOrFail($id);
    }

    public function monthlyShow(Request $request, int $id)
    {
        return view('pages.pondok.reports.monthly-show', ['r' => $this->bulanan($request, $id)]);
    }

    public function monthlyApprove(Request $request, int $id)
    {
        $this->bulanan($request, $id);

        return $this->selesai($this->api($request, PesantrenMonthlyReportController::class, 'approve', ['id' => $id], ['score' => $request->input('score')]),
            route('pondok.web.reports.monthly.show', $id), 'Laporan disetujui.');
    }

    public function monthlyReject(Request $request, int $id)
    {
        $this->bulanan($request, $id);

        return $this->selesai($this->api($request, PesantrenMonthlyReportController::class, 'reject', ['id' => $id]),
            route('pondok.web.reports.monthly.show', $id), 'Laporan ditolak.');
    }

    public function kpi(Request $request)
    {
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);

        return view('pages.pondok.reports.kpi', [
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'periode' => (MonthlyReport::MONTH_NAMES[$bulan] ?? $bulan) . ' ' . $tahun,
            'rows' => PerformanceScore::with('user:id,name,department')->where('company_id', $this->cid($request))
                ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->where('year', $tahun)->where('month', $bulan)->orderByDesc('final_score')->get(),
        ]);
    }

    public function kpiGenerate(Request $request)
    {
        $request->query->set('bulan', (string) $request->input('bulan'));
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $request->replace(['month' => $bulan, 'year' => $tahun]);

        return $this->selesai($this->api($request, PesantrenPerformanceController::class, 'generate'),
            route('pondok.web.reports.kpi', ['bulan' => sprintf('%04d-%02d', $tahun, $bulan)]), 'Nilai dihitung.');
    }

    /** PDF laporan harian / bulanan / nilai memakai pembuat PDF yang sama dengan aplikasi HP ustadz. */
    public function pdf(Request $request, string $jenis)
    {
        // C2: PDF harian per rentang tanggal (?dari=&sampai=&santri=), memakai pembuat PDF API ustadz yang sama
        if ($jenis === 'harian' && ($request->filled('dari') || $request->filled('tanggal'))) {
            $rg = LaporanHarianRentang::rentang($request);
            $q = ['start_date' => $rg['dari']->toDateString(), 'end_date' => $rg['sampai']->toDateString()];
            $pilih = (int) $request->query('santri', 0);
            if ($pilih && $this->santri($request)->contains('id', $pilih)) {
                $q['user_id'] = $pilih;
            }
            $request->query->replace($q);

            return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenDailyReportController::class), 'export']));
        }
        [$tahun, $bulan] = PondokAttendanceController::bulanDari($request);
        $request->query->replace(['month' => $bulan, 'year' => $tahun]);
        $kelas = match ($jenis) {
            'harian' => PesantrenDailyReportController::class,
            'bulanan' => PesantrenMonthlyReportController::class,
            default => PesantrenPerformanceController::class,
        };

        return PondokAttendanceController::pdfAman(fn () => app()->call([app($kelas), 'export']));
    }
}
