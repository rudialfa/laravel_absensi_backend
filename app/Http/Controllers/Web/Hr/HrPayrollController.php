<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyPayrollComponentController;
use App\Http\Controllers\Api\HrCompany\HrCompanyPayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\HasilApi;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Loan;
use App\Models\PayrollComponent;
use App\Models\Payrool;
use App\Models\User;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * W3: payroll (gaji) dari web HR. Hitungan & status tetap lewat controller API yang sama dengan aplikasi HP.
 * Periode = satu bulan kalender. Gaji pokok diambil dari kolom gaji karyawan (diisi di halaman "Gaji pokok").
 * Cicilan pinjaman berjenis "potong gaji" DITAMPILKAN sebagai komponen potongan; pembayaran pinjamannya
 * tetap dicatat HR sendiri di menu Pinjaman (saldo pinjaman tidak berubah otomatis).
 */
class HrPayrollController extends Controller
{
    use PakaiApi;
    use HasilApi;

    public const STATUS = ['draft' => 'Draft', 'approved' => 'Disetujui', 'paid' => 'Dibayar'];

    public const PENANDA_CICILAN = 'Pinjaman #';

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    private function periode(?string $bulan): array
    {
        if (! $bulan || ! preg_match('/^(\d{4})-(\d{2})$/', $bulan, $m) || (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[1] < 2020 || (int) $m[1] > 2099) {
            $bulan = now()->format('Y-m');
        }
        $awal = Carbon::createFromFormat('Y-m-d', $bulan . '-01')->startOfDay();

        return [$awal, $awal->copy()->endOfMonth()->startOfDay(), $bulan];
    }

    private function query(Request $request, Carbon $awal, Carbon $akhir)
    {
        return Payrool::with('user:id,name,position,department,company_id,is_active')
            ->whereHas('user', fn ($q) => $q->where('company_id', $this->cid($request)))
            ->whereBetween('period_start', [$awal->toDateString(), $akhir->toDateString()]);
    }

    private function payroll(Request $request, int $id): Payrool
    {
        return Payrool::with('user')->whereHas('user', fn ($q) => $q->where('company_id', $this->cid($request)))->findOrFail($id);
    }

    /** Cicilan pinjaman "potong gaji" yang masih berjalan, ditambahkan sebagai komponen potongan (sekali per pinjaman). */
    private function tambahCicilan(Request $request, Payrool $p): int
    {
        if ($p->status !== 'draft') {
            return 0;
        }
        $ada = PayrollComponent::where('payroll_id', $p->id)->where('note', 'like', self::PENANDA_CICILAN . '%')->pluck('note')->all();
        $n = 0;
        $pinjaman = Loan::where('company_id', $this->cid($request))->where('user_id', $p->user_id)->where('status', 'active')
            ->where('payment_type', 'salary_deduction')->where('balance', '>', 0)->get();
        foreach ($pinjaman as $l) {
            $tanda = self::PENANDA_CICILAN . $l->id;
            if (collect($ada)->contains(fn ($x) => str_starts_with((string) $x, $tanda . ' '))) {
                continue;
            }
            $jumlah = round(min((float) $l->monthly_installment, (float) $l->balance), 2);
            if ($jumlah <= 0) {
                continue;
            }
            $h = $this->api($request, HrCompanyPayrollComponentController::class, 'store', ['payrollId' => $p->id], [
                'name' => 'Cicilan pinjaman', 'type' => 'deduction', 'amount' => $jumlah,
                'note' => $tanda . ' (sisa Rp ' . number_format((float) $l->balance, 0, ',', '.') . '). Catat pembayarannya di menu Pinjaman.',
            ]);
            $n += $h['ok'] ? 1 : 0;
        }

        return $n;
    }

    public function index(Request $request)
    {
        [$awal, $akhir, $bulan] = $this->periode($request->query('bulan'));
        $status = (string) $request->query('status', '');
        $semua = $this->query($request, $awal, $akhir)->get();
        $rows = $semua->when($status !== '', fn ($c) => $c->where('status', $status))->sortBy(fn ($p) => $p->user?->name)->values();
        $sudah = $semua->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        return view('pages.hr.payroll.index', [
            'bulan' => $bulan, 'awal' => $awal, 'akhir' => $akhir, 'status' => $status, 'rows' => $rows,
            'ringkas' => [
                'jumlah' => $semua->count(),
                'bersih' => (float) $semua->sum('net_pay'),
                'per_status' => collect(self::STATUS)->mapWithKeys(fn ($l, $k) => [$k => $semua->where('status', $k)->count()])->all(),
            ],
            'belum' => User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)
                ->whereNotIn('id', $sudah)->orderBy('name')->get(['id', 'name', 'salary']),
            'tanpaGaji' => User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('salary')->orWhere('salary', '<=', 0))->count(),
        ]);
    }

    /** Buat payroll semua karyawan aktif untuk satu bulan (lewat API generate yang sama dengan aplikasi). */
    public function generate(Request $request)
    {
        [$awal, $akhir, $bulan] = $this->periode($request->input('bulan'));
        $request->validate(['upah_lembur_per_jam' => ['nullable', 'numeric', 'min:0', 'max:100000000']], [], ['upah_lembur_per_jam' => 'upah lembur per jam']);
        $perMenit = round(((float) $request->input('upah_lembur_per_jam', 0)) / 60, 4);

        $hasil = $this->api($request, HrCompanyPayrollController::class, 'generate', [], [
            'period_start' => $awal->toDateString(), 'period_end' => $akhir->toDateString(), 'overtime_rate_per_minute' => $perMenit,
        ]);
        if (! $hasil['ok']) {
            return back()->with('error', $this->pesanApi($hasil, 'Payroll gagal dibuat.'));
        }

        $dibuat = collect($hasil['body']['generated'] ?? []);
        $nonaktif = 0;
        $cicilan = 0;
        foreach ($dibuat as $g) {
            $p = Payrool::with('user')->find((int) ($g['payroll_id'] ?? 0));
            if (! $p) {
                continue;
            }
            // API lama ikut membuat payroll untuk karyawan nonaktif; draft yang baru dibuat itu dihapus lagi.
            if (! $p->user || ! $p->user->is_active) {
                DB::transaction(function () use ($p) {
                    PayrollComponent::where('payroll_id', $p->id)->delete();
                    $p->delete();
                });
                $nonaktif++;

                continue;
            }
            $cicilan += (int) ($g['loan_installments'] ?? 0) + $this->tambahCicilan($request, $p); // C15: API sudah menambah cicilan
        }
        $lewat = count($hasil['body']['skipped'] ?? []);
        $pesan = 'Payroll ' . $awal->translatedFormat('F Y') . ': ' . ($dibuat->count() - $nonaktif) . ' dibuat'
            . ($lewat ? ", {$lewat} sudah ada sebelumnya" : '') . ($nonaktif ? ", {$nonaktif} karyawan nonaktif dilewati" : '')
            . ($cicilan ? ", {$cicilan} cicilan pinjaman ditampilkan sebagai potongan" : '') . '.';

        return redirect()->route('hr.payrolls.index', ['bulan' => $bulan])->with('success', $pesan);
    }

    public function store(Request $request)
    {
        [$awal, $akhir, $bulan] = $this->periode($request->input('bulan'));
        $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('company_id', $this->cid($request))->where('role', 'employee')],
            'bonus' => ['nullable', 'numeric', 'min:0'], 'overtime_pay' => ['nullable', 'numeric', 'min:0'],
        ], ['user_id.required' => 'Pilih karyawan.', 'user_id.exists' => 'Karyawan tidak ditemukan.']);
        $hasil = $this->api($request, HrCompanyPayrollController::class, 'store', [], [
            'user_id' => (int) $request->input('user_id'), 'period_start' => $awal->toDateString(), 'period_end' => $akhir->toDateString(),
            'bonus' => (float) $request->input('bonus', 0), 'overtime_pay' => (float) $request->input('overtime_pay', 0),
        ]);
        $id = (int) ($hasil['body']['data']['id'] ?? 0);
        if ($hasil['ok'] && $id && ($p = Payrool::find($id))) {
            $this->tambahCicilan($request, $p);
        }

        return $this->selesaiApi($hasil, $id ? route('hr.payrolls.show', $id) : route('hr.payrolls.index', ['bulan' => $bulan]), 'Payroll dibuat.');
    }

    public function show(Request $request, int $id)
    {
        $p = $this->payroll($request, $id);
        $komponen = PayrollComponent::where('payroll_id', $p->id)->orderBy('type')->orderBy('name')->get();

        return view('pages.hr.payroll.show', [
            'p' => $p, 'tambahan' => $komponen->where('type', 'addition')->values(), 'potongan' => $komponen->where('type', 'deduction')->values(),
            'pinjamanAktif' => Loan::where('company_id', $this->cid($request))->where('user_id', $p->user_id)->where('status', 'active')->get(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->payroll($request, $id);
        $request->validate(['bonus' => ['required', 'numeric', 'min:0'], 'overtime_pay' => ['required', 'numeric', 'min:0']], [], ['overtime_pay' => 'upah lembur']);

        return $this->selesaiApi($this->api($request, HrCompanyPayrollController::class, 'update', ['id' => $id], [
            'bonus' => (float) $request->input('bonus'), 'overtime_pay' => (float) $request->input('overtime_pay'),
        ]), route('hr.payrolls.show', $id), 'Payroll disimpan.');
    }

    public function componentStore(Request $request, int $id)
    {
        $this->payroll($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyPayrollComponentController::class, 'store', ['payrollId' => $id], [
            'name' => $this->pilihan($request, 'name'), 'type' => $this->pilihan($request, 'type'),
            'amount' => $request->input('amount'), 'note' => $this->pilihan($request, 'note'),
        ]), route('hr.payrolls.show', $id), 'Komponen ditambahkan.');
    }

    public function componentDestroy(Request $request, int $id, int $componentId)
    {
        $this->payroll($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyPayrollComponentController::class, 'destroy', ['payrollId' => $id, 'componentId' => $componentId]),
            route('hr.payrolls.show', $id), 'Komponen dihapus.');
    }

    public function approve(Request $request, int $id)
    {
        $this->payroll($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyPayrollController::class, 'approve', ['id' => $id]), route('hr.payrolls.show', $id), 'Payroll disetujui.');
    }

    public function paid(Request $request, int $id)
    {
        $this->payroll($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyPayrollController::class, 'markAsPaid', ['id' => $id]), route('hr.payrolls.show', $id), 'Payroll ditandai dibayar.');
    }

    public function destroy(Request $request, int $id)
    {
        $p = $this->payroll($request, $id);
        if ($p->status !== 'draft') {
            return back()->with('error', 'Hanya payroll berstatus Draft yang bisa dihapus.');
        }
        $bulan = Carbon::parse($p->period_start)->format('Y-m');
        try {
            $hasil = DB::transaction(function () use ($request, $p, $id) {
                PayrollComponent::where('payroll_id', $p->id)->delete();
                $h = $this->api($request, HrCompanyPayrollController::class, 'destroy', ['id' => $id]);
                if (! $h['ok']) {
                    throw new \RuntimeException($this->pesanApi($h, 'Payroll gagal dihapus.'));
                }

                return $h;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hr.payrolls.index', ['bulan' => $bulan])->with('success', (string) ($hasil['body']['message'] ?? 'Payroll dihapus.'));
    }

    /** Slip gaji siap cetak (data dari API slip yang sama dengan aplikasi). */
    public function slip(Request $request, int $id)
    {
        $p = $this->payroll($request, $id);
        $hasil = $this->api($request, HrCompanyPayrollController::class, 'slip', ['id' => $id]);
        abort_unless($hasil['ok'], 404);

        return view('pages.hr.payroll.slip', ['p' => $p, 'd' => $hasil['body']['data'] ?? [], 'company' => $request->user()->company]);
    }

    public function export(Request $request)
    {
        [$awal, $akhir, $bulan] = $this->periode($request->query('bulan'));
        $rows = $this->query($request, $awal, $akhir)->get()->sortBy(fn ($p) => $p->user?->name);

        return \App\Support\Pdf\PdfTabel::unduh('payroll-' . $bulan, 'Payroll ' . $bulan,
            ['Nama', 'Jabatan', 'Departemen', 'Gaji pokok', 'Upah lembur', 'Bonus', 'Tunjangan', 'Potongan', 'Gaji bersih', 'Status'],
            $rows->map(fn ($p) => [$p->user?->name, $p->user?->position, $p->user?->department, (float) $p->base_salary, (float) $p->overtime_pay,
                (float) $p->bonus, (float) $p->allowance, (float) $p->deductions, (float) $p->net_pay, self::STATUS[$p->status] ?? $p->status]));
    }

    // ---------------------------------------------------------------- GAJI POKOK

    public function salaries(Request $request)
    {
        return view('pages.hr.payroll.salaries', [
            'rows' => User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)
                ->orderBy('department')->orderBy('name')->get(['id', 'name', 'position', 'department', 'salary']),
        ]);
    }

    /** Gaji pokok dipakai payroll BERIKUTNYA; payroll yang sudah dibuat tidak berubah. */
    public function salariesUpdate(Request $request)
    {
        $request->validate(['gaji' => ['required', 'array'], 'gaji.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999']],
            ['gaji.*.numeric' => 'Gaji pokok harus angka.', 'gaji.*.max' => 'Gaji pokok terlalu besar.']);
        $ids = User::where('company_id', $this->cid($request))->where('role', 'employee')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $n = 0;
        foreach ((array) $request->input('gaji') as $uid => $nilai) {
            if (! in_array((int) $uid, $ids, true) || $nilai === null || $nilai === '') {
                continue;
            }
            $u = User::find((int) $uid);
            $baru = round((float) $nilai, 2);
            if ($u && round((float) $u->salary, 2) !== $baru) {
                $u->forceFill(['salary' => $baru])->save();
                $n++;
            }
        }

        return redirect()->route('hr.payrolls.salaries')->with('success', $n ? "Gaji pokok {$n} karyawan disimpan. Berlaku untuk payroll yang dibuat berikutnya." : 'Tidak ada perubahan.');
    }
}
