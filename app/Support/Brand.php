<?php

namespace App\Support;

use App\Models\SystemSetting;
use Throwable;

/**
 * B1: identitas aplikasi (nama, tagline, logo, ikon, favicon, warna) - satu sumber untuk web, website, dan aplikasi HP.
 * Disimpan di system_settings (kunci app_name dipakai bersama halaman Pengaturan Sistem).
 * Diatur dari superadmin: menu Sistem > Identitas Aplikasi. Dibaca aplikasi HP lewat GET /api/public/branding.
 */
class Brand
{
    public const NAMA_BAWAAN = 'Absen Pintar';
    public const TAGLINE_BAWAAN = 'Absensi pintar untuk perusahaan, sekolah, dan pesantren.';

    /** Warna bawaan = AppColors / TpqColor di aplikasi Flutter. */
    public const WARNA = [
        'color_primary'        => ['#1E40AF', 'Warna utama', 'Tombol, tautan, menu aktif'],
        'color_primary_dark'   => ['#0E2D6B', 'Warna utama gelap', 'Ujung gradasi, kepala halaman'],
        'color_primary_mid'    => ['#0E5CA9', 'Warna utama tengah', 'Hover, gradasi tengah'],
        'color_accent'         => ['#60A5FA', 'Warna aksen', 'Titik, progres, sorotan'],
        'color_pesantren'      => ['#1D9E75', 'Warna pesantren', 'Tema pondok & santri'],
        'color_pesantren_dark' => ['#0F6E56', 'Warna pesantren gelap', 'Gradasi tema pondok'],
    ];

    /** Gambar: kunci => [label, keterangan, fallback asset]. */
    public const GAMBAR = [
        'brand_logo'       => ['Logo (latar terang)', 'PNG/JPG/WebP, lebar disarankan 400 px, latar transparan', 'backend/asset/img/absen.svg'],
        'brand_logo_white' => ['Logo (latar gelap / biru)', 'Versi putih untuk halaman login & kepala website', 'backend/asset/img/absen-fill.svg'],
        'brand_icon'       => ['Ikon aplikasi', 'PNG persegi minimal 512 x 512 px (ikon HP & logo kecil)', null],
        'brand_favicon'    => ['Favicon', 'PNG persegi minimal 32 x 32 px (ikon tab browser)', null],
    ];

    public const FOLDER = 'image/brand';

    private static ?array $memo = null;

    public static function lupakan(): void
    {
        self::$memo = null;
    }

    /** Semua nilai mentah (path gambar relatif folder public). */
    public static function mentah(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }
        $d = [
            'app_name'      => null,
            'brand_tagline' => null,
            'brand_version' => '1',
            'support_email' => null,
            'support_whatsapp' => null,
        ];
        foreach (self::WARNA as $k => $w) {
            $d[$k] = $w[0];
        }
        foreach (array_keys(self::GAMBAR) as $k) {
            $d[$k] = null;
        }
        try {
            foreach ($d as $k => $bawaan) {
                $d[$k] = SystemSetting::get($k, $bawaan) ?? $bawaan;
            }
        } catch (Throwable) {
            // tabel belum ada (instalasi baru / migrasi) -> pakai bawaan
        }
        foreach (array_keys(self::WARNA) as $k) {
            if (!self::warnaValid((string) $d[$k])) {
                $d[$k] = self::WARNA[$k][0];
            }
            $d[$k] = strtoupper((string) $d[$k]);
        }

        return self::$memo = $d;
    }

    public static function name(): string
    {
        $n = trim((string) (self::mentah()['app_name'] ?? ''));

        return $n !== '' ? $n : self::NAMA_BAWAAN;
    }

    /** Singkatan 2 huruf untuk sidebar kecil, mis. "Absen Pintar" -> "AP". */
    public static function initials(): string
    {
        $kata = preg_split('/\s+/', self::name(), -1, PREG_SPLIT_NO_EMPTY) ?: ['A'];
        $s = count($kata) > 1 ? mb_substr($kata[0], 0, 1) . mb_substr($kata[1], 0, 1) : mb_substr($kata[0], 0, 2);

        return mb_strtoupper($s);
    }

    public static function tagline(): string
    {
        $t = trim((string) (self::mentah()['brand_tagline'] ?? ''));

        return $t !== '' ? $t : self::TAGLINE_BAWAAN;
    }

    public static function version(): int
    {
        return max(1, (int) (self::mentah()['brand_version'] ?? 1));
    }

    public static function color(string $kunci): string
    {
        return self::mentah()[$kunci] ?? (self::WARNA[$kunci][0] ?? '#1E40AF');
    }

    public static function colors(): array
    {
        $c = [];
        foreach (array_keys(self::WARNA) as $k) {
            $c[substr($k, 6)] = self::color($k);
        }

        return $c; // primary, primary_dark, primary_mid, accent, pesantren, pesantren_dark
    }

    /** URL gambar; null bila belum diunggah dan tidak ada cadangan. $absolut untuk API & meta. */
    public static function image(string $kunci, bool $absolut = false): ?string
    {
        $p = self::mentah()[$kunci] ?? null;
        if ($p && is_file(public_path($p))) {
            $url = '/' . ltrim($p, '/') . '?v=' . self::version();
        } else {
            $cadangan = self::GAMBAR[$kunci][2] ?? null;
            if (!$cadangan && $kunci === 'brand_favicon') {
                return self::image('brand_icon', $absolut);
            }
            if (!$cadangan && $kunci === 'brand_icon') {
                return self::image('brand_logo', $absolut);
            }
            if (!$cadangan) {
                return null;
            }
            $url = '/' . $cadangan;
        }

        return $absolut ? url($url) : $url;
    }

    public static function logo(bool $absolut = false): ?string
    {
        return self::image('brand_logo', $absolut);
    }

    public static function logoWhite(bool $absolut = false): ?string
    {
        return self::image('brand_logo_white', $absolut);
    }

    public static function uploaded(string $kunci): bool
    {
        $p = self::mentah()[$kunci] ?? null;

        return $p && is_file(public_path($p));
    }

    public static function supportEmail(): ?string
    {
        return self::mentah()['support_email'] ?: null;
    }

    public static function supportWhatsapp(): ?string
    {
        return self::mentah()['support_whatsapp'] ?: null;
    }

    public static function warnaValid(string $v): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $v);
    }

    /** "#1E40AF" -> "30, 64, 175" untuk rgba(). */
    public static function rgb(string $hex): string
    {
        $h = ltrim($hex, '#');

        return hexdec(substr($h, 0, 2)) . ', ' . hexdec(substr($h, 2, 2)) . ', ' . hexdec(substr($h, 4, 2));
    }

    /** Campur warna dengan putih (0..1) untuk latar lembut, mis. tint(primary, .9). */
    public static function tint(string $hex, float $putih): string
    {
        $h = ltrim($hex, '#');
        $out = '#';
        foreach ([0, 2, 4] as $i) {
            $c = hexdec(substr($h, $i, 2));
            $out .= str_pad(dechex((int) round($c + (255 - $c) * $putih)), 2, '0', STR_PAD_LEFT);
        }

        return strtoupper($out);
    }

    /** Data untuk aplikasi HP & website (URL absolut). */
    public static function forApi(): array
    {
        return [
            'name'      => self::name(),
            'initials'  => self::initials(),
            'tagline'   => self::tagline(),
            'logo'      => self::logo(true),
            'logo_white' => self::logoWhite(true),
            'icon'      => self::uploaded('brand_icon') ? self::image('brand_icon', true) : null,
            'favicon'   => self::image('brand_favicon', true),
            'colors'    => self::colors(),
            'support'   => ['email' => self::supportEmail(), 'whatsapp' => self::supportWhatsapp()],
            'version'   => self::version(),
        ];
    }

    /**
     * Simpan pengaturan (tanpa audit; controller yang mencatat audit). Kembalikan kunci yang berubah.
     * $data: app_name, brand_tagline, color_* ; gambar diurus terpisah lewat simpanGambar / hapusGambar.
     */
    public static function simpan(array $data): array
    {
        $boleh = array_merge(['app_name', 'brand_tagline'], array_keys(self::WARNA));
        $baru = [];
        foreach ($boleh as $k) {
            if (!array_key_exists($k, $data)) {
                continue;
            }
            $v = $data[$k];
            if (str_starts_with($k, 'color_')) {
                $v = strtoupper(trim((string) $v));
                if (!self::warnaValid($v)) {
                    throw new \InvalidArgumentException("Warna {$k} tidak valid (format #RRGGBB).");
                }
            } else {
                $v = trim((string) $v);
                $v = $v === '' ? null : mb_substr($v, 0, $k === 'app_name' ? 100 : 160);
            }
            $baru[$k] = $v;
        }
        $lama = self::mentah();
        $berubah = array_filter($baru, fn ($v, $k) => (string) ($lama[$k] ?? '') !== (string) ($v ?? ''), ARRAY_FILTER_USE_BOTH);
        if ($berubah) {
            SystemSetting::setMany($berubah + ['brand_version' => (string) (self::version() + 1)]);
            self::segarkan();
        }

        return array_keys($berubah);
    }

    /** Simpan file gambar ke public/image/brand, hapus file lama. */
    public static function simpanGambar(string $kunci, \Illuminate\Http\UploadedFile $file): string
    {
        if (!array_key_exists($kunci, self::GAMBAR)) {
            throw new \InvalidArgumentException('Jenis gambar tidak dikenal.');
        }
        $folder = public_path(self::FOLDER);
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $ext = in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) ? $ext : 'png';
        $nama = str_replace('brand_', '', $kunci) . '-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $file->move($folder, $nama);
        $lama = self::mentah()[$kunci] ?? null;
        $baru = self::FOLDER . '/' . $nama;
        SystemSetting::setMany([$kunci => $baru, 'brand_version' => (string) (self::version() + 1)]);
        self::hapusFile($lama);
        self::segarkan();

        return $baru;
    }

    public static function hapusGambar(string $kunci): void
    {
        $lama = self::mentah()[$kunci] ?? null;
        if (!$lama) {
            return;
        }
        SystemSetting::setMany([$kunci => null, 'brand_version' => (string) (self::version() + 1)]);
        self::hapusFile($lama);
        self::segarkan();
    }

    /** Kembalikan semua warna ke bawaan. */
    public static function resetWarna(): array
    {
        $bawaan = [];
        foreach (self::WARNA as $k => $w) {
            $bawaan[$k] = $w[0];
        }

        return self::simpan($bawaan);
    }

    private static function hapusFile(?string $rel): void
    {
        if ($rel && str_starts_with($rel, self::FOLDER . '/')) {
            $p = public_path($rel);
            if (is_file($p)) {
                @unlink($p);
            }
        }
    }

    private static function segarkan(): void
    {
        try {
            SystemSetting::flushCache();
        } catch (Throwable) {
        }
        self::lupakan();
        config(['app.name' => self::name()]);
    }

    /**
     * CSS untuk semua halaman web: variabel --brand-* + penimpa warna ungu bawaan tema Stisla (#6777ef).
     */
    public static function css(): string
    {
        $p = self::color('color_primary');
        $d = self::color('color_primary_dark');
        $m = self::color('color_primary_mid');
        $a = self::color('color_accent');
        $g = self::color('color_pesantren');
        $gd = self::color('color_pesantren_dark');
        $rgb = self::rgb($p);
        $t1 = self::tint($p, .9);
        $t2 = self::tint($p, .82);

        return <<<CSS
:root{--brand-primary:{$p};--brand-primary-dark:{$d};--brand-primary-mid:{$m};--brand-accent:{$a};--brand-pesantren:{$g};--brand-pesantren-dark:{$gd};--brand-primary-rgb:{$rgb};--brand-tint:{$t1};
--primary:{$p};--primary-dark:{$d};--primary-light:{$t1};--c-primary:{$p};--c-primary-dk:{$d};--c-primary-bg:{$t1};}
a{color:{$p}}a:hover{color:{$d}}
.navbar-bg{background:linear-gradient(135deg,{$p},{$d})!important}
.bg-primary{background-color:{$p}!important}.text-primary{color:{$p}!important}.border-primary{border-color:{$p}!important}
.btn-primary,.btn-primary.disabled,.btn-primary:disabled{background-color:{$p}!important;border-color:{$p}!important;box-shadow:0 2px 6px rgba({$rgb},.35)!important}
.btn-primary:hover,.btn-primary:focus,.btn-primary:active,.btn-primary:not(:disabled):not(.disabled):active{background-color:{$d}!important;border-color:{$d}!important}
.btn-outline-primary{color:{$p}!important;border-color:{$p}!important}.btn-outline-primary:hover{background-color:{$p}!important;color:#fff!important}
.badge-primary{background-color:{$p}!important}.alert-primary{background-color:{$p}!important}
.main-sidebar .sidebar-menu li.active a,.main-sidebar .sidebar-menu li a:hover,.main-sidebar .sidebar-menu li ul.dropdown-menu li.active>a,.main-sidebar .sidebar-menu li ul.dropdown-menu li a:hover{color:{$p}!important;background-color:{$t1}!important}
.main-sidebar .sidebar-menu li.active a i,.main-sidebar .sidebar-menu li a:hover i{color:{$p}!important}
.main-sidebar .sidebar-brand a{color:{$d}}
.nav-pills .nav-item .nav-link.active,.nav-pills .nav-link.active{background-color:{$p}!important;box-shadow:0 2px 6px rgba({$rgb},.35)!important}
.nav-pills .nav-item .nav-link{color:{$p}}
.page-item.active .page-link{background-color:{$p}!important;border-color:{$p}!important}.page-link{color:{$p}}
.custom-control-input:checked~.custom-control-label::before{background-color:{$p}!important;border-color:{$p}!important}
.custom-switch-input:checked~.custom-switch-indicator{background:{$p}!important}
.card.card-primary{border-top-color:{$p}!important}
.form-control:focus,.custom-select:focus{border-color:{$p}!important;box-shadow:0 0 0 .15rem rgba({$rgb},.15)!important}
.dropdown-item.active,.dropdown-item:active{background-color:{$p}!important}
.section .section-title:before{background-color:{$p}!important}
.selectgroup-input:checked+.selectgroup-button{background-color:{$p}!important;border-color:{$p}!important}
.progress-bar{background-color:{$p}}
.text-pesantren{color:{$g}!important}.bg-pesantren{background-color:{$g}!important}
.brand-tint{background-color:{$t2}}
CSS;
    }
}
