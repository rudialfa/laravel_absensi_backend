<?php

namespace App\Http\Controllers\Api\Payment;

use App\Http\Controllers\Controller;
use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Services\InvoiceService;
use App\Services\QrisPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pembayaran langganan lewat QRIS (tahap S8b). Endpoint VA yang lama tidak diubah.
 *
 *   POST /api/v1/subscriptions/select-qris   {plan_slug, discount_code?}      pilih paket -> invoice -> kode QR
 *   POST /api/v1/subscriptions/qris          {invoice_number?, baru?}        bayar invoice pending dengan QRIS (ganti dari VA)
 *   POST /api/v1/subscriptions/check-qris    {invoice_number?}               cek status pembayaran QRIS ke Midtrans
 */
class SubscriptionQrisController extends Controller
{
    public function __construct(
        private InvoiceService $invoiceService,
        private QrisPaymentService $qris,
    ) {}

    // ============================================================
    // POST /api/v1/subscriptions/select-qris
    // ============================================================
    public function select(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_slug'     => 'required|string|max:255',
            'discount_code' => 'nullable|string|max:50',
        ]);

        $user = $request->user();
        if ($tolak = $this->tolakBukanBilling($user)) {
            return $tolak;
        }

        $company = $user->company;
        if (!$company) {
            return $this->gagal('Akun tidak terhubung ke perusahaan.', 422);
        }

        $plan = SubscriptionPlan::where('slug', $data['plan_slug'])
            ->where('is_active', true)
            ->where('is_free', false)
            ->where(fn ($q) => $q->whereNull('company_type')->orWhere('company_type', $company->type))
            ->first();

        if (!$plan) {
            return $this->gagal('Paket tidak ditemukan atau tidak tersedia untuk lembaga Anda.', 404);
        }

        // Sama dengan VA (S8a): paket sekolah tidak boleh lebih kecil dari jumlah siswa aktif
        if ($company->type === 'school' && $plan->max_students !== null) {
            $aktif = app(\App\Services\School\SchoolQuota::class)->jumlahSiswaAktif((int) $company->id);
            if ($aktif > (int) $plan->max_students) {
                return $this->gagal("Paket {$plan->name} hanya untuk maksimal {$plan->max_students} siswa aktif, sedangkan siswa aktif sekarang {$aktif}. Pilih paket yang lebih besar.", 422);
            }
        }

        try {
            // Invoice & kode QR dibuat bersama: bila Midtrans gagal, invoice (dan pemakaian voucher) ikut dibatalkan.
            [$invoice, $qris] = DB::transaction(function () use ($company, $plan, $data) {
                $invoice = $this->invoiceService->create($company, $plan, $data['discount_code'] ?? null);

                return [$invoice, $this->qris->buat($invoice)];
            });
        } catch (\Exception $e) {
            return $this->gagal($e->getMessage(), 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Invoice berhasil dibuat. Silakan pindai kode QRIS untuk membayar.',
            'data'    => [
                'invoice'    => $this->ringkasInvoice($invoice->fresh('plan')),
                'qris'       => $this->qris->ringkas($qris),
                'how_to_pay' => QrisPaymentService::caraBayar(),
            ],
        ], 201);
    }

    // ============================================================
    // POST /api/v1/subscriptions/qris
    // ============================================================
    public function pay(Request $request): JsonResponse
    {
        $data = $request->validate([
            'invoice_number' => 'nullable|string|max:30',
            'baru'           => 'nullable|boolean',
        ]);

        $user = $request->user();
        if ($tolak = $this->tolakBukanBilling($user)) {
            return $tolak;
        }

        $company = $user->company;
        if (!$company) {
            return $this->gagal('Akun tidak terhubung ke perusahaan.', 422);
        }

        $invoice = !empty($data['invoice_number'])
            ? SubscriptionInvoice::where('company_id', $company->id)->where('invoice_number', $data['invoice_number'])->first()
            : $this->invoiceService->getPendingInvoice($company);

        if (!$invoice) {
            return $this->gagal('Tidak ada invoice yang menunggu pembayaran.', 404);
        }

        if (!$invoice->isPending()) {
            return $this->gagal("Invoice {$invoice->invoice_number} sudah tidak menunggu pembayaran (status: {$invoice->status}).", 422);
        }

        // Kode QR yang masih berlaku dipakai lagi, kecuali diminta yang baru.
        if (!$request->boolean('baru') && ($aktif = $this->qris->ringkasAktif($invoice))) {
            return response()->json([
                'success' => true,
                'message' => 'Kode QRIS masih berlaku.',
                'data'    => [
                    'invoice'    => $this->ringkasInvoice($invoice->loadMissing('plan')),
                    'qris'       => $aktif,
                    'how_to_pay' => QrisPaymentService::caraBayar(),
                ],
            ]);
        }

        try {
            $qris = $this->qris->buat($invoice);
        } catch (\Exception $e) {
            return $this->gagal($e->getMessage(), 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode QRIS berhasil dibuat. Silakan pindai untuk membayar.',
            'data'    => [
                'invoice'    => $this->ringkasInvoice($invoice->fresh('plan')),
                'qris'       => $this->qris->ringkas($qris),
                'how_to_pay' => QrisPaymentService::caraBayar(),
            ],
        ], 201);
    }

    // ============================================================
    // POST /api/v1/subscriptions/check-qris
    // ============================================================
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'invoice_number' => 'nullable|string|max:30',
        ]);

        $user = $request->user();
        if ($tolak = $this->tolakBukanBilling($user)) {
            return $tolak;
        }

        $company = $user->company;
        if (!$company) {
            return $this->gagal('Akun tidak terhubung ke perusahaan.', 422);
        }

        $query = QrisPayment::where('company_id', $company->id);
        if (!empty($data['invoice_number'])) {
            $invoiceId = SubscriptionInvoice::where('company_id', $company->id)->where('invoice_number', $data['invoice_number'])->value('id');
            $query->where('invoice_id', $invoiceId ?? 0);
        }

        $qris = $query->latest('id')->first();
        if (!$qris) {
            return $this->gagal('Tidak ada transaksi QRIS.', 404);
        }

        $qris = $this->qris->cekStatus($qris);

        return response()->json([
            'success' => true,
            'data'    => [
                'status'         => $qris->status,
                'invoice_number' => $qris->invoice?->invoice_number,
                'invoice_status' => $qris->invoice?->status,
                'qris'           => $this->qris->ringkas($qris),
            ],
        ]);
    }

    // ============================================================
    // PRIVATE HELPERS
    // ============================================================

    private function tolakBukanBilling($user): ?JsonResponse
    {
        if ($user && $user->isBillingManager()) {
            return null;
        }

        return $this->gagal('Hanya penanggung jawab billing yang dapat melakukan pembayaran langganan. Silakan hubungi admin lembaga Anda.', 403);
    }

    private function gagal(string $pesan, int $kode): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $pesan], $kode);
    }

    private function ringkasInvoice(SubscriptionInvoice $invoice): array
    {
        return [
            'invoice_number'  => $invoice->invoice_number,
            'plan_name'       => $invoice->plan->name ?? '-',
            'subtotal'        => (float) $invoice->subtotal,
            'discount_amount' => (float) $invoice->discount_amount,
            'total_amount'    => (float) $invoice->total_amount,
            'status'          => $invoice->status,
            'due_at'          => $invoice->due_at?->toIso8601String(),
        ];
    }
}
