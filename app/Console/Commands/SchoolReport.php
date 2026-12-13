<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\SchoolClass;
use App\Services\School\ReportService;
use App\Support\School\SpreadsheetWriter;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Rekap / laporan absensi sekolah ke file Excel (.xlsx) atau .csv.
 *
 *   php artisan school:report siswa   --from=2026-12-01 --to=2026-12-31 [--class=7A] [--unit=ID]
 *   php artisan school:report kelas   --from=... --to=...
 *   php artisan school:report harian  --date=2026-12-14 [--class=7A]
 *   php artisan school:report pegawai --from=... --to=...
 *   php artisan school:report kegiatan --from=... --to=... [--activity=ID]
 *   php artisan school:report asrama  --from=... --to=... [--dormitory=ID]
 *
 * Tanpa --from/--to: awal bulan ini s.d. hari ini. Tanpa --out: storage/app/laporan-sekolah/...xlsx
 */
class SchoolReport extends Command
{
    use PilihLembaga;

    protected $signature = 'school:report
        {jenis : siswa | kelas | harian | pegawai | kegiatan | asrama}
        {--company= : ID / nama lembaga (boleh kosong bila hanya satu sekolah)}
        {--from= : Tanggal awal Y-m-d}
        {--to= : Tanggal akhir Y-m-d}
        {--date= : Tanggal untuk laporan harian Y-m-d}
        {--class= : ID atau nama kelas (tahun ajaran aktif)}
        {--unit= : ID unit}
        {--activity= : ID kegiatan}
        {--dormitory= : ID asrama}
        {--out= : File hasil (.xlsx atau .csv)}';

    protected $description = 'Sekolah: rekap absensi siswa/kelas/harian/pegawai/kegiatan/asrama ke file Excel atau CSV';

    public function handle(ReportService $laporan): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }

        $tz = DB::table('school_units')->where('company_id', $cid)->orderBy('id')->value('timezone') ?: config('app.timezone');
        $hariIni = now()->setTimezone($tz);
        $dari = $this->option('from') ?: $hariIni->copy()->startOfMonth()->toDateString();
        $sampai = $this->option('to') ?: $hariIni->toDateString();
        $tanggal = $this->option('date') ?: $hariIni->toDateString();
        $unit = $this->option('unit') ? (int) $this->option('unit') : null;

        $kelasId = null;
        if ($this->option('class')) {
            $k = $this->option('class');
            $kelas = ctype_digit((string) $k)
                ? SchoolClass::forSchool($cid)->find((int) $k)
                : SchoolClass::forSchool($cid)->whereIn('academic_year_id', DB::table('academic_years')->where('company_id', $cid)->where('is_active', true)->pluck('id'))
                    ->where('name', $k)->when($unit, fn ($q) => $q->where('school_unit_id', $unit))->get()->first();
            if (!$kelas) {
                $this->error("Kelas \"{$k}\" tidak ditemukan (dicari di tahun ajaran aktif).");

                return self::FAILURE;
            }
            $kelasId = $kelas->id;
        }

        $jenis = strtolower($this->argument('jenis'));
        try {
            $rows = match ($jenis) {
                'siswa'    => $laporan->studentRecap($cid, $dari, $sampai, $kelasId, $unit),
                'kelas'    => $laporan->classRecap($cid, $dari, $sampai, null, $unit),
                'harian'   => $laporan->dailyReport($cid, $tanggal, $kelasId, $unit),
                'pegawai'  => $laporan->staffRecap($cid, $dari, $sampai),
                'kegiatan' => $laporan->activityRecap($cid, $dari, $sampai, $this->option('activity') ? (int) $this->option('activity') : null),
                'asrama'   => $laporan->dormRecap($cid, $dari, $sampai, $this->option('dormitory') ? (int) $this->option('dormitory') : null),
                default    => null,
            };
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($rows === null) {
            $this->error('Jenis laporan tidak dikenal. Pilih: siswa, kelas, harian, pegawai, kegiatan, asrama.');

            return self::FAILURE;
        }

        $rows = $this->bersihkan($rows);
        $periode = $jenis === 'harian' ? $tanggal : "{$dari}_sd_{$sampai}";
        $out = $this->option('out') ?: storage_path("app/laporan-sekolah/{$jenis}_{$cid}_{$periode}.xlsx");

        $this->info("Laporan {$jenis} (" . ($jenis === 'harian' ? $tanggal : "{$dari} s.d. {$sampai}") . '): ' . count($rows) . ' baris');
        $this->pratinjau($rows);

        try {
            SpreadsheetWriter::write($out, $rows, ucfirst($jenis));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Tersimpan: {$out}");

        return self::SUCCESS;
    }
}
