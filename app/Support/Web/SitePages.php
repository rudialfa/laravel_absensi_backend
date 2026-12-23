<?php

namespace App\Support\Web;

use App\Models\SubscriptionPlan;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * B3: data bantu website publik: daftar produk, paket harga dari Paket Langganan aktif, kontak.
 */
class SitePages
{
    /** slug URL => [bagian konten, nama pendek, ikon, warna tema] */
    public const PRODUK = [
        'perusahaan' => ['produk_perusahaan', 'Perusahaan', 'gedung', 'primary'],
        'sekolah'    => ['produk_sekolah', 'Sekolah', 'sekolah', 'primary'],
        'pesantren'  => ['produk_pesantren', 'Pesantren & TPQ', 'masjid', 'pesantren'],
        'perangkat'  => ['produk_perangkat', 'Perangkat & Kartu', 'kartu', 'primary'],
    ];

    public const JENIS_LEMBAGA = ['' => 'Semua lembaga', 'company' => 'Perusahaan', 'school' => 'Sekolah', 'pesantren' => 'Pesantren'];

    public const PLAY_STORE = 'https://play.google.com/store/apps/details?id=com.absenpintar';

    public static function playStore(): string
    {
        return self::PLAY_STORE;
    }

    /**
     * Paket aktif untuk halaman harga, dikelompokkan per jenis lembaga.
     * Paket khusus hardware (kolom solution terisi) & paket nonaktif tidak ditampilkan.
     *
     * @return array<string, array<int, array>> jenis => daftar paket
     */
    public static function paket(): array
    {
        try {
            $q = SubscriptionPlan::query()->where('is_active', true);
            if (Schema::hasColumn('subscription_plans', 'solution')) {
                $q->where(fn ($w) => $w->whereNull('solution')->orWhere('solution', ''));
            }
            $ada = Schema::hasColumn('subscription_plans', 'company_type');
            $rows = $q->orderBy('sort_order')->orderBy('price')->orderBy('id')->get();
        } catch (Throwable) {
            return [];
        }

        $grup = [];
        foreach ($rows as $p) {
            $jenis = $ada ? (string) ($p->company_type ?? '') : '';
            $bulan = max(1, (int) round(((int) $p->duration_days) / 30));
            $harga = (float) $p->price;
            $grup[$jenis][] = [
                'id'        => $p->id,
                'nama'      => $p->name,
                'deskripsi' => $p->description,
                'harga'     => $harga,
                'hari'      => (int) $p->duration_days,
                'bulan'     => $bulan,
                'per_bulan' => $harga > 0 && $bulan > 1 ? $harga / $bulan : null,
                'gratis'    => (bool) $p->is_free || $harga <= 0,
                'populer'   => (bool) $p->is_popular,
                'hemat'     => $p->saving_label ?? null,
                'maks_siswa' => $p->max_students ?? null,
            ];
        }
        $urut = array_flip(array_map('strval', array_keys(self::JENIS_LEMBAGA)));
        uksort($grup, fn ($a, $b) => ($urut[(string) $a] ?? 99) <=> ($urut[(string) $b] ?? 99));

        return $grup;
    }

    public static function rupiah(float $n): string
    {
        return 'Rp' . number_format($n, 0, ',', '.');
    }

    public static function periode(int $hari): string
    {
        return match (true) {
            $hari >= 360 && $hari <= 366 => 'per tahun',
            $hari >= 28 && $hari <= 31   => 'per bulan',
            $hari % 30 === 0             => 'per ' . ($hari / 30) . ' bulan',
            default                      => "per {$hari} hari",
        };
    }

    /** Kontak siap pakai: alamat, email, telepon, WhatsApp (62...), tautan wa.me, jam layanan, peta. */
    public static function kontak(): array
    {
        $k = SiteContent::get('kontak');
        $wa = ContactInbox::whatsappAdmin();
        $email = $k['email'] ?: \App\Support\Brand::supportEmail();

        return [
            'alamat'   => $k['alamat'],
            'email'    => $email,
            'telepon'  => $k['telepon'],
            'wa'       => $wa,
            'wa_url'   => $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode((string) $k['pesan_whatsapp']) : null,
            'jam'      => $k['jam_layanan'],
            'peta'     => $k['maps_url'],
        ];
    }
}
