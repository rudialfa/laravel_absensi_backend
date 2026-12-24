<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyMonthlyReportController;
use App\Http\Controllers\Api\HrCompany\HrCompanyPerformanceScoreController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\HasilApi;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Attendance;
use App\Models\DailyReport;
use App\Models\MonthlyReport;
use App\Models\PerformanceScore;
use App\Models\User;
use App\Support\Web\LaporanHarianRentang;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * W3b: laporan kerja karyawan di web HR.
 *   Harian  : target pagi & capaian sore yang diisi karyawan di aplikasi (HR hanya melihat).
 *   Bulanan : laporan bulanan karyawan; HR menyetujui dengan nilai 0-100 atau menolak dengan alasan (lewat API yang sama).
 *   KPI     : skor kinerja bulanan dari capaian laporan harian (dihitung lewat API generate yang sama).
 */
class HrReportController extends Controller
{
    use PakaiApi;
    use HasilApi;

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function tanggal(?string $s): Carbon
    {
        try {
            $t = $s ? Carbon::createFromFormat('Y-m-d', $s)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            $t = Carbon::today();
        }

        return $t->gt(Carbon::today()) ? Carbon::today() : $t;
    }

    /** @return array{0: int, 1: int, 2: string} */
    private function bulan(?string $s): array
    {
        if ($s && preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2020 && (int) $m[1] <= 2099) {
            return [(int) $m[1], (int) $m[2], $s];
        }

        return [(int) now()->year, (int) now()->month, now()->format('Y-m')];
    }

    // ---------------------------------------------------------------- HARIAN

    /** C2: laporan harian satu tanggal (seperti dulu) atau rentang tanggal (?dari=&sampai=), saring karyawan & status. */
    public function index(Request $request)
    {
        $cid = $this->cid($request);
        $rg = LaporanHarianRentang::rentang($request);
        $status = LaporanHarianRentang::status($request);
        $karyawan = User::where('company_id', $cid)->where('role', 'employee')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'position', 'department']);
        $pilih = (int) $request->query('karyawan', 0);
        $pilih = $karyawan->contains('id', $pilih) ? $pilih : 0;
        $dasar = ['rg' => $rg, 'tgl' => $rg['dari'], 'status' => $status, 'pilih' => $pilih, 'orangList' => $karyawan];

        if ($rg['satu'] && ! $pilih && $status === '') {
            $tgl = $rg['dari'];
            $lap = DailyReport::where('company_id', $cid)->whereDate('date', $tgl->toDateString())
                ->whereIn('user_id', $karyawan->pluck('id'))->get()->keyBy('user_id');

            return view('pages.hr.reports.daily', $dasar + [
                'mode' => 'hari', 'rows' => $karyawan->map(fn ($u) => ['user' => $u, 'r' => $lap->get($u->id)]),
                'ringkas' => [
                    'total' => $karyawan->count(), 'pagi' => $lap->count(), 'sore' => $lap->whereNotNull('achievement')->count(),
                    'tercapai' => $lap->whereNotNull('achievement')->where('is_achieved', true)->count(),
                ],
            ]);
        }

        $orang = $pilih ? $karyawan->where('id', $pilih)->values() : $karyawan;

        return view('pages.hr.reports.daily', $dasar + [
            'mode' => 'rentang',
            'ringkasan' => LaporanHarianRentang::ringkas($cid, $orang, $rg['dari'], $rg['sampai'], $rg['hari']),
            'laporan' => LaporanHarianRentang::query($cid, $orang->pluck('id'), $rg['dari'], $rg['sampai'], $status)
                ->with('user:id,name,department')->orderByDesc('date')->orderBy('user_id')->paginate(50)->withQueryString(),
        ]);
    }

    public function dailyShow(Request $request, int $id)
    {
        $r = DailyReport::with('user:id,name,position,department')->where('company_id', $this->cid($request))->findOrFail($id);

        return view('pages.hr.reports.daily-show', [
            'r' => $r->toApiArray(),
            'absen' => Attendance::where('company_id', $this->cid($request))->where('user_id', $r->user_id)->whereDate('date', $r->date)->first(),
            'riwayat' => DailyReport::where('company_id', $this->cid($request))->where('user_id', $r->user_id)->where('id', '!=', $r->id)
                ->orderByDesc('date')->limit(10)->get()->map(fn ($x) => $x->toApiArray()),
        ]);
    }

    /** C2: unduh per rentang (?dari=&sampai=&karyawan=&status=); alamat lama ?bulan=YYYY-MM tetap jalan. */
    public function dailyExport(Request $request)
    {
        $cid = $this->cid($request);
        if ($request->filled('bulan') && ! $request->filled('dari') && ! $request->filled('tanggal')) {
            [$tahun, $bulan, $label] = $this->bulan($request->query('bulan'));
            $dari = Carbon::create($tahun, $bulan, 1)->startOfDay();
            $sampai = $dari->copy()->endOfMonth()->startOfDay();
        } else {
            $rg = LaporanHarianRentang::rentang($request);
            [$dari, $sampai] = [$rg['dari'], $rg['sampai']];
            $label = $dari->toDateString() . ($rg['satu'] ? '' : '_sd_' . $sampai->toDateString());
        }
        $status = LaporanHarianRentang::status($request);
        $pilih = (int) $request->query('karyawan', 0);
        $rows = DailyReport::with('user:id,name,department')->where('company_id', $cid)
            ->whereBetween('date', [$dari->toDateString(), $sampai->toDateString()])
            ->when($pilih > 0, fn ($q) => $q->where('user_id', $pilih))
            ->when($status === 'tercapai', fn ($q) => $q->whereNotNull('achievement')->where('is_achieved', true))
            ->when($status === 'tidak', fn ($q) => $q->whereNotNull('achievement')->where('is_achieved', false))
            ->when($status === 'sore', fn ($q) => $q->whereNull('achievement'))
            ->orderBy('date')->orderBy('user_id')->get();

        return \App\Support\Pdf\PdfTabel::unduh('laporan-harian-' . $label, 'Harian ' . substr($label, 0, 20),
            ['Tanggal', 'Nama', 'Departemen', 'Target', 'Capaian', 'Status', 'Alasan tidak tercapai'],
            $rows->map(fn ($r) => [$r->date?->format('Y-m-d'), $r->user?->name, $r->user?->department, $r->target, $r->achievement,
                $r->achievement === null ? 'Belum diisi sore' : ($r->is_achieved ? 'Tercapai' : 'Tidak tercapai'), $r->reason_not_achieved]));
    }

    // ---------------------------------------------------------------- BULANAN

    public function monthly(Request $request)
    {
        [$tahun, $bulan, $label] = $this->bulan($request->query('bulan'));
        $status = (string) $request->query('status', '');
        $semua = MonthlyReport::with(['user:id,name,position,department', 'approver:id,name'])->where('company_id', $this->cid($request))
            ->where('year', $tahun)->where('month', $bulan)->where('status', '!=', 'draft')->get();
        $kirim = $semua->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        return view('pages.hr.reports.monthly', [
            'bulan' => $label, 'periode' => (MonthlyReport::MONTH_NAMES[$bulan] ?? $bulan) . ' ' . $tahun, 'status' => $status,
            'rows' => $semua->when($status !== '', fn ($c) => $c->where('status', $status))
                ->sortBy(fn ($r) => [$r->status === 'submitted' ? 0 : 1, $r->user?->name])->values(),
            'jumlah' => $semua->countBy('status')->all(),
            'belum' => User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)
                ->whereNotIn('id', $kirim)->orderBy('name')->get(['id', 'name', 'department']),
            'rata' => round((float) ($semua->where('status', 'approved')->avg('score') ?? 0), 1),
        ]);
    }

    public function monthlyShow(Request $request, int $id)
    {
        $hasil = $this->api($request, HrCompanyMonthlyReportController::class, 'show', ['id' => $id]);
        abort_unless($hasil['ok'], $hasil['code'] === 403 ? 403 : 404);

        return view('pages.hr.reports.monthly-show', ['r' => $hasil['body']['data'] ?? []]);
    }

    public function monthlyApprove(Request $request, int $id)
    {
        MonthlyReport::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesaiApi($this->api($request, HrCompanyMonthlyReportController::class, 'approve', ['id' => $id], [
            'score' => $request->input('score'), 'note' => $this->pilihan($request, 'note'),
        ]), route('hr.reports.monthly.show', $id), 'Laporan disetujui.');
    }

    public function monthlyReject(Request $request, int $id)
    {
        MonthlyReport::where('company_id', $this->cid($request))->findOrFail($id);

        return $this->selesaiApi($this->api($request, HrCompanyMonthlyReportController::class, 'reject', ['id' => $id], [
            'note' => $this->pilihan($request, 'note'),
        ]), route('hr.reports.monthly.show', $id), 'Laporan ditolak.');
    }

    public function monthlyExport(Request $request)
    {
        [$tahun, $bulan, $label] = $this->bulan($request->query('bulan'));
        $rows = MonthlyReport::with(['user:id,name,department', 'approver:id,name'])->where('company_id', $this->cid($request))
            ->where('year', $tahun)->where('month', $bulan)->where('status', '!=', 'draft')->get()->sortBy(fn ($r) => $r->user?->name);

        return \App\Support\Pdf\PdfTabel::unduh('laporan-bulanan-' . $label, 'Bulanan ' . $label,
            ['Nama', 'Departemen', 'Target', 'Capaian', 'Kendala', 'Solusi', 'Status', 'Nilai', 'Catatan HR', 'Dinilai oleh'],
            $rows->map(fn ($r) => [$r->user?->name, $r->user?->department, $r->target, $r->achievement, $r->problem, $r->solution,
                $r->status_label, $r->status === 'approved' ? (float) $r->score : null, $r->approval_note, $r->approver?->name]));
    }

    // ---------------------------------------------------------------- KPI

    public function kpi(Request $request)
    {
        [$tahun, $bulan, $label] = $this->bulan($request->query('bulan'));
        $rows = PerformanceScore::with('user:id,name,position,department')->where('company_id', $this->cid($request))
            ->where('year', $tahun)->where('month', $bulan)->orderByDesc('final_score')->get();

        return view('pages.hr.reports.kpi', [
            'bulan' => $label, 'periode' => (MonthlyReport::MONTH_NAMES[$bulan] ?? $bulan) . ' ' . $tahun, 'rows' => $rows,
            'nilaiBulanan' => MonthlyReport::where('company_id', $this->cid($request))->where('year', $tahun)->where('month', $bulan)
                ->where('status', 'approved')->pluck('score', 'user_id'),
        ]);
    }

    public function kpiGenerate(Request $request)
    {
        [$tahun, $bulan, $label] = $this->bulan($request->input('bulan'));
        $hasil = $this->api($request, HrCompanyPerformanceScoreController::class, 'generate', [], ['month' => $bulan, 'year' => $tahun, 'user_id' => null]);

        return $this->selesaiApi($hasil, route('hr.reports.kpi', ['bulan' => $label]), 'KPI dihitung.');
    }

    public function kpiExport(Request $request)
    {
        [$tahun, $bulan, $label] = $this->bulan($request->query('bulan'));
        $rows = PerformanceScore::with('user:id,name,department')->where('company_id', $this->cid($request))
            ->where('year', $tahun)->where('month', $bulan)->orderByDesc('final_score')->get();

        return \App\Support\Pdf\PdfTabel::unduh('kpi-' . $label, 'KPI ' . $label,
            ['Peringkat', 'Nama', 'Departemen', 'Target harian', 'Tercapai', 'Persen tercapai', 'Skor akhir'],
            $rows->values()->map(fn ($s, $i) => [$i + 1, $s->user?->name, $s->user?->department, (int) $s->total_targets, (int) $s->targets_achieved,
                (float) $s->achievement_rate, (float) $s->final_score]));
    }
}
