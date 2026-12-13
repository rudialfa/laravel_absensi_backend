<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Services\School\ScheduleImportService;
use App\Support\School\SpreadsheetWriter;
use Illuminate\Console\Command;

/**
 * Impor jadwal pelajaran dari Excel / CSV.
 *
 *   php artisan school:import-schedule --template=C:\data\template_jadwal.xlsx     (buat contoh file)
 *   php artisan school:import-schedule C:\data\jadwal.xlsx                         (UJI COBA, tidak menyimpan)
 *   php artisan school:import-schedule C:\data\jadwal.xlsx --buat-mapel --simpan   (simpan; mapel baru dibuat otomatis)
 *   php artisan school:import-schedule C:\data\jadwal.xlsx --ganti --simpan        (ganti jadwal lama kelas-kelas di file)
 *
 * Kalau ada satu saja baris yang salah (termasuk bentrok kelas / guru), tidak ada data yang disimpan.
 */
class SchoolImportSchedule extends Command
{
    use PilihLembaga;

    protected $signature = 'school:import-schedule
        {file? : File .xlsx atau .csv}
        {--company= : ID / nama lembaga}
        {--semester= : ID semester tujuan (bawaan: semester aktif)}
        {--template= : Buat file contoh di lokasi ini lalu berhenti}
        {--buat-mapel : Mapel yang belum ada dibuat otomatis}
        {--ganti : Nonaktifkan dulu jadwal lama milik kelas-kelas yang ada di file}
        {--simpan : Benar-benar menyimpan (tanpa ini hanya uji coba)}';

    protected $description = 'Sekolah: impor jadwal pelajaran dari Excel/CSV; tanpa --simpan hanya uji coba';

    public function handle(ScheduleImportService $impor): int
    {
        if ($this->option('template')) {
            $path = SpreadsheetWriter::write($this->option('template'), ScheduleImportService::templateRows(), 'Jadwal');
            $this->info("Contoh file dibuat: {$path}");
            $this->line('Kolom wajib: kelas, hari, mulai, selesai, mapel, guru (email akun atau nama persis). Hapus 2 baris contoh sebelum dipakai.');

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

        $opsi = ['buat_mapel' => (bool) $this->option('buat-mapel'), 'ganti' => (bool) $this->option('ganti')];
        if ($this->option('semester')) {
            $opsi['semester_id'] = (int) $this->option('semester');
        }
        $simpan = (bool) $this->option('simpan');
        try {
            $h = $impor->import($cid, $file, $simpan, $opsi);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($simpan ? 'IMPOR' : 'UJI COBA (tidak menyimpan)') . ": {$h['total']} baris");
        $this->line("  jadwal dibuat         : {$h['dibuat']}");
        $this->line("  mapel baru            : {$h['mapel_baru']}");
        $this->line("  jadwal lama dinonaktifkan: {$h['dinonaktifkan']}");
        if ($h['errors']) {
            $this->newLine();
            $this->error(count($h['errors']) . ' kesalahan - TIDAK ada data yang disimpan:');
            foreach (array_slice($h['errors'], 0, 50) as $e) {
                $this->line('  - ' . $e);
            }
            if (count($h['errors']) > 50) {
                $this->line('  ... dan ' . (count($h['errors']) - 50) . ' kesalahan lain.');
            }

            return self::FAILURE;
        }
        $this->info($simpan ? 'Selesai disimpan.' : 'Tidak ada kesalahan. Jalankan lagi dengan --simpan untuk menyimpan.');

        return self::SUCCESS;
    }
}
