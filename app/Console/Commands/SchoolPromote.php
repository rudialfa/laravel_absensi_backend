<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\AcademicYear;
use App\Services\School\PromotionService;
use App\Support\School\SpreadsheetReader;
use App\Support\School\SpreadsheetWriter;
use Illuminate\Console\Command;

/**
 * Kenaikan kelas massal.
 *
 *   php artisan school:promote --from-year=2026/2027 --to-year=2027/2028                 (RENCANA saja)
 *   php artisan school:promote --from-year=... --to-year=... --map=C:\data\peta.xlsx       (dengan peta manual)
 *   php artisan school:promote --from-year=... --to-year=... --simpan --aktifkan           (jalankan + aktifkan tahun baru)
 *
 * File peta (opsional), kolom: kelas_asal, kelas_tujuan, nis
 *   - baris kelas : kelas_asal=7C, kelas_tujuan=8C (atau "lulus")
 *   - baris siswa : nis=2026001, kelas_tujuan=tinggal / lulus / keluar / nama kelas tujuan
 */
class SchoolPromote extends Command
{
    use PilihLembaga;

    protected $signature = 'school:promote
        {--company= : ID / nama lembaga}
        {--from-year= : ID / nama tahun ajaran asal}
        {--to-year= : ID / nama tahun ajaran tujuan (kelasnya harus sudah dibuat)}
        {--map= : File peta kelas / pengecualian siswa (.xlsx / .csv)}
        {--date= : Tanggal mulai di kelas baru Y-m-d (bawaan: tanggal mulai tahun tujuan)}
        {--out= : File rencana (.xlsx / .csv)}
        {--aktifkan : Jadikan tahun tujuan sebagai tahun ajaran aktif}
        {--simpan : Jalankan kenaikan kelas (tanpa ini hanya rencana)}';

    protected $description = 'Sekolah: kenaikan kelas massal (naik/tinggal/lulus); tanpa --simpan hanya menampilkan rencana';

    public function handle(PromotionService $naik): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }

        $dari = $this->tahun($cid, (string) $this->option('from-year'));
        $ke = $this->tahun($cid, (string) $this->option('to-year'));
        if (!$dari || !$ke) {
            $this->table(['ID', 'Tahun ajaran', 'Aktif'], AcademicYear::forSchool($cid)->orderBy('start_date')->get()->map(fn ($t) => [$t->id, $t->name, $t->is_active ? 'ya' : ''])->all());

            return self::FAILURE;
        }

        $petaKelas = [];
        $perSiswa = [];
        $salahPeta = [];
        if ($this->option('map')) {
            try {
                $isi = SpreadsheetReader::read($this->option('map'));
            } catch (\RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            [$petaKelas, $perSiswa, $salahPeta] = $naik->parseMap($cid, $dari->id, $ke->id, $isi['rows']);
        }

        try {
            $rencana = $naik->plan($cid, $dari->id, $ke->id, $petaKelas, $perSiswa);
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $rencana['errors'] = array_merge($salahPeta, $rencana['errors']);

        $this->info("Rencana kenaikan kelas {$dari->name} -> {$ke->name}: {$rencana['summary']['total']} siswa");
        $ringkas = [];
        foreach ($rencana['moves'] as $m) {
            $kunci = $m['kelas_asal'] . '|' . $m['aksi'] . '|' . $m['kelas_tujuan'];
            $ringkas[$kunci] = ($ringkas[$kunci] ?? 0) + 1;
        }
        $this->table(['Kelas asal', 'Aksi', 'Kelas tujuan', 'Jumlah'], collect($ringkas)->map(function ($n, $k) {
            [$a, $b, $c] = explode('|', $k);

            return [$a, $b, $c, $n];
        })->values()->all());

        $out = $this->option('out') ?: storage_path("app/laporan-sekolah/kenaikan_{$cid}_" . str_replace('/', '-', $dari->name) . '_ke_' . str_replace('/', '-', $ke->name) . '.xlsx');
        SpreadsheetWriter::write($out, array_map(fn ($m) => [
            'nis' => $m['nis'], 'nama' => $m['nama'], 'kelas_asal' => $m['kelas_asal'], 'aksi' => $m['aksi'], 'kelas_tujuan' => $m['kelas_tujuan'],
        ], $rencana['moves']), 'Rencana');
        $this->line("Rincian per siswa: {$out}");

        if ($rencana['errors']) {
            $this->newLine();
            $this->error(count($rencana['errors']) . ' kesalahan - kenaikan kelas TIDAK bisa dijalankan:');
            foreach ($rencana['errors'] as $e) {
                $this->line('  - ' . $e);
            }

            return self::FAILURE;
        }

        if (!$this->option('simpan')) {
            $this->info('Rencana valid. Jalankan lagi dengan --simpan untuk menerapkan' . ($this->option('aktifkan') ? '' : ' (tambahkan --aktifkan untuk sekaligus mengaktifkan tahun ajaran baru)') . '.');

            return self::SUCCESS;
        }

        $hasil = $naik->execute($cid, $rencana, $this->option('date') ?: null, (bool) $this->option('aktifkan'));
        $this->info("Selesai: naik {$hasil['naik']}, tinggal kelas {$hasil['tinggal']}, lulus {$hasil['lulus']}, keluar {$hasil['keluar']}, dilewati {$hasil['dilewati']}.");
        if ($this->option('aktifkan')) {
            $this->info("Tahun ajaran aktif sekarang: {$ke->name}");
        }

        return self::SUCCESS;
    }

    private function tahun(int $cid, string $nilai): ?AcademicYear
    {
        if ($nilai === '') {
            $this->error('Isi --from-year dan --to-year (ID atau nama, contoh 2026/2027).');

            return null;
        }
        $t = AcademicYear::forSchool($cid)->where(fn ($q) => $q->where('name', $nilai)->orWhere('id', ctype_digit($nilai) ? (int) $nilai : 0))->first();
        if (!$t) {
            $this->error("Tahun ajaran \"{$nilai}\" tidak ditemukan.");
        }

        return $t;
    }
}
