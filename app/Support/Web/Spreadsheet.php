<?php

namespace App\Support\Web;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * W1: unduhan tabel untuk Excel tanpa paket tambahan.
 * Bila ekstensi zip PHP ada -> file .xlsx sungguhan (angka tetap angka, baris judul tebal).
 * Bila tidak ada -> .csv (UTF-8 BOM, pemisah titik koma; cocok untuk Excel berbahasa Indonesia).
 */
class Spreadsheet
{
    /** @param array<int, string> $judul  @param iterable<array<int, mixed>> $baris */
    public static function unduh(string $nama, string $lembar, array $judul, iterable $baris): BinaryFileResponse|StreamedResponse
    {
        if (class_exists(ZipArchive::class)) {
            $file = self::xlsx($lembar, $judul, $baris);
            if ($file) {
                return response()->download($file, $nama . '.xlsx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])->deleteFileAfterSend(true);
            }
        }

        return response()->streamDownload(function () use ($judul, $baris) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $judul, ';');
            foreach ($baris as $b) {
                fputcsv($out, array_map(fn ($v) => is_bool($v) ? ($v ? 'Ya' : 'Tidak') : $v, $b), ';');
            }
            fclose($out);
        }, $nama . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function xlsx(string $lembar, array $judul, iterable $baris): ?string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $rows = '<row r="1">' . self::sel($judul, 1, true) . '</row>';
        $n = 1;
        foreach ($baris as $b) {
            $n++;
            $rows .= '<row r="' . $n . '">' . self::sel(array_values($b), $n, false) . '</row>';
        }
        $lebar = '';
        foreach ($judul as $i => $j) {
            $lebar .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . max(10, min(45, mb_strlen((string) $j) + 4)) . '" customWidth="1"/>';
        }
        $nama = htmlspecialchars(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $lembar), 0, 31), ENT_XML1);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $nama . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $lebar . '</cols><sheetData>' . $rows . '</sheetData></worksheet>');
        $zip->close();

        return $file;
    }

    private static function sel(array $nilai, int $baris, bool $tebal): string
    {
        $out = '';
        foreach ($nilai as $i => $v) {
            $ref = self::kolom($i) . $baris;
            $s = $tebal ? ' s="1"' : '';
            if (is_int($v) || is_float($v)) {
                $out .= '<c r="' . $ref . '"' . $s . '><v>' . $v . '</v></c>';
            } elseif ($v !== null && $v !== '') {
                $t = is_bool($v) ? ($v ? 'Ya' : 'Tidak') : (string) $v;
                $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $t);
                $out .= '<c r="' . $ref . '" t="inlineStr"' . $s . '><is><t xml:space="preserve">' . htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
            }
        }

        return $out;
    }

    private static function kolom(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }
}
