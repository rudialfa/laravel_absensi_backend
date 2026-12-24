<?php

namespace App\Support;

use App\Models\Hardware\InvoiceItem;
use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\SystemSetting;
use App\Models\VaPayment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * C13: faktur pembelian (PDF) untuk tagihan yang sudah LUNAS - semua jenis tagihan
 * (langganan + biaya / sewa hardware, kartu nama, dan jenis lain di tabel subscription_invoices).
 * Kop faktur diatur superadmin (menu Invoice > Kop Faktur), disimpan di system_settings dengan awalan faktur_.
 * Yang kosong memakai Identitas Aplikasi (nama, logo, email & WhatsApp dukungan) atau tidak dicetak.
 */
class Faktur
{
    public const FOLDER = 'image/faktur';

    /** kunci => [label, batas panjang] */
    public const KOLOM = [
        'faktur_nama'    => ['Nama usaha', 120],
        'faktur_alamat'  => ['Alamat', 300],
        'faktur_telepon' => ['WhatsApp / telepon', 40],
        'faktur_email'   => ['Email', 120],
        'faktur_npwp'    => ['NPWP', 40],
        'faktur_catatan' => ['Catatan kaki faktur', 500],
    ];

    public const JENIS = ['subscription' => 'Langganan', 'namecard' => 'Kartu nama'];

    /** Isi kop yang tersimpan (mentah, tanpa pengganti). */
    public static function mentah(): array
    {
        $d = [];
        foreach (array_keys(self::KOLOM) as $k) {
            $d[$k] = SystemSetting::get($k);
        }
        $d['faktur_logo'] = SystemSetting::get('faktur_logo');

        return $d;
    }

    /** Kop siap cetak: kosong -> Identitas Aplikasi -> tidak dicetak. logo = path file lokal (untuk PDF) atau null. */
    public static function kop(): array
    {
        $m = self::mentah();
        $isi = fn (string $k) => ($v = trim((string) ($m[$k] ?? ''))) !== '' ? $v : null;

        return [
            'nama'    => $isi('faktur_nama') ?? Brand::name(),
            'alamat'  => $isi('faktur_alamat'),
            'telepon' => $isi('faktur_telepon') ?? Brand::supportWhatsapp(),
            'email'   => $isi('faktur_email') ?? Brand::supportEmail(),
            'npwp'    => $isi('faktur_npwp'),
            'catatan' => $isi('faktur_catatan'),
            'situs'   => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
            'logo'    => self::logoData(),
        ];
    }

    /**
     * C13b: logo kop yang benar-benar bisa dicetak - unggahan khusus faktur, kalau tidak ada logo Identitas Aplikasi.
     * Isi berkas dicek (PNG / JPG / GIF asli, maks 1 MB) dengan aturan yang sama dengan kop lembaga (Pdf\Kop::logo).
     */
    public static function logoPilihan(): ?string
    {
        foreach ([SystemSetting::get('faktur_logo'), Brand::uploaded('brand_logo') ? (Brand::mentah()['brand_logo'] ?? null) : null] as $rel) {
            if ($rel && \App\Support\Pdf\Kop::logo((string) $rel)) {
                return ltrim((string) $rel, '/');
            }
        }

        return null;
    }

    /** Path berkas logo terpilih (untuk pratinjau). */
    public static function logoFile(): ?string
    {
        $rel = self::logoPilihan();

        return $rel ? public_path($rel) : null;
    }

    /** C13b: logo untuk PDF sebagai data URI, supaya dompdf tidak perlu membuka berkas (sama dengan kop lembaga C3). */
    public static function logoData(): ?string
    {
        $rel = self::logoPilihan();

        return $rel ? \App\Support\Pdf\Kop::logo($rel) : null;
    }

    public static function logoUrl(): ?string
    {
        $p = self::logoFile();

        return $p ? '/' . ltrim(str_replace('\\', '/', substr($p, strlen(public_path()))), '/') : null;
    }

    public static function logoKhusus(): bool
    {
        $rel = SystemSetting::get('faktur_logo');

        return $rel && is_file(public_path($rel));
    }

    /** Simpan kop. @return array<int, string> kunci yang berubah */
    public static function simpan(array $data, ?UploadedFile $logo = null, bool $hapusLogo = false): array
    {
        $lama = self::mentah();
        $baru = [];
        foreach (self::KOLOM as $k => [, $maks]) {
            if (! array_key_exists($k, $data)) {
                continue;
            }
            $v = trim((string) $data[$k]);
            $v = $v === '' ? null : mb_substr($v, 0, $maks);
            if ((string) ($lama[$k] ?? '') !== (string) ($v ?? '')) {
                $baru[$k] = $v;
            }
        }
        if ($logo) {
            $folder = public_path(self::FOLDER);
            if (! is_dir($folder)) {
                mkdir($folder, 0775, true);
            }
            $ext = strtolower($logo->getClientOriginalExtension() ?: $logo->extension() ?: 'png');
            $ext = in_array($ext, ['png', 'jpg', 'jpeg'], true) ? $ext : 'png';
            $nama = 'logo-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
            $logo->move($folder, $nama);
            $baru['faktur_logo'] = self::FOLDER . '/' . $nama;
        } elseif ($hapusLogo && ($lama['faktur_logo'] ?? null)) {
            $baru['faktur_logo'] = null;
        }
        if ($baru) {
            SystemSetting::setMany($baru);
            if (array_key_exists('faktur_logo', $baru)) {
                self::hapusFile($lama['faktur_logo'] ?? null);
            }
        }

        return array_keys($baru);
    }

    public static function hapusFile(?string $rel): void
    {
        if ($rel && str_starts_with($rel, self::FOLDER . '/') && is_file(public_path($rel))) {
            @unlink(public_path($rel));
        }
    }

    // ================================================================ ISI FAKTUR

    public static function bolehDiunduh(SubscriptionInvoice $inv): bool
    {
        return $inv->status === 'paid';
    }

    private static function waktu($t): ?string
    {
        return $t ? Carbon::parse($t)->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB' : null;
    }

    public static function namaFile(SubscriptionInvoice $inv): string
    {
        return 'Faktur-' . preg_replace('/[^A-Za-z0-9\-]/', '', (string) $inv->invoice_number) . '.pdf';
    }

    /** Semua data yang dicetak di faktur. */
    public static function data(SubscriptionInvoice $inv): array
    {
        $inv->loadMissing(['company', 'plan', 'discount']);
        $jenis = $inv->purpose ?? 'subscription';
        $item = InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->get();
        $baris = [];

        if ($jenis === 'subscription') {
            $hardware = (float) $item->sum('amount');
            $hari = (int) ($inv->plan->duration_days ?? 0);
            $baris[] = [
                'uraian' => 'Langganan ' . ($inv->plan->name ?? 'paket'),
                'ket'    => $hari ? "Masa aktif {$hari} hari" : null,
                'qty'    => 1,
                'harga'  => max(0, round((float) $inv->subtotal - $hardware, 2)),
            ];
        } elseif ($item->isEmpty()) {
            $baris[] = [
                'uraian' => trim((string) ($inv->notes ?: (self::JENIS[$jenis] ?? 'Pembelian'))),
                'ket'    => null,
                'qty'    => 1,
                'harga'  => (float) $inv->subtotal,
            ];
        }
        foreach ($item as $i) {
            $qty = max(1, (int) $i->quantity);
            $baris[] = [
                'uraian' => (string) $i->description,
                'ket'    => $i->period_start && $i->period_end ? 'Periode ' . $i->period_start->format('d/m/Y') . ' - ' . $i->period_end->format('d/m/Y') : null,
                'qty'    => $qty,
                'harga'  => round((float) $i->amount / $qty, 2),
                'jumlah' => (float) $i->amount,
            ];
        }
        foreach ($baris as &$b) {
            $b['jumlah'] ??= round($b['harga'] * $b['qty'], 2);
        }
        unset($b);

        $c = $inv->company;

        return [
            'kop'      => self::kop(),
            'nomor'    => $inv->invoice_number,
            'jenis'    => self::JENIS[$jenis] ?? ucfirst($jenis),
            'terbit'   => self::waktu($inv->issued_at),
            'lunas'    => self::waktu($inv->paid_at),
            'metode'   => self::metode($inv),
            'pembeli'  => [
                'nama'   => $c->name ?? '-',
                'alamat' => trim(implode(', ', array_filter([$c->address ?? null, $c->city ?? null]))),
                'email'  => $c->email ?? null,
                'telp'   => $c->phone ?? null,
            ],
            'baris'    => $baris,
            'subtotal' => (float) $inv->subtotal,
            'diskon'   => (float) $inv->discount_amount,
            'kodeDiskon' => $inv->discount ? ($inv->discount->code ?: $inv->discount->name) : null,
            'total'    => (float) $inv->total_amount,
            'dicetak'  => self::waktu(now()),
        ];
    }

    public static function metode(SubscriptionInvoice $inv): string
    {
        $q = QrisPayment::where('invoice_id', $inv->id)->where('status', 'paid')->latest('id')->first();
        if ($q) {
            return 'QRIS' . ($q->acquirer ? ' (' . strtoupper((string) $q->acquirer) . ')' : '');
        }
        $va = VaPayment::where('invoice_id', $inv->id)->where('status', 'paid')->latest('id')->first();
        if ($va) {
            return 'Virtual Account ' . strtoupper((string) $va->bank);
        }

        return 'Transfer (diverifikasi admin)';
    }

    /** Respons unduhan PDF. Pemanggil wajib sudah memeriksa hak akses & status lunas. */
    public static function unduh(SubscriptionInvoice $inv)
    {
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('faktur.pdf', self::data($inv))
            ->setPaper('a4', 'portrait')
            ->setOptions(['defaultFont' => 'sans-serif', 'isHtml5ParserEnabled' => true]);

        return $pdf->download(self::namaFile($inv));
    }
}
