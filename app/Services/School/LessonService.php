<?php

namespace App\Services\School;

use App\Models\School\ClassSchedule;
use App\Models\School\LessonAttendance;
use App\Models\School\LessonSession;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Absensi per jam pelajaran & jurnal mengajar (tahap S7c).
 *
 * Alur guru:
 *   1. bukaSesi(jadwal, tanggal, guru)          -> sesi dibuat, daftar siswa kelas terisi otomatis:
 *        izin/sakit/alpa harian ikut terbawa; siswa yang belum tap gerbang diberi tanda no_gate_tap.
 *   2. aturKehadiran / aturBanyak               -> guru mengoreksi status per siswa.
 *   3. isiJurnal(sesi, materi, catatan)         -> jurnal mengajar.
 *   Guru berhalangan: guru lain membuka sesi dengan $pengganti = true (status "diganti"),
 *   atau admin/guru menandai tanggal itu "kosong" lewat tandaiKosong().
 *
 * Hak: admin & kepsek boleh semua tanggal; guru jadwal / guru pengganti hanya sampai BATAS_UBAH_HARI hari ke belakang;
 * tanggal yang belum tiba tidak bisa diisi.
 */
class LessonService
{
    public const BATAS_UBAH_HARI = 7;

    private const PENGELOLA = ['admin', 'kepsek'];

    public function __construct(private SchoolHoursService $jamSekolah)
    {
    }

    // =================================================================
    // Jadwal harian
    // =================================================================

    /** Semester yang tanggalnya mencakup $tanggal. */
    public function semesterPada(int $companyId, string $tanggal): ?Semester
    {
        return Semester::forSchool($companyId)->whereDate('start_date', '<=', $tanggal)->whereDate('end_date', '>=', $tanggal)->orderByDesc('id')->first();
    }

    /** Jadwal satu kelas pada satu tanggal (kosong bila bukan hari sekolah / libur). @return Collection<int, ClassSchedule> */
    public function jadwalKelas(SchoolClass $kelas, string $tanggal): Collection
    {
        $semester = $this->semesterPada((int) $kelas->company_id, $tanggal);
        if (!$semester || !$this->hariSekolah($kelas, $tanggal)) {
            return collect();
        }

        return ClassSchedule::forSchool((int) $kelas->company_id)
            ->with(['subject', 'teacher:id,name'])
            ->where('semester_id', $semester->id)
            ->where('school_class_id', $kelas->id)
            ->where('day_of_week', Carbon::parse($tanggal)->dayOfWeekIso)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();
    }

    /** Jadwal mengajar satu guru pada satu tanggal (kelas yang libur dilewati). @return Collection<int, ClassSchedule> */
    public function jadwalGuru(User $guru, string $tanggal): Collection
    {
        $semester = $this->semesterPada((int) $guru->company_id, $tanggal);
        if (!$semester) {
            return collect();
        }

        return ClassSchedule::forSchool((int) $guru->company_id)
            ->with(['subject', 'schoolClass'])
            ->where('semester_id', $semester->id)
            ->where('teacher_user_id', $guru->id)
            ->where('day_of_week', Carbon::parse($tanggal)->dayOfWeekIso)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get()
            ->filter(fn (ClassSchedule $j) => $this->hariSekolah($j->schoolClass, $tanggal))
            ->values();
    }

    // =================================================================
    // Sesi (pertemuan)
    // =================================================================

    /**
     * Buka (atau buka ulang) pertemuan untuk jadwal & tanggal. Aman dipanggil berkali-kali:
     * isian yang sudah dikonfirmasi guru tidak ditimpa, isian bawaan disegarkan dari absensi harian terbaru.
     */
    public function bukaSesi(ClassSchedule $j, string $tanggal, User $oleh, bool $pengganti = false): LessonSession
    {
        return SchoolContext::run((int) $j->company_id, function () use ($j, $tanggal, $oleh, $pengganti) {
            $tanggal = Carbon::parse($tanggal)->toDateString();
            $this->periksaTanggal($j, $tanggal);
            $this->periksaHak($oleh, $j, $tanggal, $pengganti);

            return DB::transaction(function () use ($j, $tanggal, $oleh, $pengganti) {
                $sesi = LessonSession::where('class_schedule_id', $j->id)->whereDate('date', $tanggal)->lockForUpdate()->first();
                $diganti = $pengganti && (int) $oleh->id !== (int) $j->teacher_user_id;

                if (!$sesi) {
                    $sesi = new LessonSession();
                    $sesi->forceFill([
                        'company_id'        => $j->company_id,
                        'class_schedule_id' => $j->id,
                        'semester_id'       => $j->semester_id,
                        'school_class_id'   => $j->school_class_id,
                        'subject_id'        => $j->subject_id,
                        'teacher_user_id'   => $j->teacher_user_id,
                        'date'              => $tanggal,
                        'start_time'        => $j->start_time,
                        'end_time'          => $j->end_time,
                    ]);
                }
                if (!$sesi->exists || $sesi->status === 'kosong' || $diganti) {
                    $sesi->forceFill([
                        'status'            => $diganti ? 'diganti' : 'terlaksana',
                        'taught_by_user_id' => $diganti ? $oleh->id : $j->teacher_user_id,
                        'recorded_by'       => $oleh->id,
                    ]);
                    if ($sesi->isDirty('status') && $sesi->getOriginal('status') === 'kosong') {
                        $sesi->notes = null;
                    }
                    $sesi->save();
                }

                $this->isiDaftarSiswa($sesi);

                return $sesi->fresh();
            });
        });
    }

    /** Pelajaran tidak berlangsung (guru berhalangan tanpa pengganti, kegiatan sekolah, dll). Daftar hadir sesi dihapus. */
    public function tandaiKosong(ClassSchedule $j, string $tanggal, string $alasan, User $oleh): LessonSession
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pelajaran kosong wajib diisi.');
        }

        return SchoolContext::run((int) $j->company_id, function () use ($j, $tanggal, $alasan, $oleh) {
            $tanggal = Carbon::parse($tanggal)->toDateString();
            $this->periksaTanggal($j, $tanggal);
            $this->periksaHak($oleh, $j, $tanggal, false);

            return DB::transaction(function () use ($j, $tanggal, $alasan, $oleh) {
                $sesi = LessonSession::where('class_schedule_id', $j->id)->whereDate('date', $tanggal)->lockForUpdate()->first() ?? new LessonSession();
                $sesi->forceFill([
                    'company_id'        => $j->company_id,
                    'class_schedule_id' => $j->id,
                    'semester_id'       => $j->semester_id,
                    'school_class_id'   => $j->school_class_id,
                    'subject_id'        => $j->subject_id,
                    'teacher_user_id'   => $j->teacher_user_id,
                    'taught_by_user_id' => null,
                    'date'              => $tanggal,
                    'start_time'        => $j->start_time,
                    'end_time'          => $j->end_time,
                    'status'            => 'kosong',
                    'topic'             => null,
                    'notes'             => mb_substr($alasan, 0, 2000),
                    'recorded_by'       => $oleh->id,
                ])->save();
                $sesi->attendances()->get()->each->delete();

                return $sesi->fresh();
            });
        });
    }

    /** Isi jurnal mengajar: materi wajib, catatan opsional. */
    public function isiJurnal(LessonSession $sesi, string $materi, ?string $catatan, User $oleh): LessonSession
    {
        $this->periksaHakSesi($oleh, $sesi);
        if ($sesi->status === 'kosong') {
            throw new DomainException('Pertemuan ini ditandai kosong; buka sesi dulu sebelum mengisi jurnal.');
        }
        $materi = trim(preg_replace('/\s+/', ' ', $materi));
        if ($materi === '') {
            throw new InvalidArgumentException('Materi yang diajarkan wajib diisi.');
        }
        $catatan = $catatan === null ? null : trim($catatan);

        $sesi->forceFill([
            'topic'       => mb_substr($materi, 0, 255),
            'notes'       => $catatan === '' ? null : mb_substr((string) $catatan, 0, 2000),
            'recorded_by' => $oleh->id,
        ])->save();

        return $sesi;
    }

    /** Ubah kehadiran satu siswa di satu pertemuan. */
    public function aturKehadiran(LessonSession $sesi, Student $siswa, string $status, User $oleh, ?string $catatan = null): LessonAttendance
    {
        return $this->aturBanyak($sesi, [$siswa->id => $status], $oleh, $catatan === null ? [] : [$siswa->id => $catatan])[$siswa->id];
    }

    /**
     * Ubah kehadiran banyak siswa sekaligus (satu transaksi; satu saja salah = tidak ada yang disimpan).
     *
     * @param array<int, string> $status  [student_id => status]
     * @param array<int, string> $catatan [student_id => catatan]
     * @return array<int, LessonAttendance>
     */
    public function aturBanyak(LessonSession $sesi, array $status, User $oleh, array $catatan = []): array
    {
        $this->periksaHakSesi($oleh, $sesi);
        if ($sesi->status === 'kosong') {
            throw new DomainException('Pertemuan ini ditandai kosong; tidak ada daftar hadir.');
        }

        return SchoolContext::run((int) $sesi->company_id, fn () => DB::transaction(function () use ($sesi, $status, $oleh, $catatan) {
            $baris = LessonAttendance::where('lesson_session_id', $sesi->id)->whereIn('student_id', array_keys($status))->lockForUpdate()->get()->keyBy('student_id');
            $hasil = [];
            foreach ($status as $id => $st) {
                if (!in_array($st, LessonAttendance::STATUS, true)) {
                    throw new InvalidArgumentException("Status '{$st}' tidak dikenal (" . implode('/', LessonAttendance::STATUS) . ').');
                }
                $b = $baris->get($id);
                if (!$b) {
                    throw new InvalidArgumentException("Siswa #{$id} bukan peserta pertemuan ini.");
                }
                $isi = ['status' => $st, 'source' => 'guru', 'recorded_by' => $oleh->id];
                if (array_key_exists($id, $catatan)) {
                    $c = trim((string) $catatan[$id]);
                    $isi['notes'] = $c === '' ? null : mb_substr($c, 0, 255);
                }
                $b->forceFill($isi)->save();
                $hasil[$id] = $b;
            }

            return $hasil;
        }));
    }

    // =================================================================
    // Rekap
    // =================================================================

    /**
     * Kehadiran per siswa per mapel di satu kelas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rekapMapel(SchoolClass $kelas, string $dari, string $sampai, ?int $subjectId = null): array
    {
        $baris = DB::table('school_lesson_attendances as a')
            ->join('school_lesson_sessions as s', 's.id', '=', 'a.lesson_session_id')
            ->join('students as st', 'st.id', '=', 'a.student_id')
            ->join('school_subjects as m', 'm.id', '=', 's.subject_id')
            ->where('s.company_id', $kelas->company_id)
            ->where('s.school_class_id', $kelas->id)
            ->where('s.status', '!=', 'kosong')
            ->whereBetween('s.date', [$dari, $sampai])
            ->when($subjectId, fn ($q) => $q->where('s.subject_id', $subjectId))
            ->groupBy('a.student_id', 'st.nis', 'st.name', 's.subject_id', 'm.name')
            ->orderBy('st.name')->orderBy('m.name')
            ->selectRaw("a.student_id, st.nis, st.name, m.name as mapel, COUNT(*) as pertemuan,
                SUM(a.status = 'hadir') as hadir, SUM(a.status = 'terlambat') as terlambat, SUM(a.status = 'izin') as izin,
                SUM(a.status = 'sakit') as sakit, SUM(a.status = 'alpa') as alpa")
            ->get();

        return $baris->map(fn ($b) => [
            'nis'          => $b->nis,
            'nama'         => $b->name,
            'mapel'        => $b->mapel,
            'pertemuan'    => (int) $b->pertemuan,
            'hadir'        => (int) $b->hadir,
            'terlambat'    => (int) $b->terlambat,
            'izin'         => (int) $b->izin,
            'sakit'        => (int) $b->sakit,
            'alpa'         => (int) $b->alpa,
            'persen_hadir' => $b->pertemuan ? round(((int) $b->hadir + (int) $b->terlambat) * 100 / (int) $b->pertemuan, 1) : null,
            '_student_id'  => (int) $b->student_id,
        ])->all();
    }

    /**
     * Rekap jurnal per guru: berapa jadwal yang seharusnya, terlaksana, digantikan, kosong, belum diisi,
     * dan berapa kali ia menggantikan guru lain.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rekapGuru(int $companyId, string $dari, string $sampai, ?int $guruId = null): array
    {
        return SchoolContext::run($companyId, function () use ($companyId, $dari, $sampai, $guruId) {
            $jadwal = ClassSchedule::with(['schoolClass', 'semester', 'teacher:id,name'])
                ->where('is_active', true)
                ->when($guruId, fn ($q) => $q->where('teacher_user_id', $guruId))
                ->get();
            $sesi = LessonSession::whereBetween('date', [$dari, $sampai])->get(['id', 'class_schedule_id', 'teacher_user_id', 'taught_by_user_id', 'date', 'status', 'topic']);
            $sesiPerKunci = $sesi->filter(fn ($s) => $s->class_schedule_id)->keyBy(fn ($s) => $s->class_schedule_id . '|' . $s->date->toDateString());

            $hariSekolah = [];
            $rekap = [];
            foreach ($jadwal as $j) {
                $kelas = $j->schoolClass;
                if (!isset($hariSekolah[$kelas->id])) {
                    $unit = SchoolUnit::find($kelas->school_unit_id);
                    $hariSekolah[$kelas->id] = array_flip($this->jamSekolah->schoolDays($unit, $kelas, $dari, $sampai));
                }
                $r = &$rekap[$j->teacher_user_id];
                $r ??= ['guru' => $j->teacher?->name, 'jadwal' => 0, 'terlaksana' => 0, 'digantikan' => 0, 'kosong' => 0, 'belum_diisi' => 0, 'tanpa_materi' => 0, 'menggantikan' => 0, '_user_id' => (int) $j->teacher_user_id];
                $awal = max($dari, $j->semester->start_date->toDateString());
                $akhir = min($sampai, $j->semester->end_date->toDateString());
                if ($awal > $akhir) {
                    unset($r);
                    continue;
                }
                foreach (CarbonPeriod::create($awal, $akhir) as $d) {
                    $tgl = $d->toDateString();
                    if ($d->dayOfWeekIso !== (int) $j->day_of_week || !isset($hariSekolah[$kelas->id][$tgl])) {
                        continue;
                    }
                    $r['jadwal']++;
                    $s = $sesiPerKunci->get($j->id . '|' . $tgl);
                    match ($s?->status) {
                        'terlaksana' => $r['terlaksana']++,
                        'diganti'    => $r['digantikan']++,
                        'kosong'     => $r['kosong']++,
                        default      => $r['belum_diisi']++,
                    };
                    if ($s && $s->status !== 'kosong' && ($s->topic === null || $s->topic === '')) {
                        $r['tanpa_materi']++;
                    }
                }
                unset($r);
            }

            foreach ($sesi->where('status', 'diganti') as $s) {
                $id = (int) $s->taught_by_user_id;
                if (!$id || ($guruId && $id !== $guruId)) {
                    continue;
                }
                if (!isset($rekap[$id])) {
                    $rekap[$id] = ['guru' => User::query()->whereKey($id)->value('name'), 'jadwal' => 0, 'terlaksana' => 0, 'digantikan' => 0, 'kosong' => 0, 'belum_diisi' => 0, 'tanpa_materi' => 0, 'menggantikan' => 0, '_user_id' => $id];
                }
                $rekap[$id]['menggantikan']++;
            }

            $hasil = array_map(function ($r) {
                $r['persen_terisi'] = $r['jadwal'] ? round(($r['jadwal'] - $r['belum_diisi']) * 100 / $r['jadwal'], 1) : null;

                return $r;
            }, array_values($rekap));
            usort($hasil, fn ($a, $b) => strcmp((string) $a['guru'], (string) $b['guru']));

            return $hasil;
        });
    }

    /** Daftar jurnal (pertemuan) untuk kelas dan/atau guru. @return array<int, array<string, mixed>> */
    public function daftarJurnal(int $companyId, string $dari, string $sampai, ?int $kelasId = null, ?int $guruId = null): array
    {
        return LessonSession::forSchool($companyId)
            ->with(['schoolClass:id,name', 'subject:id,name', 'teacher:id,name', 'taughtBy:id,name'])
            ->withCount([
                'attendances as hadir' => fn ($q) => $q->whereIn('status', ['hadir', 'terlambat']),
                'attendances as tidak_hadir' => fn ($q) => $q->whereIn('status', ['izin', 'sakit', 'alpa']),
            ])
            ->whereBetween('date', [$dari, $sampai])
            ->when($kelasId, fn ($q) => $q->where('school_class_id', $kelasId))
            ->when($guruId, fn ($q) => $q->where(fn ($w) => $w->where('teacher_user_id', $guruId)->orWhere('taught_by_user_id', $guruId)))
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->map(fn (LessonSession $s) => [
                'tanggal'     => $s->date->toDateString(),
                'jam'         => substr($s->start_time, 0, 5) . '-' . substr($s->end_time, 0, 5),
                'kelas'       => $s->schoolClass?->name,
                'mapel'       => $s->subject?->name,
                'guru'        => $s->teacher?->name,
                'diajar_oleh' => $s->taughtBy?->name ?? '-',
                'status'      => $s->status,
                'materi'      => $s->topic ?? '',
                'catatan'     => (string) $s->notes,
                'hadir'       => (int) $s->hadir,
                'tidak_hadir' => (int) $s->tidak_hadir,
            ])->all();
    }

    // =================================================================
    // Pembantu
    // =================================================================

    public function hariSekolah(SchoolClass $kelas, string $tanggal): bool
    {
        $unit = SchoolUnit::withoutGlobalScope('school')->find($kelas->school_unit_id);

        return $unit && $this->jamSekolah->siswa($unit, $kelas, $tanggal)->hariSekolah;
    }

    /** Hari ini menurut zona waktu unit kelas. */
    private function hariIni(ClassSchedule $j): string
    {
        $tz = SchoolUnit::withoutGlobalScope('school')->whereKey($j->school_unit_id)->value('timezone') ?: config('app.timezone');

        return Carbon::now($tz)->toDateString();
    }

    private function periksaTanggal(ClassSchedule $j, string $tanggal): void
    {
        if (!$j->is_active) {
            throw new DomainException('Jadwal ini sudah tidak aktif.');
        }
        if (Carbon::parse($tanggal)->dayOfWeekIso !== (int) $j->day_of_week) {
            throw new DomainException("Tanggal {$tanggal} bukan hari " . ClassSchedule::HARI[$j->day_of_week] . '.');
        }
        $semester = $j->semester ?? Semester::withoutGlobalScope('school')->find($j->semester_id);
        if ($tanggal < $semester->start_date->toDateString() || $tanggal > $semester->end_date->toDateString()) {
            throw new DomainException("Tanggal {$tanggal} di luar semester {$semester->name}.");
        }
        if ($tanggal > $this->hariIni($j)) {
            throw new DomainException('Pertemuan yang belum tiba tidak bisa diisi.');
        }
        $kelas = $j->schoolClass ?? SchoolClass::withoutGlobalScope('school')->find($j->school_class_id);
        if (!$this->hariSekolah($kelas, $tanggal)) {
            throw new DomainException("Tanggal {$tanggal} bukan hari sekolah kelas {$kelas->name} (libur).");
        }
    }

    private function periksaHak(User $oleh, ClassSchedule $j, string $tanggal, bool $pengganti): void
    {
        if ((int) $oleh->company_id !== (int) $j->company_id) {
            throw new DomainException('Akun ini bukan milik sekolah tersebut.');
        }
        if (in_array($oleh->role, self::PENGELOLA, true)) {
            return;
        }
        $guruJadwal = (int) $oleh->id === (int) $j->teacher_user_id;
        if (!$guruJadwal && !($pengganti && in_array($oleh->role, SchoolStaff::ROLES, true))) {
            throw new DomainException('Hanya guru pengampu, guru pengganti, admin, atau kepala sekolah yang boleh mengisi pertemuan ini.');
        }
        if ($tanggal < Carbon::parse($this->hariIni($j))->subDays(self::BATAS_UBAH_HARI)->toDateString()) {
            throw new DomainException('Pertemuan lebih dari ' . self::BATAS_UBAH_HARI . ' hari yang lalu hanya bisa diubah admin / kepala sekolah.');
        }
    }

    private function periksaHakSesi(User $oleh, LessonSession $sesi): void
    {
        if ((int) $oleh->company_id !== (int) $sesi->company_id) {
            throw new DomainException('Akun ini bukan milik sekolah tersebut.');
        }
        if (in_array($oleh->role, self::PENGELOLA, true)) {
            return;
        }
        if (!in_array((int) $oleh->id, [(int) $sesi->teacher_user_id, (int) $sesi->taught_by_user_id], true)) {
            throw new DomainException('Hanya guru pengampu / pengganti pertemuan ini, admin, atau kepala sekolah yang boleh mengubahnya.');
        }
        $tz = SchoolUnit::withoutGlobalScope('school')->whereKey(SchoolClass::withoutGlobalScope('school')->whereKey($sesi->school_class_id)->value('school_unit_id'))->value('timezone') ?: config('app.timezone');
        if ($sesi->date->toDateString() < Carbon::now($tz)->subDays(self::BATAS_UBAH_HARI)->toDateString()) {
            throw new DomainException('Pertemuan lebih dari ' . self::BATAS_UBAH_HARI . ' hari yang lalu hanya bisa diubah admin / kepala sekolah.');
        }
    }

    /** Siswa yang tercatat di kelas pada tanggal itu (berdasarkan riwayat kelas). @return Collection<int, int> */
    private function pesertaKelas(LessonSession $sesi): Collection
    {
        $tgl = $sesi->date->toDateString();

        return DB::table('student_class_histories as h')
            ->join('students as s', 's.id', '=', 'h.student_id')
            ->where('h.company_id', $sesi->company_id)
            ->where('h.school_class_id', $sesi->school_class_id)
            ->where('h.started_at', '<=', $tgl)
            ->where(fn ($q) => $q->whereNull('h.ended_at')->orWhere('h.ended_at', '>', $tgl))
            ->whereNull('s.deleted_at')
            ->pluck('h.student_id')
            // cadangan: siswa aktif yang tercatat di kelas ini tetapi riwayat kelasnya belum ada (data lama)
            ->merge(DB::table('students')->where('company_id', $sesi->company_id)->where('current_class_id', $sesi->school_class_id)
                ->where('status', 'aktif')->whereNull('deleted_at')
                ->whereNotExists(fn ($q) => $q->from('student_class_histories as h2')->whereColumn('h2.student_id', 'students.id'))
                ->pluck('id'))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values();
    }

    /** Isi / segarkan daftar hadir sesi dari absensi harian. Isian guru tidak pernah ditimpa. */
    private function isiDaftarSiswa(LessonSession $sesi): void
    {
        if ($sesi->status === 'kosong') {
            return;
        }
        $peserta = $this->pesertaKelas($sesi);
        if ($peserta->isEmpty()) {
            return;
        }
        $harian = StudentAttendance::whereIn('student_id', $peserta)->whereDate('date', $sesi->date->toDateString())->get(['student_id', 'status'])->keyBy('student_id');
        $ada = LessonAttendance::where('lesson_session_id', $sesi->id)->get()->keyBy('student_id');

        foreach ($peserta as $id) {
            $h = $harian->get($id)?->status;
            [$status, $sumber, $tanpaTap] = match (true) {
                in_array($h, ['izin', 'sakit', 'alpa'], true) => [$h, 'otomatis', false],
                in_array($h, ['hadir', 'terlambat'], true)    => ['hadir', 'awal', false],
                default                                        => ['hadir', 'awal', true],
            };
            $b = $ada->get($id);
            if ($b && $b->source === 'guru') {
                continue;
            }
            $b ??= new LessonAttendance(['lesson_session_id' => $sesi->id, 'student_id' => $id]);
            $b->forceFill([
                'company_id'        => $sesi->company_id,
                'lesson_session_id' => $sesi->id,
                'student_id'        => $id,
                'status'            => $status,
                'source'            => $sumber,
                'no_gate_tap'       => $tanpaTap,
            ]);
            if ($b->isDirty()) {
                $b->save();
            }
        }
    }
}
