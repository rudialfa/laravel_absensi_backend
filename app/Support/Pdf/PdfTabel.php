<?php

namespace App\Support\Pdf;

use App\Support\Web\Spreadsheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * C3: unduhan tabel web penanggung jawab (HR, ustadz, admin sekolah) sebagai PDF dengan kop lembaga.
 * Pemanggilan sama dengan Spreadsheet::unduh(nama, lembar, judul kolom, baris).
 *
 * Saat dijalankan dari perintah artisan (uji lama W1-W9 memeriksa isi tabel lewat file Excel),
 * unduhan tetap Excel, kecuali dipaksa: PdfTabel::$paksa = 'pdf'.
 */
class PdfTabel
{
    /** 'pdf' | 'excel' | null (null = PDF di web, Excel di perintah artisan) */
    public static ?string $paksa = null;

    /** HTML terakhir yang dibuat (untuk uji). */
    public static ?string $htmlTerakhir = null;

    /** Judul laporan menurut awalan nama berkas (urutan penting: yang lebih panjang dulu). */
    public const JUDUL = [
        'rekap-absensi-santri-' => 'Rekap Absensi Santri',
        'rekap-absensi-' => 'Rekap Absensi Karyawan',
        'absensi-santri-' => 'Absensi Harian Santri',
        'absensi-' => 'Absensi Harian Karyawan',
        'karyawan-' => 'Daftar Karyawan',
        'pinjaman-' => 'Rekap Pinjaman Karyawan',
        'payroll-' => 'Rekap Payroll Karyawan',
        'laporan-harian-' => 'Laporan Harian Karyawan',
        'laporan-bulanan-' => 'Laporan Bulanan Karyawan',
        'kpi-' => 'Nilai KPI Karyawan',
        'mutabaah-' => "Mutaba'ah Harian Santri",
        'santri-' => 'Daftar Santri',
        'rekap_kegiatan_' => 'Rekap Kehadiran Kegiatan',
        'rekap_absensi_guru_staf_' => 'Rekap Absensi Guru & Staf',
        'rekap_absensi_' => 'Rekap Absensi Siswa',
        'rekap_asrama_' => 'Rekap Asrama',
        'kartu_rfid_' => 'Daftar Kartu RFID',
        'kelas_' => 'Daftar Siswa per Kelas',
        'wali_murid_' => 'Daftar Wali Murid',
        'poin_kelas_' => 'Rekap Poin Siswa',
        'guru_staf_' => 'Daftar Guru & Staf',
    ];

    /** @param array<int, string> $judul  @param iterable<array<int, mixed>> $baris */
    public static function unduh(string $nama, string $lembar, array $judul, iterable $baris): Response
    {
        $pdf = self::$paksa === 'pdf' || (self::$paksa === null && ! app()->runningInConsole());
        if (! $pdf) {
            return Spreadsheet::unduh($nama, $lembar, $judul, $baris);
        }

        $rows = [];
        $angka = array_fill(0, count($judul), true);
        foreach ($baris as $b) {
            $b = array_values((array) $b);
            foreach ($b as $i => $v) {
                if (! (is_int($v) || is_float($v) || $v === null || $v === '')) {
                    $angka[$i] = false;
                }
            }
            $rows[] = array_map(fn ($v) => self::teks($v), $b);
        }

        $kol = max(1, count($judul));
        $html = view('pdf._tabel', [
            'kop' => Kop::untuk(),
            'judulLaporan' => self::judul($nama, $lembar),
            'sub' => $lembar,
            'kolom' => array_values($judul),
            'baris' => $rows,
            'kanan' => $rows ? $angka : [],
            'huruf' => $kol > 11 ? 7 : ($kol > 8 ? 8 : 9),
            'dicetak' => now()->translatedFormat('d F Y H:i'),
            'oleh' => auth()->user()?->name,
        ])->render();
        self::$htmlTerakhir = $html;

        return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)
            ->setPaper('a4', $kol > 6 ? 'landscape' : 'portrait')
            ->setOptions(['defaultFont' => 'sans-serif', 'isHtml5ParserEnabled' => true])
            ->download(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $nama) . '.pdf');
    }

    public static function judul(string $nama, string $lembar): string
    {
        foreach (self::JUDUL as $awal => $j) {
            if (str_starts_with($nama, $awal)) {
                return $j;
            }
        }

        return $lembar !== '' ? $lembar : 'Laporan';
    }

    public static function teks($v): string
    {
        if (is_bool($v)) {
            return $v ? 'Ya' : 'Tidak';
        }
        if (is_int($v)) {
            return abs($v) >= 10000 ? number_format($v, 0, ',', '.') : (string) $v;
        }
        if (is_float($v)) {
            if (floor($v) == $v) {
                return abs($v) >= 10000 ? number_format($v, 0, ',', '.') : (string) (int) $v;
            }

            return number_format($v, 2, ',', '.');
        }

        return (string) $v;
    }
}
