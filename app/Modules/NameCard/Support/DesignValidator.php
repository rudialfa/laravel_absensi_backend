<?php

namespace App\Modules\NameCard\Support;

use Illuminate\Validation\ValidationException;

/**
 * Membersihkan dan memeriksa desain dari editor. Hanya properti yang dikenal
 * yang disimpan. Aturan QR dijaga di sini, bukan hanya di browser.
 */
class DesignValidator
{
    private const TYPES = ['rect', 'ellipse', 'curve', 'text', 'photo', 'logo', 'image', 'qr'];

    public function clean(mixed $d): array
    {
        if (! is_array($d) || ! is_array($d['sides'] ?? null)) {
            $this->fail('Format desain tidak valid.');
        }

        $w = $this->num($d['w'] ?? null, 40, 110);
        $h = $this->num($d['h'] ?? null, 40, 110);
        $out = ['v' => 1, 'w' => $w, 'h' => $h, 'theme' => [], 'sides' => []];

        foreach (['primary', 'accent', 'text'] as $key) {
            $out['theme'][$key] = $this->color($d['theme'][$key] ?? null, false);
        }

        $qrCount = 0;
        foreach (['front', 'back'] as $side) {
            $els = $d['sides'][$side]['els'] ?? [];
            if (! is_array($els) || count($els) > 60) {
                $this->fail('Maksimal 60 komponen per sisi.');
            }

            $clean = array_map(fn ($e) => $this->element($e), array_values($els));
            $qrCount += $this->checkQr($clean, $w, $h);
            $out['sides'][$side] = [
                'bg' => $this->color($d['sides'][$side]['bg'] ?? '#ffffff'),
                'els' => $clean,
            ];
        }

        if ($qrCount < 1) {
            $this->fail('Kartu harus punya QR code.');
        }

        return $out;
    }

    /**
     * Paket Gratis: hanya warna tema yang diterima, susunan & isi tetap dari desain tersimpan.
     */
    public function mergeColors(array $old, mixed $new): array
    {
        $theme = is_array($new) && is_array($new['theme'] ?? null) ? $new['theme'] : null;

        return $this->clean(['theme' => $theme ?? ($old['theme'] ?? null)] + $old);
    }

    /**
     * Paket Basic: logo, foto, warna, dan teks boleh diubah; letak, ukuran, jumlah, dan urutan komponen tetap.
     * Logo perusahaan boleh diganti gambar unggahan (tetap di kotak yang sama).
     */
    public function mergeContent(array $old, mixed $new): array
    {
        if (! is_array($new) || ! is_array($new['sides'] ?? null)) {
            $this->fail('Format desain tidak valid.');
        }

        $out = $old;
        if (is_array($new['theme'] ?? null)) {
            $out['theme'] = $new['theme'];
        }

        foreach (['front', 'back'] as $side) {
            $lama = $old['sides'][$side]['els'] ?? [];
            $baru = $new['sides'][$side]['els'] ?? null;
            if (! is_array($baru) || count($baru) !== count($lama)) {
                $this->fail('Di paket Basic komponen kartu tidak bisa ditambah atau dihapus. Gunakan paket Premium untuk bebas desain.');
            }
            $baru = array_values($baru);
            if (array_key_exists('bg', $new['sides'][$side] ?? [])) {
                $out['sides'][$side]['bg'] = $new['sides'][$side]['bg'];
            }

            foreach (array_values($lama) as $i => $o) {
                $n = is_array($baru[$i] ?? null) ? $baru[$i] : [];
                $t = $n['t'] ?? null;
                $gantiLogo = in_array($o['t'], ['logo', 'image'], true) && $t === 'image';
                if ($t !== $o['t'] && ! $gantiLogo) {
                    $this->fail('Di paket Basic susunan komponen tidak bisa diubah.');
                }

                $r = $o;
                if (array_key_exists('fill', $o) && array_key_exists('fill', $n)) {
                    $r['fill'] = $n['fill'];
                }
                if (in_array($o['t'], ['photo', 'image', 'rect'], true) && array_key_exists('r', $n)) {
                    $r['r'] = $n['r'];
                }
                if ($o['t'] === 'text') {
                    foreach (['text', 'size', 'weight', 'align', 'upper'] as $k) {
                        if (array_key_exists($k, $n)) {
                            $r[$k] = $n[$k];
                        }
                    }
                }
                if ($gantiLogo) {
                    $r = ['t' => 'image', 'x' => $o['x'], 'y' => $o['y'], 'w' => $o['w'], 'h' => $o['h'], 'r' => $n['r'] ?? ($o['r'] ?? 0), 'src' => $n['src'] ?? null];
                }
                $out['sides'][$side]['els'][$i] = $r;
            }
        }

        return $this->clean($out);
    }

    private function element(mixed $e): array
    {
        $type = is_array($e) ? ($e['t'] ?? null) : null;
        if (! in_array($type, self::TYPES, true)) {
            $this->fail('Ada komponen yang tidak dikenal.');
        }

        $out = [
            't' => $type,
            'x' => $this->num($e['x'] ?? null, -200, 200),
            'y' => $this->num($e['y'] ?? null, -200, 200),
            'w' => $this->num($e['w'] ?? null, 0.2, 300),
            'h' => $this->num($e['h'] ?? null, 0.2, 300),
        ];

        if (in_array($type, ['rect', 'ellipse', 'curve', 'text'], true)) {
            $out['fill'] = $this->color($e['fill'] ?? '$text');
            $out['opacity'] = $this->num($e['opacity'] ?? 1, 0, 1);
        }
        if (in_array($type, ['rect', 'photo', 'image'], true)) {
            $out['r'] = $this->num($e['r'] ?? 0, 0, 100);
        }
        if ($type === 'text') {
            $text = $e['text'] ?? '';
            if (! is_string($text) || mb_strlen($text) > 300) {
                $this->fail('Teks maksimal 300 karakter.');
            }
            $out['text'] = $text;
            $out['size'] = $this->num($e['size'] ?? 3, 1.2, 20);
            $out['weight'] = in_array($e['weight'] ?? 400, [400, 600, 700], true) ? ($e['weight'] ?? 400) : 400;
            $out['align'] = in_array($e['align'] ?? 'left', ['left', 'center', 'right'], true) ? ($e['align'] ?? 'left') : 'left';
            $out['lines'] = (int) $this->num($e['lines'] ?? 1, 1, 8);
            $out['upper'] = (bool) ($e['upper'] ?? false);
        }
        if ($type === 'curve') {
            $out['pts'] = $this->points($e['pts'] ?? null);
            $out['mode'] = in_array($e['mode'] ?? null, ['down', 'up', 'line'], true) ? $e['mode'] : 'down';
            $out['thick'] = $this->num($e['thick'] ?? 1, 0.2, 10);
        }
        if ($type === 'image') {
            $src = $e['src'] ?? '';
            $base = CardStorage::url('name-card/');
            if (! is_string($src) || ! preg_match('#^'.preg_quote($base, '#').'[A-Za-z0-9/_-]+\.(png|jpe?g|webp)$#D', $src)) {
                $this->fail('Gambar harus diunggah lewat editor.');
            }
            $out['src'] = $src;
        }

        return $out;
    }

    /** Titik lengkungan: 2-12 titik, nilai 0..1, urut dari kiri (0) ke kanan (1). */
    private function points(mixed $pts): array
    {
        if (! is_array($pts) || ! array_is_list($pts) || count($pts) < 2 || count($pts) > 12) {
            $this->fail('Lengkungan harus punya 2 sampai 12 titik.');
        }

        $out = [];
        $prev = -1.0;
        foreach ($pts as $p) {
            $x = is_array($p) ? ($p[0] ?? null) : null;
            $y = is_array($p) ? ($p[1] ?? null) : null;
            $this->num($x, 0, 1);
            $this->num($y, 0, 1);
            $x = round((float) $x, 3);
            if ($x <= $prev) {
                $this->fail('Urutan titik lengkungan tidak valid.');
            }
            $out[] = [$x, round((float) $y, 3)];
            $prev = $x;
        }
        if ($out[0][0] !== 0.0 || $prev !== 1.0) {
            $this->fail('Titik ujung lengkungan harus di tepi.');
        }

        return $out;
    }

    private function checkQr(array $els, float $w, float $h): int
    {
        $min = (float) config('namecard.qr_min_mm');
        $count = 0;

        foreach ($els as $i => $q) {
            if ($q['t'] !== 'qr') {
                continue;
            }
            $count++;

            if (abs($q['w'] - $q['h']) > 0.05 || $q['w'] < $min - 0.01) {
                $this->fail("QR code harus persegi dan minimal {$min} mm.");
            }
            if ($q['x'] < 0 || $q['y'] < 0 || $q['x'] + $q['w'] > $w + 0.01 || $q['y'] + $q['h'] > $h + 0.01) {
                $this->fail('QR code tidak boleh keluar dari kartu.');
            }
            foreach (array_slice($els, $i + 1) as $o) {
                // Garis lengkungan melebar setengah tebalnya keluar dari kotak.
                $pad = ($o['mode'] ?? null) === 'line' ? $o['thick'] / 2 : 0;
                if ($o['x'] - $pad < $q['x'] + $q['w'] && $o['x'] + $o['w'] + $pad > $q['x']
                    && $o['y'] - $pad < $q['y'] + $q['h'] && $o['y'] + $o['h'] + $pad > $q['y']) {
                    $this->fail('Ada komponen yang menutupi QR code. Pilih komponen itu, lalu klik "Ke belakang" atau geser.');
                }
            }
        }

        return $count;
    }

    private function num(mixed $v, float $min, float $max): float
    {
        if (! is_int($v) && ! is_float($v) || $v < $min || $v > $max) {
            $this->fail('Ada ukuran atau posisi yang tidak valid.');
        }

        return round((float) $v, 2);
    }

    private function color(mixed $v, bool $allowTheme = true): string
    {
        $pattern = $allowTheme ? '/^(#[0-9a-f]{6}|\$(primary|accent|text))$/iD' : '/^#[0-9a-f]{6}$/iD';
        if (! is_string($v) || ! preg_match($pattern, $v)) {
            $this->fail('Ada warna yang tidak valid.');
        }

        return $v;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['design' => [$message]]);
    }
}