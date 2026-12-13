<?php

namespace App\Console\Commands;

use App\Services\School\SchoolQuota;
use App\Support\School\SchoolGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan semua lembaga sekolah: status operasional (gerbang langganan), paket, kuota siswa, jumlah unit.
 *
 *   php artisan school:tenants
 */
class SchoolTenants extends Command
{
    protected $signature = 'school:tenants';

    protected $description = 'Sekolah: daftar lembaga sekolah beserta status langganan & kuota siswa';

    public function handle(SchoolQuota $kuota): int
    {
        $daftar = DB::table('companies')->where('type', 'school')->orderBy('id')->get(['id', 'name']);
        if ($daftar->isEmpty()) {
            $this->line('(belum ada lembaga bertipe sekolah)');

            return self::SUCCESS;
        }
        $this->table(['ID', 'Sekolah', 'Status', 'Langganan', 'Berakhir', 'Paket', 'Siswa aktif', 'Unit'], $daftar->map(function ($c) use ($kuota) {
            $s = SchoolGate::status((int) $c->id);
            $batas = $kuota->batasSiswa((int) $c->id);

            return [
                $c->id,
                mb_substr($c->name, 0, 35),
                $s['kode'],
                $s['langganan'] ?? '-',
                $s['berakhir'] ? substr($s['berakhir'], 0, 10) : '-',
                $kuota->paket((int) $c->id)?->name ?? '-',
                $kuota->jumlahSiswaAktif((int) $c->id) . ' / ' . ($batas ?? 'tanpa batas'),
                DB::table('school_units')->where('company_id', $c->id)->count(),
            ];
        })->all());

        return self::SUCCESS;
    }
}
