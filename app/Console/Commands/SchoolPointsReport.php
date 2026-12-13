<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\Student;
use App\Services\School\PointService;
use App\Support\School\SpreadsheetWriter;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Laporan poin pelanggaran.
 *
 *   php artisan school:points-report kelas --class=7A                 (total poin per siswa, periode berjalan)
 *   php artisan school:points-report siswa --student=2026001          (riwayat poin satu siswa)
 *   php artisan school:points-report ambang                           (siswa yang mencapai ambang & belum ditangani)
 *   php artisan school:points-report ambang --semua --out=C:\laporan\ambang.xlsx
 */
class SchoolPointsReport extends Command
{
    use PilihLembaga;

    protected $signature = 'school:points-report
        {jenis : kelas | siswa | ambang}
        {--company= : ID / nama lembaga}
        {--class= : ID atau nama kelas (tahun ajaran aktif)}
        {--student= : NIS siswa}
        {--date= : Tanggal acuan periode Y-m-d (bawaan: hari ini)}
        {--semua : Ambang: tampilkan juga yang sudah ditangani}
        {--out= : Simpan ke file .xlsx / .csv}';

    protected $description = 'Sekolah: laporan poin pelanggaran per kelas, per siswa, dan daftar ambang tindakan';

    public function handle(PointService $poin): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }
        $tanggal = Carbon::parse($this->option('date') ?: now())->toDateString();

        switch (strtolower($this->argument('jenis'))) {
            case 'kelas':
                $k = (string) $this->option('class');
                if ($k === '') {
                    $this->error('Laporan kelas butuh --class.');

                    return self::FAILURE;
                }
                $tahun = AcademicYear::forSchool($cid)->where('is_active', true)->value('id');
                $daftar = SchoolClass::forSchool($cid)->where(fn ($q) => $q->where('id', ctype_digit($k) ? (int) $k : 0)->orWhere(fn ($w) => $w->where('name', $k)->where('academic_year_id', $tahun)))->get();
                if ($daftar->count() !== 1) {
                    $this->error($daftar->isEmpty() ? "Kelas \"{$k}\" tidak ditemukan." : "Ada beberapa kelas \"{$k}\"; pakai ID kelas.");

                    return self::FAILURE;
                }
                $rows = $poin->rekapKelas($daftar->first(), $tanggal);
                $judul = "Poin kelas {$daftar->first()->name}";
                break;
            case 'siswa':
                $siswa = Student::forSchool($cid)->where('nis', (string) $this->option('student'))->first();
                if (!$siswa) {
                    $this->error('Siswa dengan NIS "' . $this->option('student') . '" tidak ditemukan (pakai --student=NIS).');

                    return self::FAILURE;
                }
                $t = $poin->total($siswa, $tanggal);
                $rows = $poin->riwayat($siswa, $tanggal);
                $judul = "Poin {$siswa->name} ({$t['periode']}): pelanggaran {$t['pelanggaran']}, prestasi {$t['prestasi']}, total {$t['total']}";
                break;
            case 'ambang':
                $rows = $poin->daftarAmbang($cid, (bool) $this->option('semua'));
                $judul = $this->option('semua') ? 'Semua ambang tercapai' : 'Ambang tercapai yang BELUM ditangani';
                break;
            default:
                $this->error('Jenis laporan: kelas, siswa, atau ambang.');

                return self::FAILURE;
        }

        $rows = $this->bersihkan($rows);
        $this->info($judul);
        $this->pratinjau($rows);
        if ($this->option('out') && $rows) {
            $this->info('File dibuat: ' . SpreadsheetWriter::write($this->option('out'), $rows, 'Poin'));
        }

        return self::SUCCESS;
    }
}
