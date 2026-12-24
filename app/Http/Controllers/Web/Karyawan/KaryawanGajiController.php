<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeLoanController;
use App\Http\Controllers\Api\Employee\EmployeePayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\HrLoanController;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\Loan;
use App\Models\PayrollComponent;
use Illuminate\Http\Request;

/** C9: slip gaji & pinjaman karyawan di web — lewat API karyawan yang sama dengan aplikasi HP. */
class KaryawanGajiController extends Controller
{
    use PanggilApi;

    public const STATUS_GAJI = ['draft' => 'Draft (belum final)', 'approved' => 'Disetujui', 'paid' => 'Dibayar'];

    // ---------------- SLIP GAJI ----------------
    public function slip(Request $request)
    {
        $pg = $this->api(EmployeePayrollController::class, 'index', ['page' => max(1, (int) $request->query('page', 1))])['body']['data'] ?? [];

        return view('pages.karyawan.c9.slip', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg)]);
    }

    public function slipShow(Request $request, int $id)
    {
        $h = $this->api(EmployeePayrollController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);
        $p = $h['body']['data'] ?? [];
        $komponen = PayrollComponent::where('payroll_id', (int) ($p['id'] ?? 0))->orderBy('type')->orderBy('name')->get();

        return view('pages.karyawan.c9.slip-show', ['p' => $p, 'u' => $request->user(), 'company' => $request->user()->company,
            'tambahan' => $komponen->where('type', 'addition')->values(), 'potongan' => $komponen->where('type', 'deduction')->values()]);
    }

    // ---------------- PINJAMAN ----------------
    private function pesan(array $h, string $bawaan): string
    {
        $e = $h['body']['errors'] ?? null;
        if (is_array($e) && $e) {
            $pertama = reset($e);

            return (string) (is_array($pertama) ? reset($pertama) : $pertama);
        }

        return (string) ($h['body']['message'] ?? $bawaan);
    }

    public function pinjaman()
    {
        $isi = $this->api(EmployeeLoanController::class, 'index')['body']['data'] ?? [];
        $aktif = $this->api(EmployeeLoanController::class, 'active')['body']['data'] ?? null;

        return view('pages.karyawan.c9.pinjaman', ['isi' => $isi, 'aktif' => $aktif,
            'keperluan' => HrLoanController::KEPERLUAN, 'cara' => HrLoanController::CARA, 'status' => HrLoanController::STATUS]);
    }

    public function pinjamanStore(Request $request)
    {
        $d = $this->isi($request->only(['amount', 'installments', 'purpose_category', 'purpose_note', 'payment_type', 'payment_date_of_month']));
        if (($d['payment_type'] ?? '') !== 'scheduled_date') {
            unset($d['payment_date_of_month']);
        }
        $h = $this->api(EmployeeLoanController::class, 'store', $d);

        return $h['ok'] ? redirect()->route('karyawan.pinjaman')->with('success', (string) ($h['body']['message'] ?? 'Pinjaman diajukan.'))
            : redirect()->route('karyawan.pinjaman')->withInput()->with('error', $this->pesan($h, 'Pinjaman gagal diajukan.'));
    }

    public function pinjamanShow(int $id)
    {
        $h = $this->api(EmployeeLoanController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.karyawan.c9.pinjaman-show', ['d' => $h['body']['data'] ?? [],
            'keperluan' => HrLoanController::KEPERLUAN, 'cara' => HrLoanController::CARA, 'status' => HrLoanController::STATUS]);
    }

    public function pinjamanCancel(Request $request, int $id)
    {
        $l = Loan::where('user_id', $request->user()->id)->where('company_id', $request->user()->company_id)->findOrFail($id);
        if ($l->status !== 'pending') {
            return redirect()->route('karyawan.pinjaman.show', $id)->with('error', 'Pinjaman yang sudah diproses HR tidak bisa dibatalkan.');
        }
        $h = $this->api(EmployeeLoanController::class, 'cancel', $this->isi(['reason' => $request->input('reason')]), ['id' => $id]);

        return redirect()->route('karyawan.pinjaman.show', $id)->with($h['ok'] ? 'success' : 'error', $h['ok'] ? 'Pengajuan pinjaman dibatalkan.' : $this->pesan($h, 'Gagal dibatalkan.'));
    }
}
