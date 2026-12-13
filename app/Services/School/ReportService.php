<?php

namespace App\Services\School;

use App\Models\School\ActivityAttendance;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentClassHistory;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rekap & laporan absensi. Semua method mengembalikan daftar baris (array asosiatif)
 * yang siap ditampilkan atau diekspor ke Excel/CSV lewat App\Support\School\SpreadsheetWriter.
 * Kunci yang diawali "_" (misalnya "_id") untuk dipakai aplikasi, tidak ikut diekspor.
 *
 * Istilah:
 * - hari_sekolah   : hari sekolah unit dalam rentang (sesuai school_days), dikurangi hari libur,
 *                    dan dibatasi tanggal masuk/keluar siswa (atau masa siswa di kelas itu).
 * - belum_tercatat : hari sekolah yang tidak punya catatan absensi sama sekali.
 * - persen_hadir   : (hadir + terlambat) / hari_sekolah x 100.
 */
class ReportService
{
    public const MAX_HARI = 366;

    /** @var array<string, array<int, string>> */
    private array $cacheHari = [];

    // =================================================================
    // SISWA
    // =================================================================

    /** Rekap per siswa dalam rentang tanggal (bisa dibatasi satu kelas atau satu unit). */
    public function studentRecap(int $companyId, string $dari, string $sampai, ?int $kelasId = null, ?int $unitId = null): array
    {
        return SchoolContext::run($companyId, fn () => $this->studentRecapIsi($companyId, $dari, $sampai, $kelasId, $unitId));
    }

    private function studentRecapIsi(int $companyId, string $dari, string $sampai, ?int $kelasId = null, ?int $unitId = null): array
    {
        [$dari, $sampai] = $this->rentang($dari, $sampai);

        $kelas = $kelasId ? SchoolClass::forSchool($companyId)->findOrFail($kelasId) : null;

        $idTercatat = DB::table('student_attendances')
            ->where('company_id', $companyId)
            ->whereBetween('date', [$dari, $sampai])
            ->when($kelasId, fn ($q) => $q->where('school_class_id', $kelasId))
            ->when($unitId && !$kelasId, fn ($q) => $q->where('school_unit_id', $unitId))
            ->distinct()->pluck('student_id');

        $siswa = Student::forSchool($companyId)
            ->with(['unit', 'currentClass'])
            ->where(function ($q) use ($kelasId, $unitId, $idTercatat) {
                $q->whereIn('id', $idTercatat);
                if ($kelasId) {
                    $q->orWhere('current_class_id', $kelasId);
                } else {
                    $q->orWhere(fn ($w) => $w->where('status', 'aktif')->when($unitId, fn ($x) => $x->where('school_unit_id', $unitId)));
                }
            })
            ->get();

        if ($siswa->isEmpty()) {
            return [];
        }

        $hitung = DB::table('student_attendances')
            ->where('company_id', $companyId)
            ->whereBetween('date', [$dari, $sampai])
            ->whereIn('student_id', $siswa->pluck('id'))
            ->when($kelasId, fn ($q) => $q->where('school_class_id', $kelasId))
            ->groupBy('student_id', 'status')
            ->selectRaw('student_id, status, COUNT(*) as jumlah, SUM(late_minutes) as menit')
            ->get()
            ->groupBy('student_id');

        $masaKelas = $kelasId
            ? StudentClassHistory::forSchool($companyId)->where('school_class_id', $kelasId)->whereIn('student_id', $siswa->pluck('id'))->get()->groupBy('student_id')
            : collect();

        $hasil = [];
        foreach ($siswa as $s) {
            $unit = $kelas?->unit ?? $s->unit;
            $hari = $unit ? $this->hariSekolah($unit, $dari, $sampai) : [];

            if ($kelasId) {
                $periode = $masaKelas->get($s->id, collect());
                $hari = array_values(array_filter($hari, function ($d) use ($periode) {
                    foreach ($periode as $p) {
                        $mulai = $p->started_at?->toDateString();
                        $akhir = $p->ended_at?->toDateString();
                        if ((!$mulai || $d >= $mulai) && (!$akhir || $d < $akhir)) {
                            return true;
                        }
                    }

                    return false;
                }));
            } else {
                $masuk = $s->entered_at?->toDateString();
                $keluar = $s->left_at?->toDateString();
                $hari = array_values(array_filter($hari, fn ($d) => (!$masuk || $d >= $masuk) && (!$keluar || $d <= $keluar)));
            }

            $baris = $this->hitungStatus($hitung->get($s->id, collect()), ['hadir', 'terlambat', 'izin', 'sakit', 'alpa']);
            $jumlahHari = count($hari);
            $tercatat = array_sum(array_intersect_key($baris, array_flip(['hadir', 'terlambat', 'izin', 'sakit', 'alpa'])));

            $hasil[] = [
                '_id'             => $s->id,
                'nis'             => $s->nis,
                'nama'            => $s->name,
                'kelas'           => $kelas?->name ?? $s->currentClass?->name ?? '',
                'hari_sekolah'    => $jumlahHari,
                'hadir'           => $baris['hadir'],
                'terlambat'       => $baris['terlambat'],
                'menit_terlambat' => $baris['_menit'],
                'izin'            => $baris['izin'],
                'sakit'           => $baris['sakit'],
                'alpa'            => $baris['alpa'],
                'belum_tercatat'  => max(0, $jumlahHari - $tercatat),
                'persen_hadir'    => $this->persen($baris['hadir'] + $baris['terlambat'], $jumlahHari),
            ];
        }

        usort($hasil, fn ($a, $b) => [$a['kelas'], $a['nama']] <=> [$b['kelas'], $b['nama']]);

        return $hasil;
    }

    /** Rekap per kelas (tahun ajaran aktif bila tidak disebut). */
    public function classRecap(int $companyId, string $dari, string $sampai, ?int $tahunId = null, ?int $unitId = null): array
    {
        return SchoolContext::run($companyId, fn () => $this->classRecapIsi($companyId, $dari, $sampai, $tahunId, $unitId));
    }

    private function classRecapIsi(int $companyId, string $dari, string $sampai, ?int $tahunId = null, ?int $unitId = null): array
    {
        [$dari, $sampai] = $this->rentang($dari, $sampai);

        $tahunId ??= DB::table('academic_years')->where('company_id', $companyId)->where('is_active', true)->value('id');
        if (!$tahunId) {
            throw new DomainException('Belum ada tahun ajaran aktif.');
        }

        $daftar = SchoolClass::forSchool($companyId)
            ->where('academic_year_id', $tahunId)
            ->when($unitId, fn ($q) => $q->where('school_unit_id', $unitId))
            ->with(['unit', 'homeroomTeacher'])
            ->orderBy('school_unit_id')->orderBy('grade_level')->orderBy('name')
            ->get();

        $hasil = [];
        foreach ($daftar as $k) {
            $rekap = $this->studentRecapIsi($companyId, $dari, $sampai, $k->id);
            $jumlah = fn (string $kolom) => array_sum(array_column($rekap, $kolom));
            $hari = $jumlah('hari_sekolah');

            $hasil[] = [
                '_id'            => $k->id,
                'unit'           => $k->unit?->name ?? '',
                'kelas'          => $k->name,
                'wali_kelas'     => $k->homeroomTeacher?->name ?? '',
                'jumlah_siswa'   => Student::forSchool($companyId)->where('current_class_id', $k->id)->where('status', 'aktif')->count(),
                'hari_efektif'   => $hari,
                'hadir'          => $jumlah('hadir'),
                'terlambat'      => $jumlah('terlambat'),
                'izin'           => $jumlah('izin'),
                'sakit'          => $jumlah('sakit'),
                'alpa'           => $jumlah('alpa'),
                'belum_tercatat' => $jumlah('belum_tercatat'),
                'persen_hadir'   => $this->persen($jumlah('hadir') + $jumlah('terlambat'), $hari),
            ];
        }

        return $hasil;
    }

    /** Absensi semua siswa pada satu tanggal (status kosong = belum_tercatat / libur). */
    public function dailyReport(int $companyId, string $tanggal, ?int $kelasId = null, ?int $unitId = null): array
    {
        return SchoolContext::run($companyId, fn () => $this->dailyReportIsi($companyId, $tanggal, $kelasId, $unitId));
    }

    private function dailyReportIsi(int $companyId, string $tanggal, ?int $kelasId = null, ?int $unitId = null): array
    {
        [$tgl] = $this->rentang($tanggal, $tanggal);

        $catatan = DB::table('student_attendances')
            ->where('company_id', $companyId)
            ->where('date', $tgl)
            ->when($kelasId, fn ($q) => $q->where('school_class_id', $kelasId))
            ->when($unitId && !$kelasId, fn ($q) => $q->where('school_unit_id', $unitId))
            ->get()
            ->keyBy('student_id');

        $siswa = Student::forSchool($companyId)
            ->with(['unit', 'currentClass'])
            ->where(function ($q) use ($catatan, $kelasId, $unitId) {
                $q->whereIn('id', $catatan->keys())
                    ->orWhere(fn ($w) => $w->where('status', 'aktif')
                        ->when($kelasId, fn ($x) => $x->where('current_class_id', $kelasId))
                        ->when($unitId && !$kelasId, fn ($x) => $x->where('school_unit_id', $unitId)));
            })
            ->get();

        $kelasNama = SchoolClass::forSchool($companyId)->pluck('name', 'id');

        $hasil = [];
        foreach ($siswa as $s) {
            $c = $catatan->get($s->id);
            $tz = $s->unit?->timezone ?: config('app.timezone');
            $jam = fn ($v) => $v ? Carbon::parse($v, config('app.timezone'))->setTimezone($tz)->format('H:i') : '';

            if ($c) {
                $status = $c->status;
            } else {
                $status = ($s->unit && in_array($tgl, $this->hariSekolah($s->unit, $tgl, $tgl), true)) ? 'belum_tercatat' : 'libur';
            }

            $hasil[] = [
                '_id'             => $s->id,
                'nis'             => $s->nis,
                'nama'            => $s->name,
                'kelas'           => $c && $c->school_class_id ? ($kelasNama[$c->school_class_id] ?? '') : ($s->currentClass?->name ?? ''),
                'status'          => $status,
                'jam_masuk'       => $jam($c->check_in_at ?? null),
                'jam_pulang'      => $jam($c->check_out_at ?? null),
                'menit_terlambat' => (int) ($c->late_minutes ?? 0),
                'keterangan'      => (string) ($c->notes ?? ''),
            ];
        }

        usort($hasil, fn ($a, $b) => [$a['kelas'], $a['nama']] <=> [$b['kelas'], $b['nama']]);

        return $hasil;
    }

    // =================================================================
    // PEGAWAI
    // =================================================================

    public function staffRecap(int $companyId, string $dari, string $sampai): array
    {
        return SchoolContext::run($companyId, fn () => $this->staffRecapIsi($companyId, $dari, $sampai));
    }

    private function staffRecapIsi(int $companyId, string $dari, string $sampai): array
    {
        [$dari, $sampai] = $this->rentang($dari, $sampai);

        $hitung = DB::table('staff_attendances')
            ->where('company_id', $companyId)
            ->whereBetween('date', [$dari, $sampai])
            ->groupBy('user_id', 'status')
            ->selectRaw('user_id, status, COUNT(*) as jumlah, SUM(late_minutes) as menit')
            ->get()
            ->groupBy('user_id');

        $pegawai = User::query()
            ->where('company_id', $companyId)
            ->whereIn('role', SchoolStaff::ROLES)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $hitung->keys()))
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $hasil = [];
        foreach ($pegawai as $p) {
            $b = $this->hitungStatus($hitung->get($p->id, collect()), ['hadir', 'terlambat', 'izin', 'sakit', 'dinas', 'alpa']);
            $hasil[] = [
                '_id'             => $p->id,
                'nama'            => $p->name,
                'role'            => $p->role,
                'hadir'           => $b['hadir'],
                'terlambat'       => $b['terlambat'],
                'menit_terlambat' => $b['_menit'],
                'izin'            => $b['izin'],
                'sakit'           => $b['sakit'],
                'dinas'           => $b['dinas'],
                'alpa'            => $b['alpa'],
                'total_tercatat'  => $b['_total'],
            ];
        }

        return $hasil;
    }

    // =================================================================
    // KEGIATAN & ASRAMA
    // =================================================================

    public function activityRecap(int $companyId, string $dari, string $sampai, ?int $kegiatanId = null): array
    {
        return SchoolContext::run($companyId, fn () => $this->activityRecapIsi($companyId, $dari, $sampai, $kegiatanId));
    }

    private function activityRecapIsi(int $companyId, string $dari, string $sampai, ?int $kegiatanId = null): array
    {
        [$dari, $sampai] = $this->rentang($dari, $sampai);

        $hitung = DB::table('activity_attendances')
            ->where('company_id', $companyId)
            ->whereBetween('date', [$dari, $sampai])
            ->when($kegiatanId, fn ($q) => $q->where('school_activity_id', $kegiatanId))
            ->groupBy('school_activity_id', 'student_id', 'status')
            ->selectRaw('school_activity_id, student_id, status, COUNT(*) as jumlah, SUM(late_minutes) as menit')
            ->get()
            ->groupBy(fn ($r) => $r->school_activity_id . '-' . $r->student_id);

        if ($hitung->isEmpty()) {
            return [];
        }

        $kegiatan = SchoolActivity::forSchool($companyId)->pluck('name', 'id');
        $siswa = Student::forSchool($companyId)->withTrashed()->with('currentClass')
            ->whereIn('id', $hitung->flatten()->pluck('student_id')->unique())->get()->keyBy('id');

        $hasil = [];
        foreach ($hitung as $kelompok) {
            $pertama = $kelompok->first();
            $s = $siswa->get($pertama->student_id);
            $b = $this->hitungStatus($kelompok, ActivityAttendance::STATUS);
            $hasil[] = [
                '_id'           => $pertama->student_id,
                'kegiatan'      => $kegiatan[$pertama->school_activity_id] ?? '',
                'nis'           => $s?->nis ?? '',
                'nama'          => $s?->name ?? '',
                'kelas'         => $s?->currentClass?->name ?? '',
                'hadir'         => $b['hadir'],
                'terlambat'     => $b['terlambat'],
                'izin'          => $b['izin'],
                'sakit'         => $b['sakit'],
                'alpa'          => $b['alpa'],
                'sesi_tercatat' => $b['_total'],
                'persen_hadir'  => $this->persen($b['hadir'] + $b['terlambat'], $b['_total']),
            ];
        }

        usort($hasil, fn ($a, $b) => [$a['kegiatan'], $a['kelas'], $a['nama']] <=> [$b['kegiatan'], $b['kelas'], $b['nama']]);

        return $hasil;
    }

    public function dormRecap(int $companyId, string $dari, string $sampai, ?int $asramaId = null): array
    {
        return SchoolContext::run($companyId, fn () => $this->dormRecapIsi($companyId, $dari, $sampai, $asramaId));
    }

    private function dormRecapIsi(int $companyId, string $dari, string $sampai, ?int $asramaId = null): array
    {
        [$dari, $sampai] = $this->rentang($dari, $sampai);

        $tz = DB::table('school_units')->where('company_id', $companyId)->orderBy('id')->value('timezone') ?: config('app.timezone');
        $awal  = Carbon::parse($dari . ' 00:00:00', $tz)->setTimezone(config('app.timezone'));
        $akhir = Carbon::parse($sampai . ' 23:59:59', $tz)->setTimezone(config('app.timezone'));

        $gerak = DB::table('dorm_movements')
            ->where('company_id', $companyId)
            ->whereBetween('moved_at', [$awal, $akhir])
            ->when($asramaId, fn ($q) => $q->where('dormitory_id', $asramaId))
            ->groupBy('student_id')
            ->selectRaw("student_id,
                SUM(CASE WHEN direction = 'keluar' THEN 1 ELSE 0 END) as keluar,
                SUM(CASE WHEN flag = 'tanpa_izin' THEN 1 ELSE 0 END) as tanpa_izin,
                SUM(CASE WHEN flag = 'terlambat' THEN 1 ELSE 0 END) as terlambat,
                SUM(CASE WHEN flag = 'terlambat' THEN late_minutes ELSE 0 END) as menit")
            ->get()->keyBy('student_id');

        $izin = DB::table('boarding_leaves')
            ->where('company_id', $companyId)
            ->whereIn('status', ['disetujui', 'keluar', 'selesai'])
            ->whereBetween('depart_at', [$awal, $akhir])
            ->when($asramaId, fn ($q) => $q->where('dormitory_id', $asramaId))
            ->groupBy('student_id')
            ->selectRaw('student_id, COUNT(*) as jumlah')
            ->pluck('jumlah', 'student_id');

        $penghuni = DB::table('dorm_residents as r')
            ->join('dormitories as d', 'd.id', '=', 'r.dormitory_id')
            ->leftJoin('dorm_rooms as k', 'k.id', '=', 'r.dorm_room_id')
            ->where('r.company_id', $companyId)
            ->whereNull('r.end_date')
            ->when($asramaId, fn ($q) => $q->where('r.dormitory_id', $asramaId))
            ->get(['r.student_id', 'd.name as asrama', 'k.name as kamar'])
            ->keyBy('student_id');

        $ids = $penghuni->keys()->merge($gerak->keys())->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $siswa = Student::forSchool($companyId)->withTrashed()->whereIn('id', $ids)->get()->keyBy('id');
        $diLuar = app(BoardingService::class)->outsideNow($companyId, $asramaId)->pluck('student_id')->map(fn ($v) => (int) $v)->all();

        $hasil = [];
        foreach ($ids as $id) {
            $s = $siswa->get($id);
            $g = $gerak->get($id);
            $p = $penghuni->get($id);
            $hasil[] = [
                '_id'               => (int) $id,
                'asrama'            => $p->asrama ?? '(sudah tidak mukim)',
                'kamar'             => $p->kamar ?? '',
                'nis'               => $s?->nis ?? '',
                'nama'              => $s?->name ?? '',
                'keluar'            => (int) ($g->keluar ?? 0),
                'keluar_tanpa_izin' => (int) ($g->tanpa_izin ?? 0),
                'kembali_terlambat' => (int) ($g->terlambat ?? 0),
                'menit_terlambat'   => (int) ($g->menit ?? 0),
                'izin_keluar'       => (int) ($izin[$id] ?? 0),
                'posisi_sekarang'   => in_array((int) $id, $diLuar, true) ? 'di luar' : 'di dalam',
            ];
        }

        usort($hasil, fn ($a, $b) => [$a['asrama'], $a['kamar'], $a['nama']] <=> [$b['asrama'], $b['kamar'], $b['nama']]);

        return $hasil;
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** Tanggal-tanggal hari sekolah unit dalam rentang (hari libur sudah dikeluarkan). @return array<int, string> */
    public function hariSekolah(SchoolUnit $unit, string $dari, string $sampai): array
    {
        $kunci = "{$unit->id}|{$dari}|{$sampai}";
        if (isset($this->cacheHari[$kunci])) {
            return $this->cacheHari[$kunci];
        }

        $libur = [];
        SchoolHoliday::forSchool((int) $unit->company_id)
            ->where('start_date', '<=', $sampai)
            ->where('end_date', '>=', $dari)
            ->where(fn ($q) => $q->whereNull('school_unit_id')->orWhere('school_unit_id', $unit->id))
            ->get(['start_date', 'end_date'])
            ->each(function ($h) use (&$libur) {
                foreach (CarbonPeriod::create($h->start_date, $h->end_date) as $d) {
                    $libur[$d->toDateString()] = true;
                }
            });

        $hari = [];
        foreach (CarbonPeriod::create($dari, $sampai) as $d) {
            if ($unit->isSchoolDay($d) && !isset($libur[$d->toDateString()])) {
                $hari[] = $d->toDateString();
            }
        }

        return $this->cacheHari[$kunci] = $hari;
    }

    /** @return array{0: string, 1: string} */
    private function rentang(string $dari, string $sampai): array
    {
        try {
            $a = Carbon::createFromFormat('!Y-m-d', $dari);
            $b = Carbon::createFromFormat('!Y-m-d', $sampai);
        } catch (\Throwable) {
            throw new DomainException('Format tanggal harus Y-m-d, contoh 2026-12-01.');
        }
        if (!$a || !$b) {
            throw new DomainException('Format tanggal harus Y-m-d, contoh 2026-12-01.');
        }
        if ($b->lt($a)) {
            throw new DomainException('Tanggal akhir harus sama atau sesudah tanggal awal.');
        }
        if ($a->diffInDays($b) + 1 > self::MAX_HARI) {
            throw new DomainException('Rentang laporan paling panjang ' . self::MAX_HARI . ' hari.');
        }

        return [$a->toDateString(), $b->toDateString()];
    }

    /** @param Collection<int, object> $baris hasil groupBy status @return array<string, int> */
    private function hitungStatus(Collection $baris, array $daftarStatus): array
    {
        $hasil = array_fill_keys($daftarStatus, 0) + ['_menit' => 0, '_total' => 0];
        foreach ($baris as $r) {
            if (array_key_exists($r->status, $hasil)) {
                $hasil[$r->status] += (int) $r->jumlah;
            }
            $hasil['_menit'] += (int) ($r->menit ?? 0);
            $hasil['_total'] += (int) $r->jumlah;
        }

        return $hasil;
    }

    private function persen(int $bagian, int $dari): ?float
    {
        return $dari > 0 ? round($bagian * 100 / $dari, 1) : null;
    }
}
