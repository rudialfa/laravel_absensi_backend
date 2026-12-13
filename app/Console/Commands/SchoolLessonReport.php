<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\Subject;
use App\Models\User;
use App\Services\School\LessonService;
use App\Support\School\SpreadsheetWriter;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Laporan absensi per jam pelajaran & jurnal mengajar.
 *
 *   php artisan school:lesson-report mapel --class=7A --from=2027-01-01 --to=2027-01-31 --out=C:\laporan\mapel_7A.xlsx
 *   php artisan school:lesson-report guru  --from=2027-01-01 --to=2027-01-31          (keterisian jurnal semua guru)
 *   php artisan school:lesson-report jurnal --teacher=guru@sekolah.sch.id             (daftar jurnal guru bulan ini)
 */
class SchoolLessonReport extends Command
{
    use PilihLembaga;

    protected $signature = 'school:lesson-report
        {jenis : mapel | guru | jurnal}
        {--company= : ID / nama lembaga}
        {--class= : ID atau nama kelas (tahun ajaran aktif)}
        {--teacher= : Email atau ID akun guru}
        {--subject= : ID / nama / kode mapel (laporan mapel)}
        {--from= : Tanggal awal Y-m-d (bawaan: awal bulan ini)}
        {--to= : Tanggal akhir Y-m-d (bawaan: hari ini)}
        {--out= : Simpan ke file .xlsx / .csv}';

    protected $description = 'Sekolah: rekap kehadiran per mapel, keterisian jurnal guru, daftar jurnal mengajar';

    public function handle(LessonService $pelajaran): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }
        $dari = Carbon::parse($this->option('from') ?: now()->startOfMonth())->toDateString();
        $sampai = Carbon::parse($this->option('to') ?: now())->toDateString();
        if ($dari > $sampai) {
            $this->error('--from harus sebelum --to.');

            return self::FAILURE;
        }

        $kelas = null;
        if ($this->option('class')) {
            $k = (string) $this->option('class');
            $tahun = AcademicYear::forSchool($cid)->where('is_active', true)->value('id');
            $daftar = SchoolClass::forSchool($cid)
                ->where(fn ($q) => $q->where('id', ctype_digit($k) ? (int) $k : 0)->orWhere(fn ($w) => $w->where('name', $k)->where('academic_year_id', $tahun)))
                ->get();
            if ($daftar->count() !== 1) {
                $this->error($daftar->isEmpty() ? "Kelas \"{$k}\" tidak ditemukan." : "Ada beberapa kelas \"{$k}\"; pakai ID kelas.");

                return self::FAILURE;
            }
            $kelas = $daftar->first();
        }
        $guru = null;
        if ($this->option('teacher')) {
            $g = (string) $this->option('teacher');
            $guru = User::query()->where('company_id', $cid)->where(fn ($q) => $q->where('email', $g)->orWhere('id', ctype_digit($g) ? (int) $g : 0))->first();
            if (!$guru) {
                $this->error("Guru \"{$g}\" tidak ditemukan.");

                return self::FAILURE;
            }
        }

        $jenis = strtolower($this->argument('jenis'));
        switch ($jenis) {
            case 'mapel':
                if (!$kelas) {
                    $this->error('Laporan mapel butuh --class.');

                    return self::FAILURE;
                }
                $mapelId = null;
                if ($this->option('subject')) {
                    $m = (string) $this->option('subject');
                    $mapelId = Subject::forSchool($cid)->where('school_unit_id', $kelas->school_unit_id)
                        ->where(fn ($q) => $q->where('id', ctype_digit($m) ? (int) $m : 0)->orWhere('name', $m)->orWhere('code', $m))->value('id');
                    if (!$mapelId) {
                        $this->error("Mapel \"{$m}\" tidak ditemukan di unit kelas ini.");

                        return self::FAILURE;
                    }
                }
                $rows = $pelajaran->rekapMapel($kelas, $dari, $sampai, $mapelId);
                $judul = "Kehadiran per mapel kelas {$kelas->name}";
                break;
            case 'guru':
                $rows = $pelajaran->rekapGuru($cid, $dari, $sampai, $guru?->id);
                $judul = 'Keterisian jurnal mengajar guru';
                break;
            case 'jurnal':
                $rows = $pelajaran->daftarJurnal($cid, $dari, $sampai, $kelas?->id, $guru?->id);
                $judul = 'Jurnal mengajar' . ($kelas ? " kelas {$kelas->name}" : '') . ($guru ? " - {$guru->name}" : '');
                break;
            default:
                $this->error('Jenis laporan: mapel, guru, atau jurnal.');

                return self::FAILURE;
        }

        $rows = $this->bersihkan($rows);
        $this->info("{$judul} ({$dari} s/d {$sampai})");
        $this->pratinjau($rows);
        if ($this->option('out')) {
            if (!$rows) {
                $this->warn('Tidak ada data; file tidak dibuat.');
            } else {
                $path = SpreadsheetWriter::write($this->option('out'), $rows, ucfirst($jenis));
                $this->info("File dibuat: {$path}");
            }
        }

        return self::SUCCESS;
    }
}
