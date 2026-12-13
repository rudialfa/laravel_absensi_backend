<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\PointThreshold;
use App\Models\School\SchoolUnit;
use App\Models\School\ViolationType;
use App\Services\School\PointService;
use App\Support\SchoolContext;
use Illuminate\Console\Command;

/**
 * Siapkan poin pelanggaran untuk satu sekolah.
 *
 *   php artisan school:points-setup                     (isi jenis & ambang bawaan bila masih kosong, lalu tampilkan)
 *   php artisan school:points-setup --period=semester   (poin direset tiap semester; bawaan: tiap tahun ajaran)
 *   php artisan school:points-setup --period=tahun --unit=2
 */
class SchoolPointsSetup extends Command
{
    use PilihLembaga;

    protected $signature = 'school:points-setup
        {--company= : ID / nama lembaga}
        {--period= : tahun | semester (periode reset poin)}
        {--unit= : ID unit yang diubah periodenya (bawaan: semua unit)}
        {--tanpa-bawaan : Jangan membuat jenis & ambang bawaan}';

    protected $description = 'Sekolah: siapkan jenis pelanggaran, ambang tindakan, dan periode poin';

    private const JENIS = [
        ['code' => 'TLB', 'name' => 'Terlambat masuk sekolah', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => 'terlambat'],
        ['code' => 'ALP', 'name' => 'Tidak masuk tanpa keterangan (alpa)', 'category' => 'pelanggaran', 'points' => 10, 'auto_source' => 'alpa'],
        ['code' => 'BLS', 'name' => 'Bolos jam pelajaran', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => 'alpa_pelajaran'],
        ['code' => 'SRG', 'name' => 'Seragam / atribut tidak lengkap', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => null],
        ['code' => 'HP', 'name' => 'Membawa / memakai HP tanpa izin', 'category' => 'pelanggaran', 'points' => 10, 'auto_source' => null],
        ['code' => 'KLH', 'name' => 'Berkelahi', 'category' => 'pelanggaran', 'points' => 50, 'auto_source' => null],
        ['code' => 'PRS', 'name' => 'Prestasi / juara lomba', 'category' => 'prestasi', 'points' => 10, 'auto_source' => null],
    ];

    private const AMBANG = [
        ['points' => 25, 'name' => 'Teguran wali kelas', 'action' => 'Pembinaan oleh wali kelas'],
        ['points' => 50, 'name' => 'Surat Peringatan 1', 'action' => 'SP1 + pemberitahuan ke orang tua'],
        ['points' => 75, 'name' => 'Surat Peringatan 2', 'action' => 'SP2 + pembinaan BK'],
        ['points' => 100, 'name' => 'Panggilan orang tua', 'action' => 'SP3 + orang tua datang ke sekolah'],
    ];

    public function handle(): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }

        return SchoolContext::run($cid, function () {
            if ($this->option('period') !== null) {
                $p = strtolower((string) $this->option('period'));
                if (!in_array($p, PointService::PERIODE, true)) {
                    $this->error('--period harus: tahun atau semester.');

                    return self::FAILURE;
                }
                $units = SchoolUnit::when($this->option('unit'), fn ($q) => $q->whereKey((int) $this->option('unit')))->get();
                if ($units->isEmpty()) {
                    $this->error('Unit tidak ditemukan.');

                    return self::FAILURE;
                }
                $units->each(fn (SchoolUnit $u) => $u->forceFill(['point_period' => $p])->save());
                $this->info("Periode poin diubah menjadi \"{$p}\" untuk " . $units->count() . ' unit.');
            }

            if (!$this->option('tanpa-bawaan')) {
                if (!ViolationType::exists()) {
                    foreach (self::JENIS as $j) {
                        ViolationType::create($j);
                    }
                    $this->info(count(self::JENIS) . ' jenis pelanggaran/prestasi bawaan dibuat (silakan ubah poinnya sesuai tata tertib sekolah).');
                }
                if (!PointThreshold::exists()) {
                    foreach (self::AMBANG as $a) {
                        PointThreshold::create($a);
                    }
                    $this->info(count(self::AMBANG) . ' ambang tindakan bawaan dibuat.');
                }
            }

            $this->table(['ID', 'Kode', 'Jenis', 'Kategori', 'Poin', 'Otomatis dari', 'Aktif'], ViolationType::orderBy('category')->orderBy('points')->get()
                ->map(fn ($j) => [$j->id, $j->code, $j->name, $j->category, $j->points, $j->auto_source ?? '-', $j->is_active ? 'ya' : 'tidak'])->all());
            $this->table(['Poin', 'Ambang', 'Tindakan', 'Beri tahu wali'], PointThreshold::orderBy('points')->get()
                ->map(fn ($a) => [$a->points, $a->name, $a->action, $a->notify_guardian ? 'ya' : 'tidak'])->all());
            $this->table(['Unit', 'Periode poin'], SchoolUnit::orderBy('id')->get()->map(fn ($u) => [$u->name, $u->point_period ?? 'tahun'])->all());

            return self::SUCCESS;
        });
    }
}
