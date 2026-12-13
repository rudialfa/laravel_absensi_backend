<?php

namespace App\Support\School;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca file tabel sederhana TANPA library tambahan: .csv (pemisah ; , atau tab) dan .xlsx (sheet pertama).
 *
 * Hasil: ['header' => [kolom...], 'rows' => [['_baris' => 2, 'kolom' => 'nilai', ...], ...]]
 * - Baris judul kolom = baris pertama yang tidak kosong. Kalau $kunciJudul diisi (daftar nama kolom yang dikenal),
 *   baris judul = baris pertama yang memuat minimal 2 nama kolom itu; baris judul laporan di atasnya
 *   (misalnya "Daftar Peserta Didik" pada ekspor Dapodik) dilewati otomatis.
 * - Nama kolom dirapikan: huruf kecil, selain huruf/angka jadi "_" ("No. HP Wali" -> "no_hp_wali").
 *   Nama kolom kembar diberi akhiran: "nama", "nama_2", "nama_3".
 * - Baris yang seluruhnya kosong dilewati. "_baris" = nomor baris di file (untuk pesan kesalahan).
 */
class SpreadsheetReader
{
    public const MAX_BARIS = 20000;

    /** @param array<int, string> $kunciJudul nama kolom (sudah dirapikan) yang dipakai untuk mengenali baris judul */
    public static function read(string $path, array $kunciJudul = []): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("File {$path} tidak ditemukan.");
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mentah = match ($ext) {
            'csv', 'txt' => self::bacaCsv($path),
            'xlsx'       => self::bacaXlsx($path),
            default      => throw new RuntimeException("Format .{$ext} tidak didukung. Simpan file sebagai .xlsx atau .csv."),
        };

        return self::susun($mentah, $kunciJudul);
    }

    public static function normalizeKey(string $judul): string
    {
        $judul = strtolower(trim($judul));
        $judul = preg_replace('/[^a-z0-9]+/', '_', $judul);

        return trim((string) $judul, '_');
    }

    /** @param array<int, array<int, string>> $mentah baris => [kolom => nilai] (nomor baris mulai 1) */
    private static function susun(array $mentah, array $kunciJudul = []): array
    {
        $header = null;
        $rows = [];

        // Cari baris judul: baris pertama yang memuat minimal 2 nama kolom yang dikenal.
        $nomorJudul = null;
        if ($kunciJudul) {
            foreach ($mentah as $nomor => $sel) {
                $dikenal = 0;
                foreach ($sel as $v) {
                    if (in_array(self::normalizeKey((string) $v), $kunciJudul, true)) {
                        $dikenal++;
                    }
                }
                if ($dikenal >= 2) {
                    $nomorJudul = $nomor;
                    break;
                }
            }
        }

        foreach ($mentah as $nomor => $sel) {
            if ($nomorJudul !== null && $nomor < $nomorJudul) {
                continue;
            }
            $sel = array_map(fn ($v) => trim((string) $v), $sel);
            if (implode('', $sel) === '') {
                continue;
            }

            if ($header === null) {
                $header = [];
                $terpakai = [];
                foreach ($sel as $i => $judul) {
                    $kunci = self::normalizeKey($judul);
                    if ($kunci === '') {
                        continue;
                    }
                    $terpakai[$kunci] = ($terpakai[$kunci] ?? 0) + 1;
                    $header[$i] = $terpakai[$kunci] > 1 ? $kunci . '_' . $terpakai[$kunci] : $kunci;
                }
                if (!$header) {
                    throw new RuntimeException('Baris judul kolom tidak ditemukan.');
                }
                continue;
            }

            $baris = ['_baris' => $nomor];
            foreach ($header as $i => $kunci) {
                $baris[$kunci] = $sel[$i] ?? '';
            }
            $rows[] = $baris;

            if (count($rows) > self::MAX_BARIS) {
                throw new RuntimeException('File terlalu besar (lebih dari ' . self::MAX_BARIS . ' baris). Pecah menjadi beberapa file.');
            }
        }

        return ['header' => array_values($header ?? []), 'rows' => $rows];
    }

    private static function bacaCsv(string $path): array
    {
        $isi = file_get_contents($path);
        if ($isi === false) {
            throw new RuntimeException("File {$path} tidak bisa dibaca.");
        }
        if (str_starts_with($isi, "\xEF\xBB\xBF")) {
            $isi = substr($isi, 3);
        }
        if (!mb_check_encoding($isi, 'UTF-8')) {
            $isi = mb_convert_encoding($isi, 'UTF-8', 'Windows-1252');
        }

        $barisPertama = strtok($isi, "\n") ?: '';
        $pemisah = ';';
        $terbanyak = -1;
        foreach ([';', ',', "\t"] as $calon) {
            $n = substr_count($barisPertama, $calon);
            if ($n > $terbanyak) {
                $terbanyak = $n;
                $pemisah = $calon;
            }
        }

        $aliran = fopen('php://temp', 'r+');
        fwrite($aliran, $isi);
        rewind($aliran);

        $hasil = [];
        $nomor = 0;
        while (($sel = fgetcsv($aliran, 0, $pemisah, '"', '')) !== false) {
            $nomor++;
            if ($sel === [null]) {
                continue;
            }
            $hasil[$nomor] = $sel;
        }
        fclose($aliran);

        return $hasil;
    }

    private static function bacaXlsx(string $path): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extension PHP "zip" belum aktif. Aktifkan di php.ini, atau simpan file sebagai .csv.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File .xlsx rusak atau bukan file Excel.');
        }

        try {
            $teks = [];
            $ss = $zip->getFromName('xl/sharedStrings.xml');
            if ($ss !== false) {
                $xml = self::xml($ss);
                foreach ($xml->si as $si) {
                    $teks[] = self::teksSel($si);
                }
            }

            $lokasi = self::lokasiSheetPertama($zip);
            $isiSheet = $zip->getFromName($lokasi);
            if ($isiSheet === false) {
                throw new RuntimeException('Sheet pertama tidak ditemukan di file .xlsx.');
            }
            $sheet = self::xml($isiSheet);

            $hasil = [];
            $urut = 0;
            foreach ($sheet->sheetData->row as $row) {
                $urut++;
                $nomor = isset($row['r']) ? (int) $row['r'] : $urut;
                $sel = [];
                $kolomBerikut = 0;
                foreach ($row->c as $c) {
                    $kolom = isset($c['r']) ? self::indeksKolom((string) $c['r']) : $kolomBerikut;
                    $kolomBerikut = $kolom + 1;
                    $jenis = (string) ($c['t'] ?? 'n');
                    $nilai = match ($jenis) {
                        's'         => $teks[(int) $c->v] ?? '',
                        'inlineStr' => self::teksSel($c->is),
                        'b'         => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                        default     => self::angka((string) $c->v),
                    };
                    $sel[$kolom] = $nilai;
                }
                if ($sel) {
                    $maks = max(array_keys($sel));
                    $penuh = [];
                    for ($i = 0; $i <= $maks; $i++) {
                        $penuh[$i] = $sel[$i] ?? '';
                    }
                    $hasil[$nomor] = $penuh;
                }
            }

            return $hasil;
        } finally {
            $zip->close();
        }
    }

    private static function lokasiSheetPertama(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $workbook = self::xml($wb);
            $sheet = $workbook->sheets->sheet[0] ?? null;
            if ($sheet !== null) {
                $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach (self::xml($rels)->Relationship as $r) {
                    if ((string) $r['Id'] === $rid) {
                        $target = ltrim((string) $r['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function xml(string $isi): SimpleXMLElement
    {
        $xml = simplexml_load_string($isi, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($xml === false) {
            throw new RuntimeException('Isi file .xlsx tidak bisa dibaca.');
        }

        return $xml;
    }

    private static function teksSel(?SimpleXMLElement $el): string
    {
        if ($el === null) {
            return '';
        }
        if (isset($el->t)) {
            return (string) $el->t;
        }
        $teks = '';
        foreach ($el->r as $r) {
            $teks .= (string) $r->t;
        }

        return $teks;
    }

    /** "12345" tetap; "1.2345E+4" / "8.1234567890E10" -> angka utuh tanpa notasi ilmiah. */
    private static function angka(string $v): string
    {
        if ($v !== '' && is_numeric($v) && stripos($v, 'e') !== false) {
            $f = (float) $v;
            if ($f == floor($f) && abs($f) < 1e15) {
                return sprintf('%.0f', $f);
            }
        }

        return $v;
    }

    /** "B12" -> 1, "AA3" -> 26 */
    private static function indeksKolom(string $ref): int
    {
        $huruf = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $n = 0;
        foreach (str_split($huruf) as $h) {
            $n = $n * 26 + (ord($h) - 64);
        }

        return max(0, $n - 1);
    }
}
