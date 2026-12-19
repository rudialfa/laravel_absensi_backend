<?php

namespace App\Services\School;

use App\Models\School\AcademicYear;
use App\Models\School\LessonAttendance;
use App\Models\School\PointThreshold;
use App\Models\School\PointThresholdHit;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentPoint;
use App\Models\School\ViolationType;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Poin pelanggaran & prestasi (tahap S7d).
 *
 * - Poin manual: dicatat guru / BK / admin (catatManual), bisa dibatalkan dengan alasan (batalkan).
 * - Poin otomatis (sinkron): dari absensi harian (terlambat, alpa) dan dari alpa jam pelajaran
 *   (hanya bila siswa hari itu hadir di sekolah, jadi bolos pelajaran; alpa seharian tidak dihitung dobel per jam).
 *   Satu baris absensi = paling banyak satu poin. Bila statusnya dikoreksi (alpa -> izin), poinnya dibatalkan otomatis;
 *   bila kembali, poinnya dipulihkan.
 * - Total poin per periode (unit.point_period: "tahun" ajaran atau "semester") = pelanggaran - prestasi.
 * - Ambang tindakan dicatat sekali per siswa per periode; ambang yang belum ditangani hilang lagi bila total turun.
 */
class PointService
{
    public const PERIODE = ['tahun', 'semester'];

    private const PEMBATAL = ['admin', 'kepsek'];

    // =================================================================
    // Poin manual
    // =================================================================

    public function catatManual(Student $siswa, ViolationType $jenis, string $tanggal, User $oleh, ?string $catatan = null): StudentPoint
    {
        return SchoolContext::run((int) $siswa->company_id, function () use ($siswa, $jenis, $tanggal, $oleh, $catatan) {
            $tanggal = Carbon::parse($tanggal)->toDateString();
            $this->periksaPencatat($oleh, (int) $siswa->company_id);
            if ((int) $jenis->company_id !== (int) $siswa->company_id) {
                throw new DomainException('Jenis pelanggaran bukan milik sekolah siswa ini.');
            }
            if (!$jenis->is_active) {
                throw new DomainException("Jenis \"{$jenis->name}\" sudah tidak aktif.");
            }
            if ($jenis->auto_source !== null) {
                throw new DomainException("Jenis \"{$jenis->name}\" dicatat otomatis dari absensi, tidak bisa dicatat manual.");
            }
            if (!$jenis->berlakuUntukUnit($siswa->school_unit_id)) {
                throw new DomainException("Jenis \"{$jenis->name}\" tidak berlaku untuk unit siswa ini.");
            }
            if ($siswa->status !== 'aktif') {
                throw new DomainException("Siswa {$siswa->name} berstatus {$siswa->status}.");
            }
            if ($tanggal > $this->hariIni($siswa)) {
                throw new DomainException('Tanggal pelanggaran tidak boleh di masa depan.');
            }

            $poin = DB::transaction(function () use ($siswa, $jenis, $tanggal, $oleh, $catatan) {
                $p = $this->buatPoin($siswa, $jenis, $tanggal, 'manual', null, null, $oleh->id, $catatan);
                $this->cekAmbang($siswa, $tanggal);

                return $p;
            });

            return $poin;
        });
    }

    public function batalkan(StudentPoint $poin, User $oleh, string $alasan): StudentPoint
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }
        if ($poin->voided_at !== null) {
            throw new DomainException('Poin ini sudah dibatalkan.');
        }
        if ((int) $oleh->company_id !== (int) $poin->company_id) {
            throw new DomainException('Akun ini bukan milik sekolah tersebut.');
        }
        $pencatat = $poin->source === 'manual' && (int) $poin->recorded_by === (int) $oleh->id
            && $poin->created_at && $poin->created_at->gte(now()->subDays(7));
        if (!in_array($oleh->role, self::PEMBATAL, true) && !$pencatat) {
            throw new DomainException('Hanya admin / kepala sekolah, atau pencatatnya sendiri dalam 7 hari, yang boleh membatalkan poin.');
        }

        return SchoolContext::run((int) $poin->company_id, fn () => DB::transaction(function () use ($poin, $oleh, $alasan) {
            $poin->forceFill(['voided_at' => now(), 'voided_by' => $oleh->id, 'void_reason' => mb_substr($alasan, 0, 255)])->save();
            $siswa = Student::withTrashed()->find($poin->student_id);
            $this->cekAmbang($siswa, $poin->date->toDateString());

            return $poin;
        }));
    }

    // =================================================================
    // Poin otomatis dari absensi
    // =================================================================

    /**
     * Samakan poin otomatis dengan absensi pada rentang tanggal. Aman dijalankan berulang (scheduler).
     *
     * @return array{dibuat: int, dipulihkan: int, dibatalkan: int}
     */
    public function sinkron(int $companyId, string $dari, string $sampai): array
    {
        return SchoolContext::run($companyId, function () use ($dari, $sampai) {
            $hasil = ['dibuat' => 0, 'dipulihkan' => 0, 'dibatalkan' => 0];
            $jenis = ViolationType::where('is_active', true)->whereNotNull('auto_source')->get()->keyBy('auto_source');
            $tipeHarian = (new StudentAttendance())->getMorphClass();
            $tipePelajaran = (new LessonAttendance())->getMorphClass();
            $tersentuh = [];

            // 1. Daftar poin otomatis yang SEHARUSNYA ada: [kunci => [siswa, jenis, tanggal, tipe, id]]
            $seharusnya = [];
            if ($jenis->hasAny(['terlambat', 'alpa'])) {
                StudentAttendance::whereBetween('date', [$dari, $sampai])->whereIn('status', ['terlambat', 'alpa'])
                    ->get(['id', 'student_id', 'school_unit_id', 'date', 'status'])
                    ->each(function ($a) use (&$seharusnya, $jenis, $tipeHarian) {
                        $j = $jenis->get($a->status);
                        if ($j && $j->berlakuUntukUnit($a->school_unit_id) && $j->berlakuPadaTanggal(Carbon::parse($a->date)->toDateString())) {
                            $seharusnya[$tipeHarian . '|' . $a->id . '|' . $j->id] = [(int) $a->student_id, $j, Carbon::parse($a->date)->toDateString(), $tipeHarian, (int) $a->id];
                        }
                    });
            }
            if ($j = $jenis->get('alpa_pelajaran')) {
                DB::table('school_lesson_attendances as la')
                    ->join('school_lesson_sessions as ls', 'ls.id', '=', 'la.lesson_session_id')
                    ->join('students as s', 's.id', '=', 'la.student_id')
                    ->join('student_attendances as sa', function ($w) {
                        $w->on('sa.student_id', '=', 'la.student_id')->on('sa.date', '=', 'ls.date');
                    })
                    ->where('la.company_id', SchoolContext::id())
                    ->where('la.status', 'alpa')
                    ->where('ls.status', '!=', 'kosong')
                    ->whereIn('sa.status', ['hadir', 'terlambat'])
                    ->whereBetween('ls.date', [$dari, $sampai])
                    ->get(['la.id', 'la.student_id', 's.school_unit_id', 'ls.date'])
                    ->each(function ($a) use (&$seharusnya, $j, $tipePelajaran) {
                        if ($j->berlakuUntukUnit($a->school_unit_id) && $j->berlakuPadaTanggal(Carbon::parse($a->date)->toDateString())) {
                            $seharusnya[$tipePelajaran . '|' . $a->id . '|' . $j->id] = [(int) $a->student_id, $j, Carbon::parse($a->date)->toDateString(), $tipePelajaran, (int) $a->id];
                        }
                    });
            }

            DB::transaction(function () use ($dari, $sampai, &$seharusnya, &$hasil, &$tersentuh) {
                // 2. Poin otomatis yang SUDAH ada di rentang ini
                $ada = StudentPoint::where('source', 'otomatis')->whereBetween('date', [$dari, $sampai])->lockForUpdate()->get()
                    ->keyBy(fn ($p) => $p->source_type . '|' . $p->source_id . '|' . $p->violation_type_id);

                foreach ($ada as $kunci => $p) {
                    $perlu = isset($seharusnya[$kunci]);
                    if (!$perlu && $p->voided_at === null) {
                        $p->forceFill(['voided_at' => now(), 'voided_by' => null, 'void_reason' => 'otomatis: status absensi berubah'])->save();
                        $hasil['dibatalkan']++;
                        $tersentuh[$p->student_id] = $p->date->toDateString();
                    } elseif ($perlu && $p->voided_at !== null && str_starts_with((string) $p->void_reason, 'otomatis:')) {
                        $p->forceFill(['voided_at' => null, 'voided_by' => null, 'void_reason' => null])->save();
                        $hasil['dipulihkan']++;
                        $tersentuh[$p->student_id] = $p->date->toDateString();
                    }
                }

                // 3. Yang belum ada dibuat (bisa juga sudah ada di luar rentang tanggal: dilewati lewat kunci unik)
                $siswa = Student::withTrashed()->whereIn('id', array_unique(array_map(fn ($s) => $s[0], $seharusnya)))->get()->keyBy('id');
                foreach ($seharusnya as $kunci => [$idSiswa, $j, $tgl, $tipe, $idSumber]) {
                    if ($ada->has($kunci) || !($s = $siswa->get($idSiswa)) || $s->trashed()) {
                        continue;
                    }
                    if (StudentPoint::where('source_type', $tipe)->where('source_id', $idSumber)->where('violation_type_id', $j->id)->exists()) {
                        continue;
                    }
                    $this->buatPoin($s, $j, $tgl, 'otomatis', $tipe, $idSumber, null, null);
                    $hasil['dibuat']++;
                    $tersentuh[$idSiswa] = $tgl;
                }
            });

            foreach ($tersentuh as $idSiswa => $tgl) {
                if ($s = Student::withTrashed()->find($idSiswa)) {
                    $this->cekAmbang($s, $tgl);
                }
            }

            return $hasil;
        });
    }

    // =================================================================
    // Total, ambang, rekap
    // =================================================================

    /** @return array{periode: string, kunci: ?string, pelanggaran: int, prestasi: int, total: int} */
    public function total(Student $siswa, string $tanggal): array
    {
        [$label, $kunci, $kolom, $id] = $this->periode($siswa, $tanggal);
        if ($kunci === null) {
            return ['periode' => $label, 'kunci' => null, 'pelanggaran' => 0, 'prestasi' => 0, 'total' => 0];
        }
        $baris = StudentPoint::forSchool((int) $siswa->company_id)->berlaku()->where('student_id', $siswa->id)->where($kolom, $id)
            ->selectRaw("SUM(CASE WHEN category = 'pelanggaran' THEN points ELSE 0 END) as langgar, SUM(CASE WHEN category = 'prestasi' THEN points ELSE 0 END) as prestasi")
            ->first();
        $langgar = (int) ($baris->langgar ?? 0);
        $prestasi = (int) ($baris->prestasi ?? 0);

        return ['periode' => $label, 'kunci' => $kunci, 'pelanggaran' => $langgar, 'prestasi' => $prestasi, 'total' => $langgar - $prestasi];
    }

    /**
     * Catat ambang yang baru tercapai; hapus catatan ambang yang BELUM ditangani bila total turun lagi di bawahnya.
     *
     * @return Collection<int, PointThresholdHit> ambang yang baru tercapai
     */
    public function cekAmbang(Student $siswa, string $tanggal): Collection
    {
        return SchoolContext::run((int) $siswa->company_id, function () use ($siswa, $tanggal) {
            $t = $this->total($siswa, $tanggal);
            if ($t['kunci'] === null) {
                return collect();
            }
            $ambang = PointThreshold::orderBy('points')->get();
            $sudah = PointThresholdHit::where('student_id', $siswa->id)->where('period_key', $t['kunci'])->get()->keyBy('threshold_id');
            $baru = collect();
            foreach ($ambang as $a) {
                $hit = $sudah->get($a->id);
                if ($t['total'] >= $a->points && !$hit) {
                    $h = new PointThresholdHit();
                    $h->forceFill([
                        'company_id'    => $siswa->company_id,
                        'student_id'    => $siswa->id,
                        'threshold_id'  => $a->id,
                        'period_key'    => $t['kunci'],
                        'total_points'  => $t['total'],
                        'reached_at'    => now(),
                        'notify_status' => $a->notify_guardian ? 'menunggu' : 'lewati',
                    ])->save();
                    $baru->push($h);
                } elseif ($t['total'] < $a->points && $hit && $hit->handled_at === null) {
                    $hit->delete();
                }
            }

            return $baru;
        });
    }

    public function tandaiDitangani(PointThresholdHit $hit, User $oleh, string $catatan): PointThresholdHit
    {
        $this->periksaPencatat($oleh, (int) $hit->company_id);
        $catatan = trim($catatan);
        if ($catatan === '') {
            throw new InvalidArgumentException('Catatan tindak lanjut wajib diisi.');
        }
        if ($hit->handled_at !== null) {
            throw new DomainException('Ambang ini sudah ditangani.');
        }
        $hit->forceFill(['handled_at' => now(), 'handled_by' => $oleh->id, 'handled_notes' => mb_substr($catatan, 0, 2000)])->save();

        return $hit;
    }

    /** Rekap poin siswa di satu kelas (periode dihitung dari $tanggal). @return array<int, array<string, mixed>> */
    public function rekapKelas(SchoolClass $kelas, string $tanggal): array
    {
        return SchoolContext::run((int) $kelas->company_id, function () use ($kelas, $tanggal) {
            $ambang = PointThreshold::orderBy('points')->get();

            return Student::where('current_class_id', $kelas->id)->where('status', 'aktif')->orderBy('name')->get()
                ->map(function (Student $s) use ($tanggal, $ambang) {
                    $t = $this->total($s, $tanggal);
                    $capai = $ambang->filter(fn ($a) => $t['total'] >= $a->points)->last();

                    return [
                        'nis'         => $s->nis,
                        'nama'        => $s->name,
                        'pelanggaran' => $t['pelanggaran'],
                        'prestasi'    => $t['prestasi'],
                        'total'       => $t['total'],
                        'ambang'      => $capai?->name ?? '-',
                        'periode'     => $t['periode'],
                        '_student_id' => (int) $s->id,
                    ];
                })->sortByDesc('total')->values()->all();
        });
    }

    /** Riwayat poin satu siswa pada periode tanggal itu (termasuk yang dibatalkan). @return array<int, array<string, mixed>> */
    public function riwayat(Student $siswa, string $tanggal): array
    {
        [, $kunci, $kolom, $id] = $this->periode($siswa, $tanggal);
        if ($kunci === null) {
            return [];
        }

        return StudentPoint::forSchool((int) $siswa->company_id)->with(['type:id,name', 'recorder:id,name'])
            ->where('student_id', $siswa->id)->where($kolom, $id)->orderBy('date')->orderBy('id')->get()
            ->map(fn (StudentPoint $p) => [
                'tanggal'  => $p->date->toDateString(),
                'jenis'    => $p->type?->name,
                'kategori' => $p->category,
                'poin'     => $p->nilai,
                'sumber'   => $p->source,
                'oleh'     => $p->recorder?->name ?? 'sistem',
                'catatan'  => (string) $p->notes,
                'batal'    => $p->voided_at ? 'BATAL: ' . $p->void_reason : '',
            ])->all();
    }

    /** Daftar ambang yang tercapai (bawaan: hanya yang belum ditangani). @return array<int, array<string, mixed>> */
    public function daftarAmbang(int $companyId, bool $semua = false): array
    {
        return PointThresholdHit::forSchool($companyId)->with(['student:id,nis,name,current_class_id', 'student.currentClass:id,name', 'threshold:id,name,points,action', 'handler:id,name'])
            ->when(!$semua, fn ($q) => $q->whereNull('handled_at'))
            ->orderByDesc('reached_at')->get()
            ->map(fn (PointThresholdHit $h) => [
                'tercapai'   => $h->reached_at->toDateTimeString(),
                'nis'        => $h->student?->nis,
                'nama'       => $h->student?->name,
                'kelas'      => $h->student?->currentClass?->name,
                'ambang'     => $h->threshold?->name,
                'poin'       => $h->total_points,
                'tindakan'   => (string) $h->threshold?->action,
                'ditangani'  => $h->handled_at ? $h->handled_at->toDateString() . ' (' . $h->handler?->name . ')' : 'belum',
                '_hit_id'    => (int) $h->id,
            ])->all();
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /**
     * Periode poin untuk siswa pada tanggal: [label, kunci, kolom, id].
     *
     * @return array{0: string, 1: ?string, 2: string, 3: ?int}
     */
    public function periode(Student $siswa, string $tanggal): array
    {
        $cid = (int) $siswa->company_id;
        $jenis = SchoolUnit::withoutGlobalScope('school')->whereKey($siswa->school_unit_id)->value('point_period') ?: 'tahun';
        if ($jenis === 'semester') {
            $sem = Semester::forSchool($cid)->whereDate('start_date', '<=', $tanggal)->whereDate('end_date', '>=', $tanggal)->orderByDesc('id')->first();

            return $sem ? ["semester {$sem->name}", "semester:{$sem->id}", 'semester_id', (int) $sem->id] : ['semester (tidak ditemukan)', null, 'semester_id', null];
        }
        $ta = AcademicYear::forSchool($cid)->whereDate('start_date', '<=', $tanggal)->whereDate('end_date', '>=', $tanggal)->orderByDesc('id')->first();

        return $ta ? ["tahun ajaran {$ta->name}", "tahun:{$ta->id}", 'academic_year_id', (int) $ta->id] : ['tahun ajaran (tidak ditemukan)', null, 'academic_year_id', null];
    }

    private function buatPoin(Student $siswa, ViolationType $jenis, string $tanggal, string $sumber, ?string $tipe, ?int $idSumber, ?int $oleh, ?string $catatan): StudentPoint
    {
        $cid = (int) $siswa->company_id;
        $ta = AcademicYear::forSchool($cid)->whereDate('start_date', '<=', $tanggal)->whereDate('end_date', '>=', $tanggal)->orderByDesc('id')->value('id');
        $sem = Semester::forSchool($cid)->whereDate('start_date', '<=', $tanggal)->whereDate('end_date', '>=', $tanggal)->orderByDesc('id')->value('id');
        $catatan = $catatan === null ? null : trim($catatan);

        $p = new StudentPoint();
        $p->forceFill([
            'company_id'        => $cid,
            'student_id'        => $siswa->id,
            'violation_type_id' => $jenis->id,
            'category'          => $jenis->category,
            'points'            => $jenis->points,
            'date'              => $tanggal,
            'academic_year_id'  => $ta,
            'semester_id'       => $sem,
            'source'            => $sumber,
            'source_type'       => $tipe,
            'source_id'         => $idSumber,
            'notes'             => $catatan === '' ? null : ($catatan === null ? null : mb_substr($catatan, 0, 255)),
            'recorded_by'       => $oleh,
        ])->save();

        return $p;
    }

    private function periksaPencatat(User $oleh, int $companyId): void
    {
        if ((int) $oleh->company_id !== $companyId || !in_array($oleh->role, SchoolStaff::ROLES, true)) {
            throw new DomainException('Hanya pegawai sekolah ini yang boleh mencatat / menindaklanjuti poin.');
        }
    }

    private function hariIni(Student $siswa): string
    {
        $tz = SchoolUnit::withoutGlobalScope('school')->whereKey($siswa->school_unit_id)->value('timezone') ?: config('app.timezone');

        return Carbon::now($tz)->toDateString();
    }
}
