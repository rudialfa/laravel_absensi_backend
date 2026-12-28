<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolLessonController as ApiPelajaran;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\ClassSchedule;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Subject;
use App\Models\User;
use App\Services\School\LessonService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * W7a: jadwal pelajaran di web admin sekolah - jadwal mingguan per kelas / per guru, tambah / ubah / hapus (bentrok kelas & guru ditolak),
 * impor Excel (uji coba / simpan, buat mapel, ganti jadwal lama), unduh jadwal, mata pelajaran, dan jurnal mengajar
 * (daftar jurnal, keterisian jurnal per guru, kehadiran per mapel + Excel).
 * Simpanan lewat API sekolah yang sama dengan aplikasi HP (SchoolLessonController / LessonService).
 */
class ScheduleController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const TAB_JURNAL = ['jurnal' => 'Daftar jurnal', 'guru' => 'Keterisian jurnal guru', 'mapel' => 'Kehadiran per mapel'];

    // ---------------------------------------------------------------- jadwal mingguan

    public function index(Request $request)
    {
        $semesters = $this->daftarSemester();
        $semester = $this->semesterDipilih($request, $semesters);
        $kelasList = $semester ? SchoolClass::where('academic_year_id', $semester->academic_year_id)->orderBy('grade_level')->orderBy('name')->get(['id', 'name', 'school_unit_id', 'grade_level'])
            : collect();
        $guruList = $this->daftarGuru();
        $guru = $request->filled('guru') ? $guruList->firstWhere('id', (int) $request->query('guru')) : null;
        if ($request->filled('guru') && ! $guru) {
            abort(404);
        }
        $kelas = null;
        if (! $guru) {
            $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : $kelasList->first();
        }
        $nonaktif = $request->boolean('nonaktif');

        $jadwal = collect();
        if ($semester && ($kelas || $guru)) {
            $jadwal = ClassSchedule::with(['subject:id,name,code', 'teacher:id,name', 'schoolClass:id,name'])
                ->where('semester_id', $semester->id)
                ->when($kelas, fn ($q) => $q->where('school_class_id', $kelas->id))
                ->when($guru, fn ($q) => $q->where('teacher_user_id', $guru->id))
                ->when(! $nonaktif, fn ($q) => $q->where('is_active', true))
                ->orderBy('day_of_week')->orderBy('start_time')->get();
        }
        $hari = [1, 2, 3, 4, 5, 6];
        if ($jadwal->contains(fn ($j) => $j->day_of_week === 7)) {
            $hari[] = 7;
        }

        return view('pages.school.schedules.index', [
            'semesters' => $semesters, 'semester' => $semester, 'kelasList' => $kelasList, 'kelas' => $kelas, 'guruList' => $guruList, 'guru' => $guru,
            'jadwal' => $jadwal->groupBy('day_of_week'), 'jumlah' => $jadwal->count(), 'hari' => $hari, 'nonaktif' => $nonaktif,
            'mapel' => $kelas ? Subject::where('school_unit_id', $kelas->school_unit_id)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : collect(),
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $this->buangKosong($request, ['period_start', 'period_end', 'room', 'semester_id']);
        $h = $this->api($request, ApiPelajaran::class, 'storeSchedule');

        return $this->selesai($h, route('school.web.schedules.index', array_filter([
            'semester' => $request->input('semester_id'), 'kelas' => $request->input('school_class_id'),
        ])));
    }

    public function edit(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $j = ClassSchedule::with(['schoolClass:id,name,school_unit_id', 'semester:id,name,number,academic_year_id', 'semester.academicYear:id,name'])->findOrFail($id);

        return view('pages.school.schedules.form', [
            'j' => $j,
            'mapel' => Subject::where('school_unit_id', $j->schoolClass->school_unit_id)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $j->subject_id))->orderBy('name')->get(['id', 'name', 'code']),
            'guruList' => $this->daftarGuru(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $j = ClassSchedule::findOrFail($id);
        $request->merge(['is_active' => $request->boolean('is_active')]);
        foreach (['period_start', 'period_end', 'room'] as $k) {
            if (! $request->filled($k)) {
                $request->merge([$k => null]);
            }
        }

        return $this->selesai($this->api($request, ApiPelajaran::class, 'updateSchedule', ['id' => $id]),
            route('school.web.schedules.index', ['semester' => $j->semester_id, 'kelas' => $j->school_class_id]));
    }

    public function destroy(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $j = ClassSchedule::findOrFail($id);

        return $this->selesai($this->api($request, ApiPelajaran::class, 'destroySchedule', ['id' => $id]),
            route('school.web.schedules.index', ['semester' => $j->semester_id, 'kelas' => $j->school_class_id]));
    }

    public function export(Request $request)
    {
        $semesters = $this->daftarSemester();
        $semester = $this->semesterDipilih($request, $semesters);
        abort_unless($semester, 404);
        $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : null;
        $rows = ClassSchedule::with(['subject:id,name,code', 'teacher:id,name,email', 'schoolClass:id,name'])
            ->where('semester_id', $semester->id)->where('is_active', true)
            ->when($kelas, fn ($q) => $q->where('school_class_id', $kelas->id))
            ->orderBy('school_class_id')->orderBy('day_of_week')->orderBy('start_time')->get();

        // kolom sama dengan template impor, jadi file ini bisa diubah lalu diimpor lagi
        return Spreadsheet::unduh('jadwal_' . preg_replace('/[^A-Za-z0-9]+/', '_', $semester->academicYear?->name . '_smt' . $semester->number . ($kelas ? '_' . $kelas->name : '')),
            'Jadwal', ['kelas', 'hari', 'jam_ke', 'mulai', 'selesai', 'mapel', 'kode_mapel', 'guru', 'ruang'],
            $rows->map(fn (ClassSchedule $j) => [
                $j->schoolClass?->name, ClassSchedule::HARI[$j->day_of_week] ?? $j->day_of_week,
                $j->period_start ? ($j->period_start . ($j->period_end && $j->period_end !== $j->period_start ? '-' . $j->period_end : '')) : '',
                substr((string) $j->start_time, 0, 5), substr((string) $j->end_time, 0, 5), $j->subject?->name, (string) $j->subject?->code,
                (string) ($j->teacher?->email ?: $j->teacher?->name), (string) $j->room,
            ])->all());
    }

    // ---------------------------------------------------------------- impor

    public function importForm(Request $request)
    {
        $semesters = $this->daftarSemester();

        return view('pages.school.schedules.import', [
            'semesters' => $semesters, 'semester' => $this->semesterDipilih($request, $semesters),
            'hasil' => session('hasil_impor_jadwal'), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function import(Request $request)
    {
        $this->hanyaAdmin($request);
        $simpan = $request->boolean('simpan');
        $request->merge(['simpan' => $simpan ? 1 : 0, 'buat_mapel' => $request->boolean('buat_mapel') ? 1 : 0, 'ganti' => $request->boolean('ganti') ? 1 : 0]);
        $this->buangKosong($request, ['semester_id']);

        try {
            $h = $this->api($request, ApiPelajaran::class, 'import');
        } catch (RuntimeException $e) {
            $h = ['ok' => false, 'code' => 422, 'body' => ['message' => $e->getMessage(), 'data' => ['errors' => [$e->getMessage()]]]];
        }
        $data = $h['body']['data'] ?? [];
        $hasil = [
            'ok'            => $h['ok'],
            'simpan'        => $simpan,
            'nama'          => (string) $request->file('file')?->getClientOriginalName(),
            'pesan'         => $this->pesanApi($h, 'Impor gagal.'),
            'total'         => (int) ($data['total'] ?? 0),
            'dibuat'        => (int) ($data['dibuat'] ?? 0),
            'mapel_baru'    => (int) ($data['mapel_baru'] ?? 0),
            'dinonaktifkan' => (int) ($data['dinonaktifkan'] ?? 0),
            'errors'        => array_slice(array_values((array) ($data['errors'] ?? [])), 0, 300),
            'disimpan'      => (bool) ($data['disimpan'] ?? false),
        ];

        return redirect()->route('school.web.schedules.import', array_filter(['semester' => $request->input('semester_id')]))
            ->with('hasil_impor_jadwal', $hasil)->with($h['ok'] ? 'success' : 'error', $hasil['pesan']);
    }

    public function template(Request $request)
    {
        return app()->call([app(ApiPelajaran::class), 'template']);
    }

    // ---------------------------------------------------------------- mata pelajaran

    public function subjects(Request $request)
    {
        return view('pages.school.schedules.subjects', [
            'rows'  => Subject::with('unit:id,name')->withCount(['schedules' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('school_unit_id')->orderBy('group')->orderBy('name')->get(),
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'ubah'  => $this->bolehUbah($request),
        ]);
    }

    public function storeSubject(Request $request)
    {
        $this->hanyaAdmin($request);
        $this->buangKosong($request, ['code', 'group']);
        if (! $request->filled('school_unit_id') && SchoolUnit::count() === 1) {
            $request->merge(['school_unit_id' => SchoolUnit::value('id')]);
        }

        return $this->selesai($this->api($request, ApiPelajaran::class, 'storeSubject'), route('school.web.schedules.subjects'));
    }

    public function updateSubject(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_active' => $request->boolean('is_active')]);
        foreach (['code', 'group'] as $k) {
            if (! $request->filled($k)) {
                $request->merge([$k => null]);
            }
        }

        return $this->selesai($this->api($request, ApiPelajaran::class, 'updateSubject', ['id' => $id]), route('school.web.schedules.subjects'));
    }

    // ---------------------------------------------------------------- jurnal mengajar

    public function journal(Request $request)
    {
        [$tab, $dari, $sampai, $kelas, $guru, $judul, $rows, $pesan] = $this->dataJurnal($request);

        return view('pages.school.schedules.journal', [
            'tab' => $tab, 'dari' => $dari, 'sampai' => $sampai, 'kelas' => $kelas, 'guru' => $guru, 'judul' => $judul, 'rows' => $rows, 'pesan' => $pesan,
            'kelasList' => $this->kelasTahunAktif(), 'guruList' => $this->daftarGuru(),
        ]);
    }

    public function journalExport(Request $request)
    {
        [$tab, $dari, $sampai, $kelas, $guru, $judul, $rows, $pesan] = $this->dataJurnal($request);
        if ($pesan) {
            return back()->with('error', $pesan);
        }
        $rows = array_map(fn ($r) => array_filter($r, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), $rows);
        $kolom = $rows ? array_keys($rows[0]) : ['keterangan'];
        $isi = $rows ? array_map('array_values', $rows) : [['Tidak ada data pada rentang ini']];

        return \App\Support\Pdf\PdfTabel::unduh("{$tab}_{$dari}_{$sampai}" . ($kelas ? '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kelas->name) : ''),
            mb_substr($judul, 0, 30), array_map(fn ($k) => str_replace('_', ' ', $k), $kolom), $isi);
    }

    /** @return array{0: string, 1: string, 2: string, 3: ?SchoolClass, 4: ?User, 5: string, 6: array, 7: ?string} */
    private function dataJurnal(Request $request): array
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TAB_JURNAL) ? (string) $request->query('tab') : 'jurnal';
        [$dari, $sampai] = $this->rentangDari($request);
        if ((int) Carbon::parse($dari)->diffInDays(Carbon::parse($sampai), true) > 91) {
            $dari = Carbon::parse($sampai)->subDays(91)->toDateString();
        }
        $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : null;
        $guru = null;
        if ($request->filled('guru')) {
            $guru = $this->daftarGuru()->firstWhere('id', (int) $request->query('guru')) ?? abort(404);
        }
        $layanan = app(LessonService::class);
        $cid = (int) SchoolContext::id();
        $pesan = null;
        $rows = [];
        switch ($tab) {
            case 'guru':
                $rows = $layanan->rekapGuru($cid, $dari, $sampai, $guru?->id);
                $judul = 'Keterisian jurnal guru';
                break;
            case 'mapel':
                $judul = 'Kehadiran per mapel';
                if (! $kelas) {
                    $pesan = 'Pilih kelas untuk melihat kehadiran per mapel.';
                } else {
                    $rows = $layanan->rekapMapel($kelas, $dari, $sampai);
                    $judul .= ' ' . $kelas->name;
                }
                break;
            default:
                $rows = $layanan->daftarJurnal($cid, $dari, $sampai, $kelas?->id, $guru?->id);
                $judul = 'Jurnal mengajar';
        }

        return [$tab, $dari, $sampai, $kelas, $guru, $judul, $rows, $pesan];
    }

    // ---------------------------------------------------------------- pembantu

    private function daftarSemester()
    {
        return Semester::with('academicYear:id,name,is_active,start_date')->get()
            ->sortByDesc(fn ($s) => ($s->academicYear?->start_date?->format('Ymd') ?? '00000000') . $s->number)->values();
    }

    private function semesterDipilih(Request $request, $semesters): ?Semester
    {
        if ($request->filled('semester')) {
            return $semesters->firstWhere('id', (int) $request->query('semester')) ?? abort(404);
        }

        return $semesters->first(fn ($s) => $s->is_active && $s->academicYear?->is_active)
            ?? $semesters->first(fn ($s) => $s->academicYear?->is_active)
            ?? $semesters->first();
    }

    private function kelasTahunAktif()
    {
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name']) : collect();
    }

    private function daftarGuru()
    {
        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'email', 'role']);
    }

    private function buangKosong(Request $request, array $kunci): void
    {
        foreach ($kunci as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }
    }
}
