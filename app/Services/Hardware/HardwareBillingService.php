<?php

namespace App\Services\Hardware;

use App\Models\Hardware\Assignment;
use App\Models\Hardware\InvoiceItem;
use App\Models\SubscriptionInvoice;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * H1: biaya hardware ikut tagihan langganan (satu tagihan, bayar sekali lewat VA / QRIS / verifikasi manual).
 *
 *   lampirkan()   dipanggil otomatis saat tagihan langganan BARU dibuat (dari aplikasi maupun panel superadmin):
 *                 menambah baris "biaya awal" (sekali) dan "sewa alat" (bila ada harga bulanan) lalu menambah total.
 *   tandaiLunas() dipanggil otomatis saat tagihan berubah menjadi LUNAS (semua jalur: webhook, cek VA, QRIS, verifikasi):
 *                 biaya awal tercatat lunas, masa sewa maju, dan penarikan otomatis karena langganan habis dibatalkan.
 *
 * Diskon voucher tetap hanya untuk harga paket (rumus lama tidak berubah); biaya hardware ditambahkan setelahnya.
 * Tagihan lama (sebelum H1) tidak disentuh.
 */
class HardwareBillingService
{
    public function lampirkan(SubscriptionInvoice $inv): int
    {
        // H2: biaya hardware hanya ditempel ke tagihan langganan (bukan tagihan kartu nama)
        if ($inv->status !== 'pending' || !$inv->plan_id || ($inv->purpose ?? 'subscription') !== 'subscription') {
            return 0;
        }
        $penyerahan = Assignment::with('device.type')->where('company_id', $inv->company_id)->whereIn('status', ['assigned', 'active'])->orderBy('id')->get();
        if ($penyerahan->isEmpty()) {
            return 0;
        }

        $hariPaket = (int) ($inv->plan?->duration_days ?? 30);
        $bulanPaket = max(1, (int) round($hariPaket / 30));
        $hariIni = now()->startOfDay();
        $tambah = 0.0;
        $n = 0;

        foreach ($penyerahan as $a) {
            $nama = trim(($a->device?->type?->name ?? 'Alat') . ' ' . ($a->device?->code ?? ''));

            if ((float) $a->setup_fee > 0 && $a->setup_paid_at === null) {
                InvoiceItem::create([
                    'invoice_id' => $inv->id, 'company_id' => $inv->company_id, 'kind' => 'hardware_setup', 'hardware_assignment_id' => $a->id,
                    'description' => "Biaya awal pendaftaran & penyediaan {$nama}", 'quantity' => 1,
                    'unit_price' => $a->setup_fee, 'amount' => $a->setup_fee,
                ]);
                $tambah += (float) $a->setup_fee;
                $n++;
            }

            if ((float) $a->monthly_fee > 0) {
                $mulai = $a->billed_until && $a->billed_until->gt($hariIni) ? $a->billed_until->copy() : $hariIni->copy();
                $gratis = 0;
                if ($a->free_until && $a->free_until->gt($mulai)) {
                    $gratis = (int) ceil($mulai->diffInMonths($a->free_until, true));
                }
                $bayar = max(0, $bulanPaket - $gratis);
                if ($bayar > 0) {
                    $akhir = $mulai->copy()->addMonthsNoOverflow($bulanPaket);
                    InvoiceItem::create([
                        'invoice_id' => $inv->id, 'company_id' => $inv->company_id, 'kind' => 'hardware_rental', 'hardware_assignment_id' => $a->id,
                        'description' => "Sewa {$nama} ({$bayar} bulan" . ($gratis ? ", {$gratis} bulan gratis" : '') . ')', 'quantity' => $bayar,
                        'unit_price' => $a->monthly_fee, 'amount' => round($bayar * (float) $a->monthly_fee, 2),
                        'period_start' => $mulai->toDateString(), 'period_end' => $akhir->toDateString(),
                    ]);
                    $tambah += round($bayar * (float) $a->monthly_fee, 2);
                    $n++;
                }
            }
        }

        if ($tambah > 0) {
            // Ubah objek yang sama supaya pembuat VA / QRIS yang memakai objek ini langsung memakai total baru.
            $inv->subtotal = round((float) $inv->subtotal + $tambah, 2);
            $inv->total_amount = round((float) $inv->total_amount + $tambah, 2);
            $inv->saveQuietly();
        }

        return $n;
    }

    public function tandaiLunas(SubscriptionInvoice $inv): void
    {
        if (($inv->purpose ?? 'subscription') !== 'subscription') {
            return; // H2: tagihan kartu nama tidak menyentuh hardware
        }
        foreach (InvoiceItem::where('invoice_id', $inv->id)->whereNotNull('hardware_assignment_id')->get() as $item) {
            $a = Assignment::whereKey($item->hardware_assignment_id)->lockForUpdate()->first();
            if (!$a) {
                continue;
            }
            if ($item->kind === 'hardware_setup' && $a->setup_paid_at === null) {
                $a->forceFill(['setup_paid_at' => now(), 'setup_invoice_id' => $inv->id])->save();
            }
            if ($item->kind === 'hardware_rental' && $item->period_end && (!$a->billed_until || $item->period_end->gt($a->billed_until))) {
                $a->forceFill(['billed_until' => $item->period_end->toDateString()])->save();
            }
        }

        try {
            app(InventoryService::class)->batalkanPenarikanOtomatis((int) $inv->company_id);
        } catch (Throwable $e) {
            Log::error('Hardware: gagal membatalkan penarikan otomatis', ['invoice' => $inv->id, 'error' => $e->getMessage()]);
        }
    }

    /** Total biaya hardware dalam satu tagihan (untuk tampilan rincian). */
    public static function totalTagihan(int $invoiceId): float
    {
        return (float) InvoiceItem::where('invoice_id', $invoiceId)->sum('amount');
    }
}
