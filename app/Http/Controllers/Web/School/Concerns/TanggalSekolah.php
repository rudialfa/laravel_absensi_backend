<?php

namespace App\Http\Controllers\Web\School\Concerns;

use App\Models\School\SchoolUnit;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W5: tanggal "hari ini" menurut zona waktu sekolah (unit pertama), sama seperti API absensi sekolah. */
trait TanggalSekolah
{
    protected function zonaSekolah(): string
    {
        return SchoolUnit::orderBy('id')->value('timezone') ?: config('app.timezone');
    }

    protected function hariIni(): string
    {
        return now($this->zonaSekolah())->toDateString();
    }

    /** Tanggal dari query (Y-m-d); kosong / salah / masa depan -> hari ini. */
    protected function tanggalDari(Request $request, string $kunci = 'tanggal'): string
    {
        $v = (string) $request->query($kunci, '');
        $hariIni = $this->hariIni();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! strtotime($v) || $v > $hariIni) {
            return $hariIni;
        }

        return $v;
    }

    /** Rentang laporan ?dari=&sampai= (bawaan: awal bulan ini s/d hari ini). @return array{0: string, 1: string} */
    protected function rentangDari(Request $request): array
    {
        $hariIni = $this->hariIni();
        $dari = (string) $request->query('dari', '');
        $sampai = (string) $request->query('sampai', '');
        $ok = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v);
        $dari = $ok($dari) ? $dari : Carbon::parse($hariIni)->startOfMonth()->toDateString();
        $sampai = $ok($sampai) ? min($sampai, $hariIni) : $hariIni;
        if ($sampai < $dari) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai];
    }
}
