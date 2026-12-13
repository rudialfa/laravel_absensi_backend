<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\AcademicYear;
use App\Services\School\StudentImportService;
use App\Support\School\SpreadsheetWriter;
use Illuminate\Console\Command;

/**
 * Impor data siswa (beserta kelas, kartu RFID, dan wali) dari Excel / CSV.
 *
 *   php artisan school:import-students --template=C:\data\template_siswa.xlsx   (buat contoh file)
 *   php artisan school:import-students C:\data\siswa.xlsx                       (UJI COBA, tidak menyimpan)
 *   php artisan school:import-students C:\data\siswa.xlsx --simpan              (simpan)
 *
 * Kalau ada satu saja baris yang salah, tidak ada data yang disimpan.
 */
class SchoolImportStudents extends Command
{
    use PilihLembaga;

    protected $signature = 'school:import-students
        {file? : File .xlsx atau .csv}
        {--company= : ID / nama lembaga}
        {--unit= : ID unit bawaan (bila kolom kelas/unit kosong)}
        {--year= : ID / nama tahun ajaran untuk mencari kelas (bawaan: yang aktif)}
        {--date= : Tanggal masuk kelas Y-m-d (bawaan: hari ini)}
        {--template= : Buat file contoh di lokasi ini lalu berhenti}
        {--simpan : Benar-benar menyimpan (tanpa ini hanya uji coba)}';

    protected $description = 'Sekolah: impor siswa (kelas, kartu, wali) dari Excel/CSV; tanpa --simpan hanya uji coba';

    public function handle(StudentImportService $impor): int
    {
        if ($this->option('template')) {
            $path = SpreadsheetWriter::write($this->option('template'), StudentImportService::templateRows(), 'Siswa');
            $this->info("Contoh file dibuat: {$path}");
            $this->line('Kolom wajib: nis, nama, jk (L/P). Hapus 2 baris contoh sebelum dipakai.');

            return self::SUCCESS;
        }

        $file = $this->argument('file');
        if (!$file) {
            $this->error('Sebutkan file yang mau diimpor, atau pakai --template=lokasi untuk membuat contoh.');

            return self::FAILURE;
        }

        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }

        $opsi = [];
        if ($this->option('unit')) {
            $opsi['unit_id'] = (int) $this->option('unit');
        }
        if ($this->option('date')) {
            $opsi['tanggal'] = $this->option('date');
        }
        if ($this->option('year')) {
            $y = $this->option('year');
            $tahun = AcademicYear::forSchool($cid)->where(fn ($q) => $q->where('id', ctype_digit((string) $y) ? (int) $y : 0)->orWhere('name', $y))->first();
            if (!$tahun) {
                $this->error("Tahun ajaran \"{$y}\" tidak ditemukan.");

                return self::FAILURE;
            }
            $opsi['academic_year_id'] = $tahun->id;
        }

        $simpan = (bool) $this->option('simpan');
        try {
            $hasil = $impor->import($cid, $file, $simpan, $opsi);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($simpan ? 'IMPOR' : 'UJI COBA (tidak menyimpan)') . ": {$hasil['total']} baris");
        $this->line("  siswa baru        : {$hasil['baru']}");
        $this->line("  siswa sudah ada   : {$hasil['sudah_ada']} (diperbarui)");

        if ($hasil['errors']) {
            $this->newLine();
            $this->error(count($hasil['errors']) . ' kesalahan - TIDAK ada data yang disimpan:');
            foreach (array_slice($hasil['errors'], 0, 50) as $e) {
                $this->line('  - ' . $e);
            }
            if (count($hasil['errors']) > 50) {
                $lokasi = storage_path('app/laporan-sekolah/impor_kesalahan_' . now()->format('Ymd_His') . '.txt');
                @mkdir(dirname($lokasi), 0775, true);
                file_put_contents($lokasi, implode(PHP_EOL, $hasil['errors']));
                $this->line('  ... daftar lengkap: ' . $lokasi);
            }

            return self::FAILURE;
        }

        if ($simpan) {
            $this->line("  kelas diatur      : {$hasil['kelas_diatur']}");
            $this->line("  kartu dipasang    : {$hasil['kartu_dipasang']}");
            $this->line("  wali dihubungkan  : {$hasil['wali_dihubungkan']}");
            $this->info('Selesai disimpan.');
        } else {
            $this->info('Tidak ada kesalahan. Jalankan lagi dengan --simpan untuk menyimpan.');
        }

        return self::SUCCESS;
    }
}
