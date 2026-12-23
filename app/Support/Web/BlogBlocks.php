<?php

namespace App\Support\Web;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * B2: isi artikel blog berupa blok berurutan (teks, judul, gambar, galeri, kutipan, video YouTube).
 * Contoh: gambar → teks → gambar → teks → galeri → teks.
 *
 * Bentuk tersimpan (kolom blog_posts.blocks, JSON):
 *   ['type' => 'text',    'html' => '<p>..</p>']
 *   ['type' => 'heading', 'text' => '..', 'level' => 2|3]
 *   ['type' => 'image',   'src' => 'image/blog/...', 'caption' => '..', 'alt' => '..', 'wide' => bool]
 *   ['type' => 'gallery', 'items' => [['src' => 'image/blog/..'], ...], 'caption' => '..']
 *   ['type' => 'quote',   'text' => '..', 'by' => '..']
 *   ['type' => 'video',   'youtube' => '<id 11 huruf>', 'caption' => '..']
 */
class BlogBlocks
{
    public const FOLDER = 'image/blog';
    public const JENIS = ['text' => 'Teks', 'heading' => 'Subjudul', 'image' => 'Gambar', 'gallery' => 'Galeri', 'quote' => 'Kutipan', 'video' => 'Video YouTube'];
    public const MAKS_BLOK = 60;
    public const MAKS_GALERI = 12;
    public const GAMBAR_MAKS_KB = 4096;

    /**
     * Periksa blok dari editor. File baru: $gambar[uid] (blok gambar) dan $galeri[uid][] (blok galeri).
     * Gambar lama hanya boleh dipakai ulang bila memang milik artikel ini ($gambarLama).
     * Tidak menyimpan file apa pun; mengembalikan [blok, daftar file tertunda].
     *
     * @return array{0: array, 1: array<int, array{0: string, 1: UploadedFile, 2: ?int}>} blok, [uid, file, indeks galeri]
     */
    public static function periksa(array $mentah, array $gambar, array $galeri, array $gambarLama): array
    {
        $salah = [];
        $blok = [];
        $tunda = [];
        if (count($mentah) > self::MAKS_BLOK) {
            $salah['blocks'] = 'Maksimal ' . self::MAKS_BLOK . ' blok per artikel.';
        }

        foreach (array_values($mentah) as $i => $b) {
            if (! is_array($b)) {
                continue;
            }
            $no = $i + 1;
            $uid = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($b['uid'] ?? ''));
            $jenis = (string) ($b['type'] ?? '');
            $nama = (self::JENIS[$jenis] ?? 'Blok') . " (blok ke-{$no})";
            $ket = mb_substr((string) SiteContent::teks($b['caption'] ?? null), 0, 200) ?: null;

            switch ($jenis) {
                case 'text':
                    $html = HtmlBersih::bersihkan(is_string($b['html'] ?? null) ? $b['html'] : null);
                    if ($html === null) {
                        break; // blok teks kosong dilewati
                    }
                    if (mb_strlen($html) > 30000) {
                        $salah['blocks'] = "{$nama}: terlalu panjang, pecah menjadi beberapa blok teks.";
                    }
                    $blok[] = ['type' => 'text', 'html' => $html];
                    break;

                case 'heading':
                    $t = SiteContent::teks($b['text'] ?? null);
                    if ($t === null) {
                        break;
                    }
                    if (mb_strlen($t) > 160) {
                        $salah['blocks'] = "{$nama}: maksimal 160 huruf.";
                    }
                    $blok[] = ['type' => 'heading', 'text' => $t, 'level' => (int) ($b['level'] ?? 2) === 3 ? 3 : 2];
                    break;

                case 'quote':
                    $t = SiteContent::teks($b['text'] ?? null);
                    if ($t === null) {
                        break;
                    }
                    if (mb_strlen($t) > 600) {
                        $salah['blocks'] = "{$nama}: maksimal 600 huruf.";
                    }
                    $blok[] = ['type' => 'quote', 'text' => $t, 'by' => mb_substr((string) SiteContent::teks($b['by'] ?? null), 0, 120) ?: null];
                    break;

                case 'video':
                    $u = SiteContent::teks($b['url'] ?? ($b['youtube'] ?? null));
                    if ($u === null) {
                        break;
                    }
                    $id = self::youtube($u);
                    if ($id === null) {
                        $salah['blocks'] = "{$nama}: tautan YouTube tidak dikenali (contoh https://youtu.be/xxxxxxxxxxx).";
                        break;
                    }
                    $blok[] = ['type' => 'video', 'youtube' => $id, 'caption' => $ket];
                    break;

                case 'image':
                    $f = $gambar[$uid] ?? null;
                    $src = is_string($b['src'] ?? null) ? $b['src'] : null;
                    $item = ['type' => 'image', 'src' => null, 'caption' => $ket,
                        'alt' => mb_substr((string) SiteContent::teks($b['alt'] ?? null), 0, 160) ?: null, 'wide' => ! empty($b['wide'])];
                    if ($f instanceof UploadedFile) {
                        if ($e = self::cekBerkas($f)) {
                            $salah['blocks'] = "{$nama}: {$e}";
                        }
                        $tunda[] = [count($blok), $f, null];
                    } elseif ($src !== null && in_array($src, $gambarLama, true)) {
                        $item['src'] = $src;
                    } else {
                        $salah['blocks'] = "{$nama}: belum ada gambarnya. Pilih gambar atau hapus bloknya.";
                    }
                    $blok[] = $item;
                    break;

                case 'gallery':
                    $item = ['type' => 'gallery', 'items' => [], 'caption' => $ket];
                    foreach ((array) ($b['items'] ?? []) as $g) {
                        $s = is_array($g) ? ($g['src'] ?? null) : $g;
                        if (is_string($s) && in_array($s, $gambarLama, true)) {
                            $item['items'][] = ['src' => $s];
                        }
                    }
                    foreach (array_values(array_filter((array) ($galeri[$uid] ?? []), fn ($f) => $f instanceof UploadedFile)) as $f) {
                        if ($e = self::cekBerkas($f)) {
                            $salah['blocks'] = "{$nama}: {$e}";
                        }
                        $tunda[] = [count($blok), $f, count($item['items'])];
                        $item['items'][] = ['src' => null];
                    }
                    if (! $item['items']) {
                        $salah['blocks'] = "{$nama}: belum ada gambarnya. Pilih gambar atau hapus bloknya.";
                    } elseif (count($item['items']) > self::MAKS_GALERI) {
                        $salah['blocks'] = "{$nama}: maksimal " . self::MAKS_GALERI . ' gambar.';
                    }
                    $blok[] = $item;
                    break;

                default:
                    $salah['blocks'] = "Blok ke-{$no}: jenis blok tidak dikenal.";
            }
        }

        if ($salah) {
            throw ValidationException::withMessages($salah);
        }

        return [$blok, $tunda];
    }

    /** Simpan file tertunda ke public/image/blog lalu isi src di blok. Mengembalikan [blok, file baru]. */
    public static function simpanTertunda(array $blok, array $tunda, string $awalan): array
    {
        $baru = [];
        foreach ($tunda as [$i, $f, $g]) {
            $p = SiteContent::simpanBerkas($f, $awalan, self::FOLDER);
            $baru[] = $p;
            if ($g === null) {
                $blok[$i]['src'] = $p;
            } else {
                $blok[$i]['items'][$g]['src'] = $p;
            }
        }

        return [$blok, $baru];
    }

    /** Semua path gambar yang dipakai blok. */
    public static function gambar(?array $blok): array
    {
        $p = [];
        foreach ((array) $blok as $b) {
            if (($b['type'] ?? '') === 'image' && ! empty($b['src'])) {
                $p[] = $b['src'];
            }
            if (($b['type'] ?? '') === 'gallery') {
                foreach ((array) ($b['items'] ?? []) as $g) {
                    if (! empty($g['src'])) {
                        $p[] = $g['src'];
                    }
                }
            }
        }

        return array_values(array_unique($p));
    }

    public static function ringkasan(?array $blok, int $batas = 220): string
    {
        foreach ((array) $blok as $b) {
            if (($b['type'] ?? '') === 'text') {
                $t = HtmlBersih::teks($b['html'] ?? '', $batas);
                if ($t !== '') {
                    return $t;
                }
            }
        }

        return '';
    }

    public static function jumlahKata(?array $blok): int
    {
        $n = 0;
        foreach ((array) $blok as $b) {
            $t = match ($b['type'] ?? '') {
                'text' => HtmlBersih::teks($b['html'] ?? ''),
                'heading', 'quote' => (string) ($b['text'] ?? ''),
                default => '',
            };
            $n += $t === '' ? 0 : count(preg_split('/\s+/u', $t));
        }

        return $n;
    }

    public static function punyaIsi(?array $blok): bool
    {
        foreach ((array) $blok as $b) {
            if (in_array($b['type'] ?? '', ['text', 'image', 'gallery', 'video'], true)) {
                return true;
            }
        }

        return false;
    }

    public static function youtube(string $u): ?string
    {
        if (preg_match('/^[A-Za-z0-9_\-]{11}$/', $u)) {
            return $u;
        }
        if (preg_match('#^https?://(www\.|m\.)?(youtube\.com/(watch\?(.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_\-]{11})#i', $u, $m)) {
            return $m[5];
        }

        return null;
    }

    private static function cekBerkas(UploadedFile $f): ?string
    {
        if (! $f->isValid()) {
            return 'gambar gagal diunggah, coba lagi.';
        }
        if (! in_array(strtolower($f->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)
            || ! in_array($f->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return 'gambar harus JPG, PNG, atau WEBP.';
        }
        if ($f->getSize() > self::GAMBAR_MAKS_KB * 1024) {
            return 'ukuran gambar maksimal 4 MB.';
        }

        return null;
    }
}
