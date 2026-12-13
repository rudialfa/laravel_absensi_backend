<?php

namespace App\Services;

use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\VaPayment;
use App\Services\Payment\MidtransQrisGateway;
use App\Services\Payment\QrisGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pembayaran invoice langganan lewat QRIS Midtrans (tahap S8b).
 *
 * - buat()      : buat kode QR untuk invoice pending. VA / QRIS lama milik invoice itu ditutup dulu.
 * - proses()    : terapkan status dari Midtrans (callback, cek status, scheduler). Aman dipanggil berkali-kali.
 * - cekStatus() : tanya Midtrans langsung (cadangan bila callback tidak sampai).
 * - sinkronKedaluwarsa() : untuk scheduler; QRIS pending yang lewat masa berlaku dicek lalu dirapikan.
 *
 * Aturan uang: nominal dari Midtrans harus sama dengan tagihan. Dana yang benar-benar masuk selalu
 * dicatat lunas; bila invoice ternyata sudah lunas lewat kanal lain, langganan TIDAK diperpanjang dua kali
 * dan invoice diberi catatan "Pembayaran ganda ... perlu refund manual".
 */
class QrisPaymentService
{
    private QrisGateway $gateway;

    public function __construct(?QrisGateway $gateway = null)
    {
        $this->gateway = $gateway ?? app(MidtransQrisGateway::class);
    }

    // =================================================================
    // BUAT KODE QR
    // =================================================================

    public function buat(SubscriptionInvoice $invoice): QrisPayment
    {
        if (!config('qris.enabled', true)) {
            throw new \DomainException('Pembayaran QRIS sedang tidak tersedia. Silakan bayar lewat Virtual Account.');
        }

        $invoice->refresh();

        if (!$invoice->isPending()) {
            throw new \DomainException("Invoice {$invoice->invoice_number} sudah tidak menunggu pembayaran (status: {$invoice->status}).");
        }

        $nominal = (int) round((float) $invoice->total_amount);
        if ($nominal <= 0) {
            throw new \DomainException('Invoice bernilai Rp 0 tidak bisa dibayar lewat QRIS. Hubungi admin.');
        }

        $batas = (int) config('qris.max_amount', 10000000);
        if ($batas > 0 && $nominal > $batas) {
            throw new \DomainException('Nominal ' . self::rupiah($nominal) . ' melebihi batas QRIS ' . self::rupiah($batas)
                . ' per transaksi. Silakan bayar lewat Virtual Account.');
        }

        $sisaMenit = (int) floor(now()->diffInSeconds($invoice->due_at, false) / 60);
        if ($sisaMenit < 1) {
            throw new \DomainException('Batas waktu bayar invoice ini sudah lewat. Silakan pilih paket lagi untuk membuat invoice baru.');
        }
        $menit = max(1, min((int) config('qris.expiry_minutes', 30), $sisaMenit));

        // Tutup kanal lama milik invoice ini supaya tidak terbayar dua kali.
        $this->tutupVa($invoice);
        $this->tutupQrisLama($invoice);

        if (!$invoice->fresh()->isPending()) {
            throw new \DomainException("Invoice {$invoice->invoice_number} ternyata sudah dibayar. Tidak perlu membuat kode QR.");
        }

        $invoice->loadMissing(['company', 'plan']);
        $urutan  = QrisPayment::where('invoice_id', $invoice->id)->count() + 1;
        $orderId = $invoice->invoice_number . '-Q' . $urutan;

        $params = [
            'payment_type'        => 'qris',
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $nominal,
            ],
            'item_details' => [[
                'id'       => 'SUB-' . $invoice->plan_id,
                'price'    => $nominal,
                'quantity' => 1,
                'name'     => mb_substr('Langganan ' . ($invoice->plan->name ?? '-'), 0, 50),
            ]],
            'customer_details' => array_filter([
                'first_name' => mb_substr((string) ($invoice->company->name ?? ''), 0, 50),
                'email'      => $invoice->company->email ?? null,
            ]),
            'qris'          => ['acquirer' => (string) config('qris.acquirer', 'gopay')],
            'custom_expiry' => ['expiry_duration' => $menit, 'unit' => 'minute'],
        ];

        try {
            $respons = $this->gateway->charge($params);
        } catch (Throwable $e) {
            report($e);
            throw new \RuntimeException('QRIS gagal dibuat di Midtrans: ' . $e->getMessage()
                . ' (pastikan kanal QRIS/GoPay sudah aktif di akun Midtrans).');
        }

        $qrUrl = null;
        foreach ($respons['actions'] ?? [] as $aksi) {
            if (($aksi['name'] ?? '') === 'generate-qr-code') {
                $qrUrl = $aksi['url'] ?? null;
                break;
            }
        }

        if (!$qrUrl && empty($respons['qr_string'])) {
            throw new \RuntimeException('Midtrans tidak mengirim kode QR. Coba lagi beberapa saat.');
        }

        return QrisPayment::create([
            'invoice_id'        => $invoice->id,
            'company_id'        => $invoice->company_id,
            'order_id'          => $orderId,
            'amount'            => $nominal,
            'status'            => 'pending',
            'acquirer'          => (string) config('qris.acquirer', 'gopay'),
            'qr_url'            => $qrUrl,
            'qr_string'         => $respons['qr_string'] ?? null,
            'transaction_id'    => $respons['transaction_id'] ?? null,
            'expired_at'        => now()->addMinutes($menit),
            'midtrans_response' => $respons,
        ]);
    }

    // =================================================================
    // TERAPKAN STATUS DARI MIDTRANS
    // =================================================================

    /**
     * @param array $data minimal transaction_status & gross_amount; opsional fraud_status, transaction_id
     * @param string $sumber callback | cek_status | scheduler
     */
    public function proses(QrisPayment $qris, array $data, string $sumber): QrisPayment
    {
        $status = (string) ($data['transaction_status'] ?? '');

        if (in_array($status, ['settlement', 'capture'], true) && ($data['fraud_status'] ?? null) !== 'deny') {
            return $this->lunas($qris, $data, $sumber);
        }

        if (in_array($status, ['expire', 'cancel', 'deny', 'failure'], true)) {
            return DB::transaction(function () use ($qris, $status) {
                $kunci = QrisPayment::whereKey($qris->id)->lockForUpdate()->firstOrFail();
                if ($kunci->isPending()) {
                    $kunci->update(['status' => $status === 'expire' ? 'expired' : 'cancelled']);
                }

                return $kunci->fresh();
            });
        }

        return $qris->fresh();
    }

    private function lunas(QrisPayment $qris, array $data, string $sumber): QrisPayment
    {
        $diterima = (int) round((float) ($data['gross_amount'] ?? 0));
        $tagihan  = (int) round((float) $qris->amount);

        if ($diterima !== $tagihan) {
            Log::error('QRIS: nominal dari Midtrans tidak sama dengan tagihan, tidak diproses', [
                'order_id' => $qris->order_id, 'midtrans' => $diterima, 'tagihan' => $tagihan,
            ]);

            return $qris->fresh();
        }

        $tutupVaDiMidtrans = null;

        $hasil = DB::transaction(function () use ($qris, $data, $sumber, &$tutupVaDiMidtrans) {
            $kunci = QrisPayment::whereKey($qris->id)->lockForUpdate()->firstOrFail();
            if ($kunci->isPaid()) {
                return $kunci; // callback / cek status dobel
            }

            $invoice = SubscriptionInvoice::whereKey($kunci->invoice_id)->lockForUpdate()->firstOrFail();

            $kunci->update([
                'status'         => 'paid',
                'paid_at'        => now(),
                'paid_via'       => $sumber,
                'transaction_id' => $data['transaction_id'] ?? $kunci->transaction_id,
            ]);

            if ($invoice->isPaid()) {
                $this->catat($invoice, '[Pembayaran ganda ' . now()->format('d/m/Y H:i') . "] QRIS {$kunci->order_id} "
                    . self::rupiah((int) $kunci->amount) . ' diterima padahal invoice sudah lunas. Perlu refund manual.');
                Log::warning('QRIS: pembayaran ganda', ['invoice' => $invoice->invoice_number, 'order_id' => $kunci->order_id]);

                return $kunci->fresh();
            }

            if (!$invoice->isPending()) {
                // Dana sudah diterima walaupun invoice sempat kedaluwarsa / dibatalkan: tetap diaktifkan.
                $this->catat($invoice, '[Lunas via QRIS ' . now()->format('d/m/Y H:i') . "] Dana diterima saat invoice berstatus {$invoice->status}; langganan tetap diaktifkan.");
            }

            $invoice->markAsPaid();

            $vaPending = VaPayment::where('invoice_id', $invoice->id)->where('status', 'pending')->exists();
            if ($vaPending) {
                VaPayment::where('invoice_id', $invoice->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
                $tutupVaDiMidtrans = $invoice->invoice_number;
            }

            QrisPayment::where('invoice_id', $invoice->id)
                ->where('id', '!=', $kunci->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled', 'updated_at' => now()]);

            app(SubscriptionService::class)->activateFromInvoice($invoice->fresh());

            return $kunci->fresh();
        });

        // VA yang masih terbuka di Midtrans ditutup supaya tidak bisa dibayar lagi.
        if ($tutupVaDiMidtrans) {
            try {
                $this->gateway->expire($tutupVaDiMidtrans);
            } catch (Throwable $e) {
                Log::warning('QRIS: VA lama gagal ditutup di Midtrans setelah lunas', ['invoice' => $tutupVaDiMidtrans, 'error' => $e->getMessage()]);
            }
        }

        return $hasil;
    }

    // =================================================================
    // CEK STATUS & SCHEDULER
    // =================================================================

    public function cekStatus(QrisPayment $qris, string $sumber = 'cek_status'): QrisPayment
    {
        if ($qris->isPaid()) {
            return $qris;
        }

        try {
            $data = $this->gateway->status($qris->order_id);
        } catch (Throwable $e) {
            // 404 = kode QR belum pernah dipindai; gangguan jaringan = coba lagi nanti.
            return $qris->fresh();
        }

        return $this->proses($qris, $data, $sumber);
    }

    /**
     * QRIS pending yang masa berlakunya sudah lewat (lebih dari 2 menit) dicek ke Midtrans:
     * lunas -> diproses; selain itu -> ditandai kedaluwarsa.
     *
     * @return array{dicek: int, lunas: int, kedaluwarsa: int}
     */
    public function sinkronKedaluwarsa(int $batas = 100): array
    {
        $hasil = ['dicek' => 0, 'lunas' => 0, 'kedaluwarsa' => 0];

        $daftar = QrisPayment::pending()
            ->where('expired_at', '<', now()->subMinutes(2))
            ->orderBy('id')
            ->limit($batas)
            ->get();

        foreach ($daftar as $qris) {
            $hasil['dicek']++;
            $qris = $this->cekStatus($qris, 'scheduler');

            if ($qris->isPaid()) {
                $hasil['lunas']++;
                continue;
            }

            if ($qris->isPending()) {
                $qris->update(['status' => 'expired']);
            }

            if ($qris->fresh()->status === 'expired') {
                $hasil['kedaluwarsa']++;
            }
        }

        return $hasil;
    }

    // =================================================================
    // RINGKASAN UNTUK API
    // =================================================================

    /** QRIS yang masih bisa dibayar untuk invoice ini (null bila tidak ada) */
    public function ringkasAktif(SubscriptionInvoice $invoice): ?array
    {
        $qris = QrisPayment::where('invoice_id', $invoice->id)
            ->pending()
            ->where('expired_at', '>', now())
            ->latest('id')
            ->first();

        return $qris ? $this->ringkas($qris) : null;
    }

    public function ringkas(QrisPayment $qris): array
    {
        return [
            'order_id'   => $qris->order_id,
            'status'     => $qris->status,
            'amount'     => (float) $qris->amount,
            'acquirer'   => $qris->acquirer,
            'qr_url'     => $qris->qr_url,
            'qr_string'  => $qris->qr_string,
            'expired_at' => $qris->expired_at?->toIso8601String(),
            'sisa_detik' => $qris->expired_at ? max(0, (int) now()->diffInSeconds($qris->expired_at, false)) : 0,
            'paid_at'    => $qris->paid_at?->toIso8601String(),
        ];
    }

    public static function caraBayar(): array
    {
        return [
            'Aplikasi bank / e-wallet' => "1. Buka aplikasi m-banking atau e-wallet yang mendukung QRIS (GoPay, OVO, DANA, ShopeePay, LinkAja, m-banking)\n2. Pilih menu Bayar / Scan QRIS, lalu pindai kode QR\n3. Pastikan nominal sesuai, lalu konfirmasi pembayaran",
            'Catatan'                  => "Kode QR hanya berlaku sampai batas waktu yang tertera. Bila kedaluwarsa, buat kode QR baru dari aplikasi.",
        ];
    }

    public static function rupiah($nominal): string
    {
        return 'Rp ' . number_format((float) $nominal, 0, ',', '.');
    }

    // =================================================================
    // INTERNAL
    // =================================================================

    /** VA pending milik invoice ditutup (di Midtrans lalu di database) sebelum diganti QRIS. */
    private function tutupVa(SubscriptionInvoice $invoice): void
    {
        $va = VaPayment::where('invoice_id', $invoice->id)->where('status', 'pending')->first();
        if (!$va) {
            return;
        }

        try {
            $this->gateway->expire($invoice->invoice_number);
        } catch (Throwable $e) {
            // Gagal ditutup: pastikan VA belum dibayar sebelum diganti QRIS.
            Log::warning('QRIS: VA lama gagal ditutup di Midtrans', ['invoice' => $invoice->invoice_number, 'error' => $e->getMessage()]);
            try {
                $st = $this->gateway->status($invoice->invoice_number);
            } catch (Throwable) {
                $st = [];
            }
            if (in_array($st['transaction_status'] ?? null, ['settlement', 'capture'], true)) {
                app(VaPaymentService::class)->checkStatus($va); // alur VA yang sudah ada: tandai lunas + aktifkan

                return;
            }
        }

        $va->refresh();
        if ($va->isPending()) {
            $va->markAsCancelled();
        }
    }

    /** QRIS lama yang masih pending untuk invoice ini ditutup sebelum membuat kode QR baru. */
    private function tutupQrisLama(SubscriptionInvoice $invoice): void
    {
        foreach (QrisPayment::where('invoice_id', $invoice->id)->pending()->get() as $lama) {
            try {
                $this->gateway->expire($lama->order_id);
            } catch (Throwable) {
                try {
                    $st = $this->gateway->status($lama->order_id);
                } catch (Throwable) {
                    $st = [];
                }
                if (in_array($st['transaction_status'] ?? null, ['settlement', 'capture'], true)) {
                    $this->proses($lama, $st, 'cek_status');
                    continue;
                }
            }

            $lama->refresh();
            if ($lama->isPending()) {
                $lama->update(['status' => 'cancelled']);
            }
        }
    }

    private function catat(SubscriptionInvoice $invoice, string $baris): void
    {
        $invoice->forceFill(['notes' => trim(($invoice->notes ? $invoice->notes . "\n" : '') . $baris)])->save();
    }
}
