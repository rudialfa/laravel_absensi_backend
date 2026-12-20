<?php

namespace App\Modules\NameCard\Http\Controllers;

use App\Models\Company;
use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\VaPayment;
use App\Modules\NameCard\Models\CardPackage;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\TemplateAccess;
use App\Services\QrisPaymentService;
use App\Services\VaPaymentService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Beli paket kartu nama (khusus HR perusahaan). Sekali bayar, berlaku selamanya.
 * Pembayaran memakai VA / QRIS Midtrans yang sama dengan langganan.
 */
class NameCardPurchaseController
{
    public const BANKS = ['bca' => 'BCA', 'bni' => 'BNI', 'bri' => 'BRI', 'mandiri' => 'Mandiri', 'cimb' => 'CIMB Niaga'];

    public function __construct(private TemplateAccess $access, private NameCardBilling $billing) {}

    public function packages(Request $request)
    {
        $companyId = $this->companyId($request);

        return view('namecard::packages', [
            'package' => $this->access->packageOf($companyId),
            'owned' => CardPackage::where('company_id', $companyId)->first(),
            'prices' => $this->access->prices(),
            'pay' => ['basic' => $this->access->priceFor($companyId, 'basic'), 'premium' => $this->access->priceFor($companyId, 'premium')],
            'pending' => $this->billing->tertunda($companyId),
            'history' => SubscriptionInvoice::where('company_id', $companyId)->where('purpose', NameCardBilling::PURPOSE)
                ->latest('id')->limit(10)->get(),
        ]);
    }

    public function buy(Request $request, string $paket)
    {
        $companyId = $this->companyId($request);

        try {
            $invoice = $this->billing->beli(Company::findOrFail($companyId), $paket, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('namecard.packages')->with('nc_bad', $e->getMessage());
        }

        if (! $invoice) {
            return redirect()->route('namecard.packages')->with('nc_ok', 'Paket ' . config("namecard.packages.{$paket}.name") . ' sudah aktif.');
        }

        return redirect()->route('namecard.invoice', $invoice->id);
    }

    public function invoice(Request $request, int $invoice)
    {
        $inv = $this->invoiceOf($request, $invoice);

        return view('namecard::invoice', [
            'invoice' => $inv,
            'paket' => $this->billing->paketDari($inv),
            'va' => VaPayment::where('invoice_id', $inv->id)->latest('id')->first(),
            'qris' => $inv->isPending() ? app(QrisPaymentService::class)->ringkasAktif($inv) : null,
            'banks' => self::BANKS,
            'package' => $this->access->packageOf((int) $inv->company_id),
        ]);
    }

    public function payQris(Request $request, int $invoice)
    {
        $inv = $this->invoiceOf($request, $invoice);

        try {
            app(QrisPaymentService::class)->buat($inv);
        } catch (DomainException $e) {
            return back()->with('nc_bad', $e->getMessage());
        } catch (Throwable $e) {
            Log::warning('Kartu nama: QRIS gagal dibuat', ['invoice' => $inv->invoice_number, 'error' => $e->getMessage()]);

            return back()->with('nc_bad', 'Kode QRIS gagal dibuat. Coba lagi beberapa saat, atau bayar lewat Virtual Account.');
        }

        return redirect()->route('namecard.invoice', $inv->id)->with('nc_ok', 'Kode QRIS siap. Pindai dengan aplikasi bank atau e-wallet.');
    }

    public function payVa(Request $request, int $invoice)
    {
        $inv = $this->invoiceOf($request, $invoice);
        $data = $request->validate(['bank' => ['required', 'in:' . implode(',', array_keys(self::BANKS))]]);

        if (! $inv->isPending() || $inv->due_at->isPast()) {
            return back()->with('nc_bad', 'Tagihan ini sudah tidak menunggu pembayaran.');
        }
        if (VaPayment::where('invoice_id', $inv->id)->exists()) {
            return back()->with('nc_bad', 'Nomor Virtual Account untuk tagihan ini sudah pernah dibuat. Gunakan nomor yang tertera atau bayar lewat QRIS.');
        }

        try {
            app(VaPaymentService::class)->createVa($inv->fresh(), $data['bank']);
        } catch (Throwable $e) {
            Log::warning('Kartu nama: VA gagal dibuat', ['invoice' => $inv->invoice_number, 'error' => $e->getMessage()]);

            return back()->with('nc_bad', 'Virtual Account gagal dibuat. Coba lagi beberapa saat, atau bayar lewat QRIS.');
        }

        return redirect()->route('namecard.invoice', $inv->id)->with('nc_ok', 'Nomor Virtual Account siap.');
    }

    /** Cek pembayaran ke Midtrans (cadangan bila callback belum sampai). */
    public function check(Request $request, int $invoice)
    {
        $inv = $this->invoiceOf($request, $invoice);

        if ($inv->isPending()) {
            try {
                if ($q = QrisPayment::where('invoice_id', $inv->id)->where('status', 'pending')->latest('id')->first()) {
                    app(QrisPaymentService::class)->cekStatus($q);
                }
                $inv->refresh();
                $va = VaPayment::where('invoice_id', $inv->id)->where('status', 'pending')->first();
                if ($inv->isPending() && $va) {
                    app(VaPaymentService::class)->checkStatus($va);
                }
            } catch (Throwable $e) {
                Log::info('Kartu nama: cek status pembayaran gagal', ['invoice' => $inv->invoice_number, 'error' => $e->getMessage()]);
            }
            $inv->refresh();
        }

        return redirect()->route('namecard.invoice', $inv->id)->with(...($inv->isPaid()
            ? ['nc_ok', 'Pembayaran diterima. Paket kartu nama sudah aktif.']
            : ['nc_bad', 'Pembayaran belum diterima. Bila sudah membayar, tunggu beberapa menit lalu cek lagi.']));
    }

    public function cancel(Request $request, int $invoice)
    {
        $inv = $this->invoiceOf($request, $invoice);

        try {
            $this->billing->batal($inv, $request->user());
        } catch (DomainException $e) {
            return back()->with('nc_bad', $e->getMessage());
        }

        return redirect()->route('namecard.packages')->with('nc_ok', "Tagihan {$inv->invoice_number} dibatalkan.");
    }

    // =================================================================

    private function companyId(Request $request): int
    {
        return NameCardController::companyOfManager($request)
            ?? abort(403, 'Pembelian paket kartu nama dilakukan oleh HR perusahaan.');
    }

    private function invoiceOf(Request $request, int $id): SubscriptionInvoice
    {
        return SubscriptionInvoice::where('company_id', $this->companyId($request))
            ->where('purpose', NameCardBilling::PURPOSE)->findOrFail($id);
    }
}
