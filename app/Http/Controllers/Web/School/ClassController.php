<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolAcademicController as ApiAkademik;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * W4: kelas (rombel) per tahun ajaran, dan tahun ajaran & semester (kelas selalu milik satu tahun ajaran).
 * Semua perubahan lewat App\Http\Controllers\Api\School\SchoolAcademicController.
 */
class ClassController extends Controller
{
    use PakaiApiSekolah;

    private function tahunTerpilih(Request $request): ?AcademicYear
    {
        if ($request->filled('tahun')) {
            return AcademicYear::find((int) $request->query('tahun'));
        }

        return AcademicYear::where('is_active', true)->orderByDesc('id')->first() ?? AcademicYear::orderByDesc('start_date')->first();
    }

    public function index(Request $request)
    {
        $tahun = $this->tahunTerpilih($request);
        $rows = $tahun ? SchoolClass::query()->where('academic_year_id', $tahun->id)
            ->with(['unit:id,name', 'homeroomTeacher:id,name', 'shift:id,name'])
            ->withCount(['students' => fn ($s) => $s->where('status', 'aktif')])
            ->when($request->filled('unit'), fn ($w) => $w->where('school_unit_id', (int) $request->query('unit')))
            ->orderBy('grade_level')->orderBy('name')->get() : collect();

        return view('pages.school.classes.index', [
            'tahun'  => $tahun,
            'semuaTahun' => AcademicYear::orderByDesc('start_date')->get(['id', 'name', 'is_active']),
            'rows'   => $rows,
            'units'  => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'tanpaKelas' => Student::where('status', 'aktif')->whereNull('current_class_id')->count(),
            'ubah'   => $this->bolehUbah($request),
        ]);
    }

    public function create(Request $request)
    {
        $this->hanyaAdmin($request);
        $tahun = $this->tahunTerpilih($request);
        if (! $tahun) {
            return redirect()->route('school.web.classes.years')->with('error', 'Buat tahun ajaran dulu sebelum menambah kelas.');
        }

        return view('pages.school.classes.form', $this->dataForm(null, $tahun));
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_active' => $request->boolean('is_active', true)]);
        $hasil = $this->api($request, ApiAkademik::class, 'storeClass');
        if ($hasil['ok']) {
            return redirect()->route('school.web.classes.index', ['tahun' => $hasil['body']['data']['academic_year_id'] ?? null])
                ->with('success', $this->pesanApi($hasil, 'Kelas ditambahkan.'));
        }

        return $this->selesai($hasil, route('school.web.classes.index'));
    }

    public function show(Request $request, int $id)
    {
        $k = SchoolClass::with(['unit:id,name', 'homeroomTeacher:id,name', 'shift:id,name', 'academicYear:id,name,is_active'])->findOrFail($id);
        $siswa = Student::where('current_class_id', $k->id)->where('status', 'aktif')->with('activeCard:id,cardable_type,cardable_id,uid,active_uid')->orderBy('name')->get();
        $utama = $this->waliUtama($siswa->pluck('id')->all());

        return view('pages.school.classes.show', [
            'k' => $k, 'siswa' => $siswa, 'wali' => $utama, 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request, int $id)
    {
        $k = SchoolClass::with(['academicYear:id,name', 'homeroomTeacher:id,name'])->findOrFail($id);
        $siswa = Student::where('current_class_id', $k->id)->where('status', 'aktif')->with('activeCard:id,cardable_type,cardable_id,uid,active_uid')->orderBy('name')->get();
        $wali = $this->waliUtama($siswa->pluck('id')->all());
        $no = 0;

        return \App\Support\Pdf\PdfTabel::unduh('kelas_' . preg_replace('/[^A-Za-z0-9]+/', '_', $k->name) . '_' . now()->format('Ymd'), 'Kelas ' . $k->name,
            ['No', 'NIS', 'NISN', 'Nama', 'JK', 'Mukim', 'UID Kartu', 'Wali utama', 'HP wali', 'Aplikasi wali'],
            $siswa->map(function (Student $s) use (&$no, $wali) {
                $w = $wali[$s->id] ?? null;

                return [++$no, $s->nis, (string) $s->nisn, $s->name, $s->gender, $s->is_boarding ? 'ya' : 'tidak', $s->activeCard?->uid ?? '',
                    $w?->name ?? '', $w?->phone ?? '', $w ? ($w->user_id ? 'sudah aktif' : 'belum') : ''];
            }));
    }

    public function edit(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $k = SchoolClass::findOrFail($id);

        return view('pages.school.classes.form', $this->dataForm($k, AcademicYear::find($k->academic_year_id)));
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_active' => $request->boolean('is_active')]);

        return $this->selesai($this->api($request, ApiAkademik::class, 'updateClass', ['id' => $id]), route('school.web.classes.show', $id));
    }

    // ---------------------------------------------------------------- tahun ajaran & semester

    public function years(Request $request)
    {
        return view('pages.school.classes.years', [
            'rows' => AcademicYear::with(['semesters' => fn ($q) => $q->orderBy('number')])->withCount('classes')->orderByDesc('start_date')->get(),
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function storeYear(Request $request)
    {
        $this->hanyaAdmin($request);
        $hasil = $this->api($request, ApiAkademik::class, 'storeYear');
        if ($hasil['ok'] && $request->boolean('aktifkan')) {
            $this->api($request, ApiAkademik::class, 'activateYear', ['id' => (int) $hasil['body']['data']['id']]);
        }

        return $this->selesai($hasil, route('school.web.classes.years'));
    }

    public function activateYear(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiAkademik::class, 'activateYear', ['id' => $id]), route('school.web.classes.years'));
    }

    public function storeSemester(Request $request)
    {
        $this->hanyaAdmin($request);
        if (trim((string) $request->input('name', '')) === '') {
            $request->request->remove('name');
        }
        $hasil = $this->api($request, ApiAkademik::class, 'storeSemester');
        if ($hasil['ok'] && $request->boolean('aktifkan')) {
            $this->api($request, ApiAkademik::class, 'activateSemester', ['id' => (int) $hasil['body']['data']['id']]);
        }

        return $this->selesai($hasil, route('school.web.classes.years'));
    }

    public function activateSemester(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiAkademik::class, 'activateSemester', ['id' => $id]), route('school.web.classes.years'));
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, Guardian> student_id => wali utama (atau wali pertama) */
    private function waliUtama(array $idSiswa): array
    {
        if (! $idSiswa) {
            return [];
        }
        $pivot = DB::table('guardian_student')->where('company_id', SchoolContext::id())->whereIn('student_id', $idSiswa)
            ->orderByDesc('is_primary')->orderBy('id')->get()->groupBy('student_id')->map(fn ($g) => $g->first());
        $wali = Guardian::whereIn('id', $pivot->pluck('guardian_id')->unique())->get(['id', 'name', 'phone', 'user_id'])->keyBy('id');
        $hasil = [];
        foreach ($pivot as $sid => $p) {
            if ($w = $wali->get($p->guardian_id)) {
                $hasil[(int) $sid] = $w;
            }
        }

        return $hasil;
    }

    private function dataForm(?SchoolClass $k, ?AcademicYear $tahun): array
    {
        return [
            'k'      => $k,
            'tahun'  => $tahun,
            'semuaTahun' => AcademicYear::orderByDesc('start_date')->get(['id', 'name', 'is_active']),
            'units'  => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'shifts' => SchoolShift::orderBy('name')->get(['id', 'name', 'school_unit_id']),
            'guru'   => User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'role']),
        ];
    }
}
