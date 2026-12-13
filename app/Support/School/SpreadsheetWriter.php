<?php

namespace App\Support\School;

use RuntimeException;
use ZipArchive;

/**
 * Penulis file tabel sederhana TANPA library tambahan.
 * - .xlsx : satu sheet, baris judul tebal, angka disimpan sebagai angka.
 * - .csv  : UTF-8 (dengan BOM supaya Excel membaca huruf dengan benar), pemisah titik koma.
 *
 * $rows = daftar array asosiatif; kunci baris pertama dipakai sebagai judul kolom.
 */
class SpreadsheetWriter
{
    public static function write(string $path, array $rows, string $namaSheet = 'Data'): string
    {
        $folder = dirname($path);
        if (!is_dir($folder) && !mkdir($folder, 0775, true) && !is_dir($folder)) {
            throw new RuntimeException("Folder {$folder} tidak bisa dibuat.");
        }

        $judul = $rows ? array_keys(reset($rows)) : [];
        $data = array_map(fn ($r) => array_values((array) $r), $rows);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        match ($ext) {
            'csv'   => self::tulisCsv($path, $judul, $data),
            'xlsx'  => self::tulisXlsx($path, $judul, $data, $namaSheet),
            default => throw new RuntimeException("Format .{$ext} tidak didukung (pakai .xlsx atau .csv)."),
        };

        return $path;
    }

    private static function tulisCsv(string $path, array $judul, array $data): void
    {
        $f = fopen($path, 'w');
        if ($f === false) {
            throw new RuntimeException("File {$path} tidak bisa ditulis.");
        }
        fwrite($f, "\xEF\xBB\xBF");
        if ($judul) {
            fputcsv($f, $judul, ';', '"', '');
        }
        foreach ($data as $baris) {
            fputcsv($f, array_map(fn ($v) => self::teks($v), $baris), ';', '"', '');
        }
        fclose($f);
    }

    private static function tulisXlsx(string $path, array $judul, array $data, string $namaSheet): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extension PHP "zip" belum aktif. Aktifkan di php.ini, atau simpan sebagai .csv.');
        }

        $baris = [];
        $nomor = 0;
        if ($judul) {
            $baris[] = self::barisXml(++$nomor, $judul, true);
        }
        foreach ($data as $r) {
            $baris[] = self::barisXml(++$nomor, $r, false);
        }

        $lebar = '';
        if ($judul) {
            $kolom = [];
            foreach ($judul as $i => $j) {
                $panjang = mb_strlen((string) $j);
                foreach ($data as $r) {
                    $panjang = max($panjang, mb_strlen(self::teks($r[$i] ?? '')));
                }
                $w = min(60, max(8, $panjang + 2));
                $kolom[] = '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
            }
            $lebar = '<cols>' . implode('', $kolom) . '</cols>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($judul ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '')
            . $lebar
            . '<sheetData>' . implode('', $baris) . '</sheetData></worksheet>';

        $nama = self::esc(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $namaSheet) ?: 'Data', 0, 31));

        $berkas = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $nama . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        if (is_file($path)) {
            unlink($path);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("File {$path} tidak bisa ditulis.");
        }
        foreach ($berkas as $nama => $isi) {
            $zip->addFromString($nama, $isi);
        }
        $zip->close();
    }

    private static function barisXml(int $nomor, array $nilai, bool $tebal): string
    {
        $sel = '';
        foreach (array_values($nilai) as $i => $v) {
            $ref = self::hurufKolom($i) . $nomor;
            $gaya = $tebal ? ' s="1"' : '';
            if (!$tebal && (is_int($v) || is_float($v)) && is_finite((float) $v)) {
                $sel .= '<c r="' . $ref . '"' . $gaya . '><v>' . $v . '</v></c>';
            } else {
                $teks = self::teks($v);
                if ($teks === '') {
                    continue;
                }
                $sel .= '<c r="' . $ref . '"' . $gaya . ' t="inlineStr"><is><t xml:space="preserve">' . self::esc($teks) . '</t></is></c>';
            }
        }

        return '<row r="' . $nomor . '">' . $sel . '</row>';
    }

    private static function teks(mixed $v): string
    {
        if ($v === null) {
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'ya' : 'tidak';
        }

        return (string) $v;
    }

    private static function esc(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** 0 -> A, 25 -> Z, 26 -> AA */
    private static function hurufKolom(int $i): string
    {
        $s = '';
        $i++;
        while ($i > 0) {
            $m = ($i - 1) % 26;
            $s = chr(65 + $m) . $s;
            $i = intdiv($i - 1, 26);
        }

        return $s;
    }
}
