<?php

namespace App\Services\Pondok;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Permission;
use App\Models\User;
use App\Services\Hr\HrAttendanceReport;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * W9a: laporan absensi santri untuk web ustadz (hanya MEMBACA data; tabel sama dengan aplikasi HP: attendances, permissions).
 *   hari()       : status setiap santri pada satu tanggal (hadir / terlambat / izin / libur / tidak hadir / belum absen)
 *   bulan()      : rekap per santri untuk satu bulan
 *   santriBulan(): riwayat harian satu santri
 * Izin santri dihitung bila sudah disetujui ustadz (izin santri tidak punya jenis; tanggal_selesai kosong = 1 hari).
 * Hari libur & hari kerja memakai aturan yang sama dengan absensi perusahaan (HrAttendanceReport::libur).
 */
class PondokAttendanceReport
{
    public function __construct(private HrAttendanceReport $hr) {}

    public function santri(Company $c): Collection
    {
        return User::where('company_id', $c->id)->where('role', 'santri')->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'email', 'position', 'department', 'image_url']);
    }

    public function libur(Company $c, Carbon $d): ?string
    {
        return $this->hr->libur($c, $d);
    }

    /** @return Collection<int, Collection<int, Permission>> izin disetujui per santri yang mencakup tanggal-tanggal [awal, akhir] */
    private function izin(Company $c, Collection $ids, string $awal, string $akhir): Collection
    {
        return Permission::where('company_id', $c->id)->where('is_approved', true)->whereIn('user_id', $ids)
            ->whereDate('date_permission', '<=', $akhir)
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $awal)
                ->orWhere(fn ($w) => $w->whereNull('end_date')->whereDate('date_permission', '>=', $awal)))
            ->get()->groupBy('user_id');
    }

    private static function mencakup(Permission $p, string $tgl): bool
    {
        $a = Carbon::parse($p->date_permission)->toDateString();
        $b = $p->end_date ? Carbon::parse($p->end_date)->toDateString() : $a;

        return $tgl >= $a && $tgl <= $b;
    }

    /** @return array{tanggal: Carbon, libur: ?string, rows: array<int, array>, ringkas: array<string, int>} */
    public function hari(Company $c, Carbon $tanggal): array
    {
        $tgl = $tanggal->toDateString();
        $orang = $this->santri($c);
        $ids = $orang->pluck('id');
        $absen = Attendance::where('company_id', $c->id)->whereDate('date', $tgl)->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $izin = $this->izin($c, $ids, $tgl, $tgl);
        $libur = $this->libur($c, $tanggal);
        $lewat = $tanggal->lt(Carbon::today());

        $rows = [];
        $ringkas = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'tidak_hadir' => 0, 'belum' => 0, 'libur' => 0];
        foreach ($orang as $u) {
            $a = $absen->get($u->id);
            $iz = $izin->get($u->id, collect())->filter(fn ($p) => self::mencakup($p, $tgl));
            [$kode, $label] = match (true) {
                (bool) $a?->time_in => $a->late_minutes > 0 ? ['terlambat', "Terlambat {$a->late_minutes} mnt"] : ['hadir', 'Hadir'],
                $iz->isNotEmpty() => ['izin', 'Izin'],
                $libur !== null => ['libur', $libur],
                default => $lewat ? ['tidak_hadir', 'Tidak hadir'] : ['belum', 'Belum absen'],
            };
            $ringkas[$kode]++;
            if ($kode === 'terlambat') {
                $ringkas['hadir']++;
            }
            $rows[] = [
                'user' => $u, 'kode' => $kode, 'label' => $label,
                'masuk' => $a?->time_in ? substr((string) $a->time_in, 0, 5) : null,
                'pulang' => $a?->time_out ? substr((string) $a->time_out, 0, 5) : null,
                'telat' => (int) ($a->late_minutes ?? 0),
                'pulang_cepat' => (int) ($a->early_leave_minutes ?? 0),
                'cara' => $a ? ($a->marked_by ? 'Dicatat ustadz' : 'Aplikasi santri') : null,
                'izin' => $iz->pluck('reason')->filter()->implode('; '),
            ];
        }

        return ['tanggal' => $tanggal, 'libur' => $libur, 'rows' => $rows, 'ringkas' => $ringkas];
    }

    /** @return array{awal: Carbon, akhir: Carbon, hari_kerja: int, rows: array<int, array>} */
    public function bulan(Company $c, int $tahun, int $bulan, ?int $hanyaSantri = null): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhirBulan = $awal->copy()->endOfMonth()->startOfDay();
        $akhir = $akhirBulan->copy()->min(Carbon::today());
        $orang = $this->santri($c)->when($hanyaSantri, fn ($x) => $x->where('id', $hanyaSantri))->values();
        $ids = $orang->pluck('id');
        $absen = Attendance::where('company_id', $c->id)->whereIn('user_id', $ids)
            ->whereBetween('date', [$awal->toDateString(), $akhirBulan->toDateString()])->get()
            ->groupBy('user_id')->map(fn ($g) => $g->keyBy(fn ($a) => Carbon::parse($a->date)->toDateString()));
        $izin = $this->izin($c, $ids, $awal->toDateString(), $akhirBulan->toDateString());

        $hariKerja = [];
        if ($akhir->gte($awal)) {
            foreach (CarbonPeriod::create($awal, $akhir) as $d) {
                if (! $this->libur($c, $d)) {
                    $hariKerja[] = $d->toDateString();
                }
            }
        }
        $hariIni = Carbon::today()->toDateString();

        $rows = [];
        foreach ($orang as $u) {
            $abs = $absen->get($u->id, collect());
            $iz = $izin->get($u->id, collect());
            $izinHari = 0;
            $tanpa = 0;
            foreach ($hariKerja as $d) {
                $a = $abs->get($d);
                if ($a && $a->time_in) {
                    continue;
                }
                if ($iz->contains(fn ($p) => self::mencakup($p, $d))) {
                    $izinHari++;
                } elseif ($d !== $hariIni) {
                    $tanpa++;
                }
            }
            $rows[] = [
                'user' => $u,
                'hadir' => $abs->filter(fn ($a) => $a->time_in)->count(),
                'tepat' => $abs->filter(fn ($a) => $a->time_in && (int) $a->late_minutes === 0)->count(),
                'terlambat' => $abs->where('late_minutes', '>', 0)->count(),
                'menit_telat' => (int) $abs->sum('late_minutes'),
                'pulang_cepat' => $abs->where('early_leave_minutes', '>', 0)->count(),
                'izin' => $izinHari,
                'tanpa_keterangan' => $tanpa,
            ];
        }

        return ['awal' => $awal, 'akhir' => $akhirBulan, 'hari_kerja' => count($hariKerja), 'rows' => $rows];
    }

    /** Riwayat satu santri dalam satu bulan (setiap tanggal sampai hari ini, terbaru di atas). */
    public function santriBulan(Company $c, User $u, int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth()->startOfDay()->min(Carbon::today());
        if ($akhir->lt($awal)) {
            return [];
        }
        $absen = Attendance::where('company_id', $c->id)->where('user_id', $u->id)
            ->whereBetween('date', [$awal->toDateString(), $akhir->toDateString()])->get()
            ->keyBy(fn ($a) => Carbon::parse($a->date)->toDateString());
        $izin = $this->izin($c, collect([$u->id]), $awal->toDateString(), $akhir->toDateString())->get($u->id, collect());
        $hariIni = Carbon::today()->toDateString();
        $hari = [];
        foreach (CarbonPeriod::create($awal, $akhir) as $d) {
            $tgl = $d->toDateString();
            $a = $absen->get($tgl);
            $iz = $izin->filter(fn ($p) => self::mencakup($p, $tgl));
            $libur = $this->libur($c, $d);
            [$kode, $label] = match (true) {
                (bool) $a?->time_in => $a->late_minutes > 0 ? ['terlambat', "Terlambat {$a->late_minutes} mnt"] : ['hadir', 'Hadir'],
                $iz->isNotEmpty() => ['izin', 'Izin'],
                $libur !== null => ['libur', $libur],
                default => $tgl < $hariIni ? ['tidak_hadir', 'Tidak hadir'] : ['belum', 'Belum absen'],
            };
            $hari[] = ['tanggal' => $d->copy(), 'kode' => $kode, 'label' => $label,
                'masuk' => $a?->time_in ? substr((string) $a->time_in, 0, 5) : null,
                'pulang' => $a?->time_out ? substr((string) $a->time_out, 0, 5) : null,
                'izin' => $iz->pluck('reason')->filter()->implode('; ')];
        }

        return array_reverse($hari);
    }
}
