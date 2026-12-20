<?php

namespace App\Modules\NameCard\Services;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Hardware\InvoiceItem;
use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Models\VaPayment;
use App\Services\Payment\MidtransQrisGateway;
use App\Services\Payment\QrisGateway;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pembelian paket kartu nama (sekali bayar, bukan langganan).
 *
 * Tagihan dibuat di tabel tagihan yang sama (subscription_invoices) dengan purpose = 'namecard',
 * jadi bisa dibayar lewat VA / QRIS Midtrans dan verifikasi manual superadmin yang sudah ada.
 * Saat lunas: paket kartu nama aktif selamanya, langganan aplikasi TIDAK diperpanjang
 * (SubscriptionService::activateFromInvoice diarahkan ke setelahLunas()).
 * plan_id & subscription_id diisi dari langganan perusahaan saat ini karena kolomnya wajib.
 */
class NameCardBilling
{
    public const PURPOSE = 'namecard';

    public function __construct(private TemplateAccess $access) {}

    public static function untukKartuNama(SubscriptionInvoice $invoice): bool
    {
        return ($invoice->purpose ?? 'subscription') === self::PURPOSE;
    }

    /** Tagihan kartu nama yang masih bisa dibayar. */
    public function tertunda(int $companyId): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::where('company_id', $companyId)->where('purpose', self::PURPOSE)
            ->where('status', 'pending')->where('due_at', '>', now())->latest('id')->first();
    }

    /** Paket yang dibeli lewat tagihan ini: basic / premium, atau null. */
    public function paketDari(SubscriptionInvoice $invoice): ?string
    {
        $kind = InvoiceItem::where('invoice_id', $invoice->id)->where('kind', 'like', 'namecard_%')->value('kind');
        $paket = $kind ? substr($kind, strlen('namecard_')) : null;

        return in_array($paket, ['basic', 'premium'], true) ? $paket : null;
    }

    /**
     * Buat tagihan pembelian paket. Tagihan yang sama dipakai lagi bila masih menunggu bayar.
     * Bila harga Rp 0 (diatur superadmin), paket langsung aktif dan hasilnya null.
     */
    public function beli(Company $company, string $paket, ?User $oleh = null): ?SubscriptionInvoice
    {
        if ($company->type !== 'company') {
            throw new DomainException('Kartu nama hanya untuk perusahaan (company).');
        }
        if (! in_array($paket, ['basic', 'premium'], true)) {
            throw new DomainException('Paket tidak dikenal.');
        }

        if ($ada = $this->tertunda((int) $company->id)) {
            if ($this->paketDari($ada) === $paket) {
                return $ada;
            }
            throw new DomainException("Masih ada tagihan kartu nama {$ada->invoice_number} yang belum dibayar. Bayar atau batalkan dulu.");
        }

        $harga = $this->access->priceFor((int) $company->id, $paket);
        if ($harga === null) {
            throw new DomainException('Paket ini sudah Anda miliki atau sedang tidak dijual.');
        }

        $nama = config("namecard.packages.{$paket}.name", ucfirst($paket));
        $lama = $this->access->packageOf((int) $company->id);

        if ($harga <= 0) {
            $this->access->grant((int) $company->id, $paket, null, 'gratis', $oleh?->id, 'Harga paket Rp 0');

            return null;
        }

        $langganan = CompanySubscription::where('company_id', $company->id)->first();
        if (! $langganan) {
            throw new DomainException('Perusahaan belum punya langganan atau masa coba. Aktifkan masa coba aplikasi dulu.');
        }

        return DB::transaction(function () use ($company, $paket, $harga, $nama, $lama, $langganan, $oleh) {
            $keterangan = "Kartu nama paket {$nama}" . ($lama === 'basic' ? ' (naik dari Basic)' : '') . ' - sekali bayar, berlaku selamanya';

            $invoice = SubscriptionInvoice::create([
                'invoice_number' => SubscriptionInvoice::generateNumber(),
                'company_id' => $company->id,
                'subscription_id' => $langganan->id,
                'plan_id' => $langganan->plan_id,
                'purpose' => self::PURPOSE,
                'discount_id' => null,
                'subtotal' => $harga,
                'discount_amount' => 0,
                'total_amount' => $harga,
                'status' => 'pending',
                'issued_at' => now(),
                'due_at' => now()->addHours((int) config('namecard.due_hours', 24)),
                'notes' => $keterangan . ($oleh ? " (dipesan oleh {$oleh->name})" : ''),
            ]);

            InvoiceItem::create([
                'invoice_id' => $invoice->id, 'company_id' => $company->id, 'kind' => 'namecard_' . $paket,
                'description' => $keterangan, 'quantity' => 1, 'unit_price' => $harga, 'amount' => $harga,
            ]);

            return $invoice;
        });
    }

    /**
     * Dipanggil saat tagihan berubah LUNAS (semua jalur: callback, cek VA, QRIS, verifikasi manual).
     * Aman dipanggil berkali-kali.
     */
    public function tandaiLunas(SubscriptionInvoice $invoice): bool
    {
        if (! self::untukKartuNama($invoice) || $invoice->status !== 'paid') {
            return false;
        }
        $paket = $this->paketDari($invoice);
        if (! $paket) {
            Log::warning('Kartu nama: tagihan lunas tanpa rincian paket', ['invoice' => $invoice->invoice_number]);

            return false;
        }

        return $this->access->grant((int) $invoice->company_id, $paket, (int) $invoice->id, $invoice->invoice_number);
    }

    /** Pengganti activateFromInvoice untuk tagihan kartu nama: paket aktif, langganan tidak disentuh. */
    public function setelahLunas(SubscriptionInvoice $invoice): CompanySubscription
    {
        $this->tandaiLunas($invoice->fresh() ?? $invoice);

        return CompanySubscription::where('company_id', $invoice->company_id)->first()
            ?? CompanySubscription::findOrFail($invoice->subscription_id);
    }

    /** HR membatalkan tagihan yang belum dibayar. VA / QRIS yang masih terbuka ikut ditutup. */
    public function batal(SubscriptionInvoice $invoice, ?User $oleh = null): void
    {
        if (! self::untukKartuNama($invoice) || ! $invoice->isPending()) {
            throw new DomainException('Hanya tagihan kartu nama yang menunggu pembayaran yang bisa dibatalkan.');
        }

        $orderTerbuka = [];
        DB::transaction(function () use ($invoice, $oleh, &$orderTerbuka) {
            $kunci = SubscriptionInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $kunci->isPending()) {
                throw new DomainException('Tagihan ini sudah tidak menunggu pembayaran.');
            }
            $kunci->update([
                'status' => 'cancelled',
                'notes' => trim(($kunci->notes ? $kunci->notes . "\n" : '') . '[Dibatalkan ' . now()->format('d/m/Y H:i') . ']'
                    . ($oleh ? " oleh {$oleh->name}" : '')),
            ]);
            if (VaPayment::where('invoice_id', $kunci->id)->where('status', 'pending')->exists()) {
                VaPayment::where('invoice_id', $kunci->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
                $orderTerbuka[] = $kunci->invoice_number;
            }
            foreach (QrisPayment::where('invoice_id', $kunci->id)->where('status', 'pending')->get() as $q) {
                $q->update(['status' => 'cancelled']);
                $orderTerbuka[] = $q->order_id;
            }
        });

        foreach ($orderTerbuka as $order) {
            try {
                $this->gateway()->expire($order);
            } catch (Throwable $e) {
                Log::warning('Kartu nama: transaksi Midtrans gagal ditutup saat tagihan dibatalkan', ['order' => $order, 'error' => $e->getMessage()]);
            }
        }
    }

    private function gateway(): QrisGateway
    {
        return app()->bound(QrisGateway::class) ? app(QrisGateway::class) : app(MidtransQrisGateway::class);
    }
}
