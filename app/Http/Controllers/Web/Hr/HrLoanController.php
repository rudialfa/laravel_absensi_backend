<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyLoanController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\HasilApi;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\User;
use App\Support\Web\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** W3: pinjaman karyawan (web HR): buat, setujui/tolak/batalkan, catat & hapus pembayaran. Lewat controller API yang sama dengan aplikasi HP. */
class HrLoanController extends Controller
{
    use PakaiApi;
    use HasilApi;

    public const STATUS = ['pending' => 'Menunggu', 'active' => 'Berjalan', 'paid' => 'Lunas', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan'];

    public const KEPERLUAN = ['education' => 'Pendidikan', 'health' => 'Kesehatan', 'emergency' => 'Darurat', 'renovation' => 'Renovasi',
        'business' => 'Usaha', 'other' => 'Lainnya'];

    public const CARA = ['salary_deduction' => 'Potong gaji', 'scheduled_date' => 'Bayar tiap tanggal', 'lump_sum' => 'Sekali lunas'];

    private function cid(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function pinjaman(Request $request, int $id): Loan
    {
        return Loan::with(['user:id,name,position,department,salary', 'approvedBy:id,name'])->where('company_id', $this->cid($request))->findOrFail($id);
    }

    private function cari(Request $request)
    {
        $status = (string) $request->query('status', '');

        return Loan::with(['user:id,name,position,department'])->where('company_id', $this->cid($request))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', (int) $request->query('user_id')))
            ->orderByRaw("status = 'pending' DESC")->orderByDesc('created_at');
    }

    public function index(Request $request)
    {
        $cid = $this->cid($request);
        $semua = Loan::where('company_id', $cid);

        return view('pages.hr.loans.index', [
            'rows' => $this->cari($request)->paginate(20)->withQueryString(),
            'status' => (string) $request->query('status', ''),
            'jumlah' => (clone $semua)->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status')->all(),
            'sisa' => (float) (clone $semua)->where('status', 'active')->sum('balance'),
            'karyawan' => User::where('company_id', $cid)->where('role', 'employee')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request)
    {
        return view('pages.hr.loans.form', [
            'karyawan' => User::where('company_id', $this->cid($request))->where('role', 'employee')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department']),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('company_id', $this->cid($request))->where('role', 'employee')]],
            ['user_id.required' => 'Pilih karyawan.', 'user_id.exists' => 'Karyawan tidak ditemukan.']);
        $cara = (string) $request->input('payment_type');
        $hasil = $this->api($request, HrCompanyLoanController::class, 'store', [], [
            'user_id' => (int) $request->input('user_id'), 'amount' => $request->input('amount'),
            'installments' => $cara === 'lump_sum' ? 1 : $request->input('installments'),
            'purpose_category' => $this->pilihan($request, 'purpose_category'), 'purpose_note' => $this->pilihan($request, 'purpose_note'),
            'payment_type' => $cara, 'payment_date_of_month' => $cara === 'scheduled_date' ? $request->input('payment_date_of_month') : null,
            'monthly_installment' => $this->pilihan($request, 'monthly_installment'), 'approval_note' => $this->pilihan($request, 'approval_note'),
            'attachment' => null,
        ]);
        $id = (int) ($hasil['body']['data']['id'] ?? 0);

        return $this->selesaiApi($hasil, $id ? route('hr.loans.show', $id) : route('hr.loans.index'), 'Pinjaman dibuat dan langsung berjalan.');
    }

    public function show(Request $request, int $id)
    {
        $l = $this->pinjaman($request, $id);
        $bayar = LoanPayment::with('recordedBy:id,name')->where('loan_id', $l->id)->orderByDesc('payment_date')->orderByDesc('id')->get();

        return view('pages.hr.loans.show', [
            'l' => $l, 'bayar' => $bayar,
            'progres' => (float) $l->amount > 0 ? round(((float) $l->amount - (float) $l->balance) / (float) $l->amount * 100, 1) : 0,
        ]);
    }

    public function approve(Request $request, int $id)
    {
        $this->pinjaman($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyLoanController::class, 'approve', ['id' => $id], [
            'monthly_installment' => $this->pilihan($request, 'monthly_installment'), 'approval_note' => $this->pilihan($request, 'approval_note'),
        ]), route('hr.loans.show', $id), 'Pinjaman disetujui.');
    }

    public function reject(Request $request, int $id)
    {
        $this->pinjaman($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyLoanController::class, 'reject', ['id' => $id], [
            'approval_note' => $this->pilihan($request, 'approval_note'),
        ]), route('hr.loans.show', $id), 'Pinjaman ditolak.');
    }

    public function cancel(Request $request, int $id)
    {
        $this->pinjaman($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyLoanController::class, 'cancel', ['id' => $id], [
            'approval_note' => $this->pilihan($request, 'approval_note'),
        ]), route('hr.loans.show', $id), 'Pinjaman dibatalkan.');
    }

    public function pay(Request $request, int $id)
    {
        $this->pinjaman($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyLoanController::class, 'recordPayment', ['id' => $id], [
            'amount_paid' => $request->input('amount_paid'), 'payment_date' => $this->pilihan($request, 'payment_date'),
            'method' => $request->input('method') === 'lump_sum' ? 'lump_sum' : 'manual', 'note' => $this->pilihan($request, 'note'),
        ]), route('hr.loans.show', $id), 'Pembayaran dicatat.');
    }

    public function paymentDestroy(Request $request, int $id, int $paymentId)
    {
        $this->pinjaman($request, $id);

        return $this->selesaiApi($this->api($request, HrCompanyLoanController::class, 'deletePayment', ['id' => $id, 'paymentId' => $paymentId]),
            route('hr.loans.show', $id), 'Pembayaran dihapus, sisa pinjaman dikembalikan.');
    }

    public function export(Request $request)
    {
        return \App\Support\Pdf\PdfTabel::unduh('pinjaman-' . now()->format('Y-m-d'), 'Pinjaman',
            ['Nama', 'Departemen', 'Jumlah pinjaman', 'Sisa', 'Cicilan/bulan', 'Tenor (bulan)', 'Keperluan', 'Cara bayar', 'Status', 'Tanggal dibuat'],
            $this->cari($request)->get()->map(fn ($l) => [$l->user?->name, $l->user?->department, (float) $l->amount, (float) $l->balance,
                (float) $l->monthly_installment, (int) $l->installments, self::KEPERLUAN[$l->purpose_category] ?? $l->purpose_category,
                self::CARA[$l->payment_type] ?? $l->payment_type, self::STATUS[$l->status] ?? $l->status, optional($l->created_at)->format('Y-m-d')]));
    }
}
