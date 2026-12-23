<?php

namespace App\Support\Web;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * B2: isi website yang diubah superadmin (tabel site_contents, satu baris per bagian, kolom content = JSON).
 * Isian yang kosong memakai isi bawaan dari SiteContentSchema::bawaan().
 */
class SiteContent
{
    public const FOLDER = 'image/web';
    private const GAMBAR_MAKS_KB = 3072;

    private static ?array $memo = null;

    /** Isi tersimpan (mentah) semua bagian. */
    public static function tersimpan(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }
        $hasil = [];
        try {
            if (Schema::hasTable('site_contents')) {
                foreach (DB::table('site_contents')->get(['section', 'content']) as $r) {
                    $hasil[$r->section] = json_decode((string) $r->content, true) ?: [];
                }
            }
        } catch (Throwable) {
        }

        return self::$memo = $hasil;
    }

    public static function lupakan(): void
    {
        self::$memo = null;
    }

    /** Isi siap pakai satu bagian (tersimpan, atau bawaan bila kosong). */
    public static function get(string $bagian): array
    {
        $bawaan = SiteContentSchema::bawaan()[$bagian] ?? null;
        if ($bawaan === null) {
            throw new InvalidArgumentException("Bagian website tidak dikenal: {$bagian}");
        }
        $simpan = self::tersimpan()[$bagian] ?? [];
        $hasil = [];
        foreach ($bawaan as $k => $v) {
            $isi = $simpan[$k] ?? null;
            $hasil[$k] = self::kosong($isi) ? $v : $isi;
        }

        return $hasil;
    }

    public static function nilai(string $bagian, string $kunci, $bawaan = null)
    {
        return self::get($bagian)[$kunci] ?? $bawaan;
    }

    /** URL penuh gambar isian bertipe image (null bila belum diunggah). */
    public static function gambar(string $bagian, string $kunci): ?string
    {
        $p = self::get($bagian)[$kunci] ?? null;

        return is_string($p) && $p !== '' && is_file(public_path($p)) ? asset($p) : null;
    }

    /** Apakah bagian sudah pernah diubah (ada baris tersimpan)? */
    public static function diubah(string $bagian): bool
    {
        return ! empty(self::tersimpan()[$bagian]);
    }

    public static function terakhirDiubah(): array
    {
        try {
            return DB::table('site_contents')->pluck('updated_at', 'section')->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Periksa & rapikan isian dari formulir. $masuk = request('f'), $berkas = file per kunci, $hapus = kunci gambar yang dihapus.
     * Mengembalikan isi baru lengkap (semua kunci). Melempar ValidationException bila ada yang salah.
     *
     * @param array<string, UploadedFile|null> $berkas
     */
    public static function rapikan(string $bagian, array $masuk, array $berkas = [], array $hapus = []): array
    {
        $skema = SiteContentSchema::bagian()[$bagian][2] ?? null;
        if ($skema === null) {
            throw new InvalidArgumentException("Bagian website tidak dikenal: {$bagian}");
        }
        $lama = self::tersimpan()[$bagian] ?? [];
        $salah = [];
        $hasil = [];

        foreach ($skema as $k => $d) {
            [$jenis, $label] = $d;
            $v = $masuk[$k] ?? null;
            $err = "f.{$k}";
            switch ($jenis) {
                case 'text':
                case 'textarea':
                    $v = self::teks($v);
                    if ($v !== null && mb_strlen($v) > $d[2]) {
                        $salah[$err] = "{$label}: maksimal {$d[2]} huruf.";
                    }
                    if ($v !== null && $k === 'email_notifikasi' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $salah[$err] = "{$label}: alamat email tidak valid.";
                    }
                    if ($v !== null && $k === 'whatsapp' && ! preg_match('/^\+?[0-9 \-]{8,20}$/', $v)) {
                        $salah[$err] = "{$label}: hanya angka, contoh 0812xxxx atau 62812xxxx.";
                    }
                    if ($v !== null && $k === 'email' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $salah[$err] = "{$label}: alamat email tidak valid.";
                    }
                    if ($v !== null && $k === 'ga_id' && ! preg_match('/^(G|UA|GT|AW)-[A-Z0-9\-]{4,20}$/i', $v)) {
                        $salah[$err] = "{$label}: format seperti G-ABC123XYZ.";
                    }
                    $hasil[$k] = $v;
                    break;
                case 'url':
                    $v = self::teks($v);
                    if ($v !== null && (mb_strlen($v) > 500 || ! preg_match('#^https?://[^\s"\'<>]+$#i', $v))) {
                        $salah[$err] = "{$label}: harus alamat lengkap diawali https://";
                    }
                    $hasil[$k] = $v;
                    break;
                case 'html':
                    $v = HtmlBersih::bersihkan(is_string($v) ? $v : null);
                    if ($v !== null && mb_strlen($v) > 20000) {
                        $salah[$err] = "{$label}: terlalu panjang (maks. 20.000 karakter).";
                    }
                    $hasil[$k] = $v;
                    break;
                case 'list':
                    $baris = array_values(array_filter(array_map([self::class, 'teks'], (array) $v), fn ($x) => $x !== null));
                    if (count($baris) > $d[3]) {
                        $salah[$err] = "{$label}: maksimal {$d[3]} baris.";
                    }
                    foreach ($baris as $x) {
                        if (mb_strlen($x) > $d[2]) {
                            $salah[$err] = "{$label}: tiap baris maksimal {$d[2]} huruf.";
                        }
                    }
                    $hasil[$k] = $baris ?: null;
                    break;
                case 'items':
                case 'faq':
                    [$a, $b, $ma, $mb, $la, $lb] = $jenis === 'faq'
                        ? ['tanya', 'jawab', 200, 1500, 'pertanyaan', 'jawaban']
                        : ['judul', 'isi', 120, 400, 'judul', 'isi'];
                    $kiri = array_values((array) ($v[$a] ?? []));
                    $kanan = array_values((array) ($v[$b] ?? []));
                    $baris = [];
                    foreach ($kiri as $i => $x) {
                        $x = self::teks($x);
                        $y = self::teks($kanan[$i] ?? null);
                        if ($x === null && $y === null) {
                            continue;
                        }
                        if ($x === null) {
                            $salah[$err] = "{$label}: baris ke-" . ($i + 1) . " belum ada {$la}nya.";
                        }
                        if (($x !== null && mb_strlen($x) > $ma) || ($y !== null && mb_strlen($y) > $mb)) {
                            $salah[$err] = "{$label}: {$la} maks. {$ma} huruf, {$lb} maks. {$mb} huruf.";
                        }
                        $baris[] = [$a => $x, $b => $y];
                    }
                    if (count($baris) > $d[2]) {
                        $salah[$err] = "{$label}: maksimal {$d[2]} baris.";
                    }
                    $hasil[$k] = $baris ?: null;
                    break;
                case 'image':
                    $hasil[$k] = $lama[$k] ?? null;
                    $f = $berkas[$k] ?? null;
                    if ($f instanceof UploadedFile) {
                        if (! $f->isValid() || ! in_array(strtolower($f->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true)
                            || ! in_array($f->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                            $salah[$err] = "{$label}: harus gambar JPG, PNG, atau WEBP.";
                        } elseif ($f->getSize() > self::GAMBAR_MAKS_KB * 1024) {
                            $salah[$err] = "{$label}: maksimal 3 MB.";
                        }
                    }
                    break;
            }
        }

        if ($salah) {
            throw ValidationException::withMessages($salah);
        }

        // gambar: baru disimpan setelah semua isian lolos pemeriksaan
        foreach ($skema as $k => $d) {
            if ($d[0] !== 'image') {
                continue;
            }
            $f = $berkas[$k] ?? null;
            if ($f instanceof UploadedFile) {
                self::hapusBerkas($hasil[$k] ?? null);
                $hasil[$k] = self::simpanBerkas($f, "{$bagian}-{$k}");
            } elseif (in_array($k, $hapus, true)) {
                self::hapusBerkas($hasil[$k] ?? null);
                $hasil[$k] = null;
            }
        }

        return $hasil;
    }

    /** Simpan isi bagian; mengembalikan daftar kunci yang berubah. */
    public static function simpan(string $bagian, array $isi, ?int $olehUser = null): array
    {
        $lama = self::tersimpan()[$bagian] ?? [];
        $berubah = [];
        foreach ($isi as $k => $v) {
            if (json_encode($lama[$k] ?? null) !== json_encode($v)) {
                $berubah[] = $k;
            }
        }
        if (! $berubah) {
            return [];
        }
        $ada = DB::table('site_contents')->where('section', $bagian)->exists();
        $data = ['content' => json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_by' => $olehUser, 'updated_at' => now()];
        if ($ada) {
            DB::table('site_contents')->where('section', $bagian)->update($data);
        } else {
            DB::table('site_contents')->insert($data + ['section' => $bagian, 'created_at' => now()]);
        }
        self::lupakan();

        return $berubah;
    }

    /** Kembalikan satu bagian ke isi bawaan (gambar yang diunggah ikut dihapus). */
    public static function reset(string $bagian): bool
    {
        $lama = self::tersimpan()[$bagian] ?? null;
        if ($lama === null) {
            return false;
        }
        foreach (SiteContentSchema::bagian()[$bagian][2] ?? [] as $k => $d) {
            if ($d[0] === 'image') {
                self::hapusBerkas($lama[$k] ?? null);
            }
        }
        DB::table('site_contents')->where('section', $bagian)->delete();
        self::lupakan();

        return true;
    }

    public static function simpanBerkas(UploadedFile $f, string $awalan, string $folder = self::FOLDER): string
    {
        $ext = strtolower($f->getClientOriginalExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $nama = Str::slug($awalan) . '-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6)) . '.' . $ext;
        if (! is_dir(public_path($folder))) {
            @mkdir(public_path($folder), 0775, true);
        }
        $f->move(public_path($folder), $nama);

        return $folder . '/' . $nama;
    }

    /** Hapus file hanya bila memang di folder gambar website / blog. */
    public static function hapusBerkas(?string $path): void
    {
        if (! is_string($path) || ! preg_match('#^image/(web|blog)/[A-Za-z0-9_\-./]+$#', $path) || str_contains($path, '..')) {
            return;
        }
        $p = public_path($path);
        if (is_file($p)) {
            @unlink($p);
        }
    }

    public static function teks($v): ?string
    {
        if (! is_scalar($v)) {
            return null;
        }
        $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $v));

        return $v === '' ? null : $v;
    }

    private static function kosong($v): bool
    {
        return $v === null || $v === '' || $v === [];
    }
}
