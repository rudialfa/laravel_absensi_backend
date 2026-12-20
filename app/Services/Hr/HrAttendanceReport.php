<?php

namespace App\Services\Hr;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyHoliday;
use App\Models\Leaves;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\User;
use App\Support\CompanySettings;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * W1: laporan absensi HR untuk web (hanya MEMBACA data).
 *   hari()  : status setiap karyawan pada satu tanggal (hadir / terlambat / izin / cuti / libur / tidak hadir / belum absen)
 *   bulan() : rekap per karyawan untuk satu bulan
 * Karyawan = akun role "employee" yang aktif (sama seperti rekap PDF di aplikasi).
 */
class HrAttendanceReport
{
    public const IZIN_TIDAK_MASUK = ['tidak_masuk', 'dinas_luar'];

    public function karyawan(Company $c): Collection
    {
        return User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'email', 'position', 'department', 'image_url']);
    }

    /** @return array{tanggal: Carbon, libur: ?string, rows: array<int, array>, ringkas: array<string, int>} */
    public function hari(Company $c, Carbon $tanggal): array
    {
        $tgl = $tanggal->toDateString();
        $orang = $this->karyawan($c);
        $ids = $orang->pluck('id');

        $absen = Attendance::where('company_id', $c->id)->whereDate('date', $tgl)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $izin = Permission::where('company_id', $c->id)->where('is_approved', true)->activeOn($tgl)->whereIn('user_id', $ids)->get()->groupBy('user_id');
        $cuti = Leaves::where('company_id', $c->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $tgl)->whereDate('end_date', '>=', $tgl)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $libur = $this->libur($c, $tanggal);
        $lewat = $tanggal->lt(Carbon::today());

        $rows = [];
        $ringkas = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'cuti' => 0, 'tidak_hadir' => 0, 'belum' => 0, 'libur' => 0];
        foreach ($orang as $u) {
            $a = $absen->get($u->id);
            $iz = $izin->get($u->id, collect());
            $ct = $cuti->get($u->id);
            [$kode, $label] = $this->status($a, $iz, $ct, $libur, $lewat);
            $ringkas[$kode === 'terlambat' ? 'terlambat' : $kode]++;
            if ($kode === 'terlambat') {
                $ringkas['hadir']++;
            }
            $rows[] = [
                'user' => $u,
                'kode' => $kode,
                'label' => $label,
                'masuk' => $a?->time_in ? substr($a->time_in, 0, 5) : null,
                'pulang' => $a?->time_out ? substr($a->time_out, 0, 5) : null,
                'telat' => (int) ($a->late_minutes ?? 0),
                'pulang_cepat' => (int) ($a->early_leave_minutes ?? 0),
                'cara' => $a ? $this->cara($a) : null,
                'foto_masuk' => $a?->photo_in,
                'foto_pulang' => $a?->photo_out,
                'catatan' => $a?->note,
                'izin' => $iz->map(fn ($p) => $p->type_label)->implode(', '),
            ];
        }

        return ['tanggal' => $tanggal, 'libur' => $libur, 'rows' => $rows, 'ringkas' => $ringkas];
    }

    /** @return array{awal: Carbon, akhir: Carbon, hari_kerja: int, rows: array<int, array>} */
    public function bulan(Company $c, int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhirBulan = $awal->copy()->endOfMonth()->startOfDay();
        $akhir = $akhirBulan->copy()->min(Carbon::today()); // hari mendatang belum dihitung
        $orang = $this->karyawan($c);
        $ids = $orang->pluck('id');

        $absen = Attendance::where('company_id', $c->id)->whereIn('user_id', $ids)
            ->whereBetween('date', [$awal->toDateString(), $akhirBulan->toDateString()])->get()
            ->groupBy('user_id')->map(fn ($g) => $g->keyBy(fn ($a) => Carbon::parse($a->date)->toDateString()));
        $izin = Permission::where('company_id', $c->id)->where('is_approved', true)->whereIn('user_id', $ids)
            ->whereIn('type', self::IZIN_TIDAK_MASUK)->whereDate('date_permission', '<=', $akhirBulan->toDateString())
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $awal->toDateString())
                ->orWhere(fn ($w) => $w->whereNull('end_date')->whereDate('date_permission', '>=', $awal->toDateString())))
            ->get()->groupBy('user_id');
        $cuti = Leaves::where('company_id', $c->id)->where('status', 'approved')->whereIn('user_id', $ids)
            ->whereDate('start_date', '<=', $akhirBulan->toDateString())->whereDate('end_date', '>=', $awal->toDateString())->get()->groupBy('user_id');
        $lembur = OvertimeRequest::where('company_id', $c->id)->where('status', 'approved')->whereIn('user_id', $ids)
            ->whereBetween('date', [$awal->toDateString(), $akhirBulan->toDateString()])->selectRaw('user_id, SUM(minutes) m')
            ->groupBy('user_id')->pluck('m', 'user_id');

        $hariKerja = [];
        if ($akhir->gte($awal)) {
            foreach (CarbonPeriod::create($awal, $akhir) as $d) {
                if (! $this->libur($c, $d)) {
                    $hariKerja[] = $d->toDateString();
                }
            }
        }

        $rows = [];
        foreach ($orang as $u) {
            $abs = $absen->get($u->id, collect());
            $hadir = $abs->filter(fn ($a) => $a->time_in)->count();
            $izinHari = $this->hariTercakup($izin->get($u->id, collect()), $hariKerja, 'date_permission', 'end_date');
            $cutiHari = $this->hariTercakup($cuti->get($u->id, collect()), $hariKerja, 'start_date', 'end_date');
            $tanpa = 0;
            foreach ($hariKerja as $d) {
                $a = $abs->get($d);
                if (! ($a && $a->time_in) && ! in_array($d, $izinHari, true) && ! in_array($d, $cutiHari, true)
                    && ! ($d === Carbon::today()->toDateString())) {
                    $tanpa++;
                }
            }
            $rows[] = [
                'user' => $u,
                'hadir' => $hadir,
                'tepat' => $abs->where('status', 'on_time')->count(),
                'terlambat' => $abs->where('late_minutes', '>', 0)->count(),
                'menit_telat' => (int) $abs->sum('late_minutes'),
                'pulang_cepat' => $abs->where('early_leave_minutes', '>', 0)->count(),
                'menit_pulang_cepat' => (int) $abs->sum('early_leave_minutes'),
                'izin' => count(array_diff($izinHari, $cutiHari)),
                'cuti' => count($cutiHari),
                'tanpa_keterangan' => $tanpa,
                'menit_lembur' => (int) ($lembur[$u->id] ?? 0),
                'lewat_scan' => $abs->where('in_method', 'qr')->count(),
            ];
        }

        return ['awal' => $awal, 'akhir' => $akhirBulan, 'hari_kerja' => count($hariKerja), 'rows' => $rows];
    }

    /** Riwayat satu karyawan dalam satu bulan (setiap tanggal sampai hari ini). */
    public function karyawanBulan(Company $c, User $u, int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth()->startOfDay()->min(Carbon::today());
        $hari = [];
        if ($akhir->gte($awal)) {
            foreach (CarbonPeriod::create($awal, $akhir) as $d) {
                $sehari = $this->hari($c, $d);
                $row = collect($sehari['rows'])->first(fn ($r) => (int) $r['user']->id === (int) $u->id);
                if ($row) {
                    $hari[] = ['tanggal' => $d->copy()] + $row;
                }
            }
        }

        return array_reverse($hari);
    }

    public function libur(Company $c, Carbon $d): ?string
    {
        $h = CompanyHoliday::where('company_id', $c->id)->activeOn($d->toDateString())->value('name');
        if ($h) {
            return $h;
        }

        return CompanySettings::isWorkDay($c, $d) ? null : 'Bukan hari kerja';
    }

    private function status(?Attendance $a, Collection $izin, ?Leaves $cuti, ?string $libur, bool $lewat): array
    {
        if ($a && $a->time_in) {
            return $a->late_minutes > 0 ? ['terlambat', "Terlambat {$a->late_minutes} mnt"] : ['hadir', 'Hadir'];
        }
        if ($cuti) {
            return ['cuti', 'Cuti'];
        }
        if ($izin->isNotEmpty()) {
            return ['izin', 'Izin: ' . $izin->map(fn ($p) => $p->type_label)->implode(', ')];
        }
        if ($libur) {
            return ['libur', $libur];
        }

        return $lewat ? ['tidak_hadir', 'Tidak hadir'] : ['belum', 'Belum absen'];
    }

    private function cara(Attendance $a): string
    {
        $m = fn ($x) => $x === 'qr' ? 'Scan kartu' : 'Aplikasi';
        $out = $a->time_out ? $m($a->out_method ?? null) : null;

        return $out && $out !== $m($a->in_method ?? null) ? $m($a->in_method ?? null) . ' / ' . $out : $m($a->in_method ?? null);
    }

    /** @return array<int, string> tanggal hari kerja yang tercakup */
    private function hariTercakup(Collection $items, array $hariKerja, string $mulai, string $selesai): array
    {
        $out = [];
        foreach ($items as $it) {
            $a = Carbon::parse($it->{$mulai})->toDateString();
            $b = $it->{$selesai} ? Carbon::parse($it->{$selesai})->toDateString() : $a;
            foreach ($hariKerja as $d) {
                if ($d >= $a && $d <= $b) {
                    $out[$d] = $d;
                }
            }
        }

        return array_values($out);
    }
}
