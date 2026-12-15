<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tahun ajaran, semester, shift, dan kelas (tahap S4a).
 *
 *   GET  academic-years                    daftar tahun ajaran + semesternya
 *   POST academic-years                    tambah tahun ajaran
 *   POST academic-years/{id}/activate      jadikan tahun ajaran aktif
 *   POST semesters                         tambah semester
 *   POST semesters/{id}/activate           jadikan semester aktif
 *   GET|POST shifts, PUT|DELETE shifts/{id}
 *   GET|POST classes, GET|PUT classes/{id}
 */
class SchoolAcademicController extends Controller
{
    use ResponsSekolah;

    // ============================================================
    // TAHUN AJARAN & SEMESTER
    // ============================================================

    public function years(): JsonResponse
    {
        $tahun = AcademicYear::with(['semesters' => fn ($q) => $q->orderBy('number')])->orderByDesc('start_date')->get();

        return $this->ok($tahun);
    }

    public function storeYear(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'name'       => 'required|string|max:20',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date'   => 'required|date_format:Y-m-d|after:start_date',
        ]);

        if (AcademicYear::where('name', $data['name'])->exists()) {
            return $this->gagal("Tahun ajaran {$data['name']} sudah ada.");
        }

        $tahun = new AcademicYear();
        $tahun->forceFill($data + ['is_active' => false])->save();

        return $this->ok($tahun->fresh(), 'Tahun ajaran ditambahkan.', 201);
    }

    public function activateYear(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $tahun = AcademicYear::findOrFail($id);
        $tahun->activate();

        return $this->ok($tahun->fresh(), "Tahun ajaran {$tahun->name} sekarang aktif.");
    }

    public function storeSemester(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'academic_year_id' => 'required|integer',
            'number'           => 'required|integer|in:1,2',
            'name'             => 'nullable|string|max:50',
            'start_date'       => 'required|date_format:Y-m-d',
            'end_date'         => 'required|date_format:Y-m-d|after:start_date',
        ]);
        $tahun = AcademicYear::findOrFail($data['academic_year_id']);

        if (Semester::where('academic_year_id', $tahun->id)->where('number', $data['number'])->exists()) {
            return $this->gagal("Semester {$data['number']} untuk tahun ajaran {$tahun->name} sudah ada.");
        }

        $semester = new Semester();
        $semester->forceFill([
            'academic_year_id' => $tahun->id,
            'number'           => (int) $data['number'],
            'name'             => $data['name'] ?? ((int) $data['number'] === 1 ? 'Ganjil' : 'Genap'),
            'start_date'       => $data['start_date'],
            'end_date'         => $data['end_date'],
            'is_active'        => false,
        ])->save();

        return $this->ok($semester->fresh(), 'Semester ditambahkan.', 201);
    }

    public function activateSemester(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $semester = Semester::findOrFail($id);
        $semester->activate();

        return $this->ok($semester->fresh(), 'Semester sekarang aktif.');
    }

    // ============================================================
    // SHIFT
    // ============================================================

    public function shifts(Request $request): JsonResponse
    {
        $q = SchoolShift::query()->orderBy('school_unit_id')->orderBy('name');
        if ($request->filled('unit_id')) {
            $q->where('school_unit_id', (int) $request->query('unit_id'));
        }

        return $this->ok($q->get());
    }

    public function storeShift(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'school_unit_id' => 'required|integer',
            'name'           => 'required|string|max:50',
        ]);
        SchoolUnit::findOrFail($data['school_unit_id']);

        if (SchoolShift::where('school_unit_id', $data['school_unit_id'])->where('name', $data['name'])->exists()) {
            return $this->gagal("Shift {$data['name']} sudah ada di unit ini.");
        }

        $shift = new SchoolShift();
        $shift->forceFill($data)->save();

        return $this->ok($shift->fresh(), 'Shift ditambahkan.', 201);
    }

    public function updateShift(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $shift = SchoolShift::findOrFail($id);
        $data = $request->validate(['name' => 'required|string|max:50']);
        $shift->forceFill($data)->save();

        return $this->ok($shift->fresh(), 'Shift diperbarui.');
    }

    public function destroyShift(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $shift = SchoolShift::findOrFail($id);
        if (SchoolClass::where('school_shift_id', $shift->id)->exists()) {
            return $this->gagal('Shift masih dipakai kelas. Pindahkan kelasnya ke shift lain dulu.');
        }
        $shift->delete();

        return $this->ok(null, 'Shift dihapus.');
    }

    // ============================================================
    // KELAS
    // ============================================================

    public function classes(Request $request): JsonResponse
    {
        $q = SchoolClass::query()
            ->withCount(['students' => fn ($s) => $s->where('status', 'aktif')])
            ->orderBy('grade_level')->orderBy('name');

        if ($request->filled('academic_year_id')) {
            $q->where('academic_year_id', (int) $request->query('academic_year_id'));
        } elseif ($aktif = AcademicYear::where('is_active', true)->value('id')) {
            $q->where('academic_year_id', $aktif);
        }
        if ($request->filled('unit_id')) {
            $q->where('school_unit_id', (int) $request->query('unit_id'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }

        return $this->ok($q->get());
    }

    public function showClass(int $id): JsonResponse
    {
        $kelas = SchoolClass::with(['homeroomTeacher:id,name', 'shift:id,name', 'academicYear:id,name'])
            ->withCount(['students' => fn ($s) => $s->where('status', 'aktif')])
            ->findOrFail($id);

        return $this->ok($kelas);
    }

    public function storeClass(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiKelas($request, true);
        $kelas = new SchoolClass();
        $kelas->forceFill($data + ['is_active' => true])->save();

        return $this->ok($kelas->fresh(), "Kelas {$kelas->name} ditambahkan.", 201);
    }

    public function updateClass(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $kelas = SchoolClass::findOrFail($id);
        $data = $this->validasiKelas($request, false, $kelas);
        $kelas->forceFill($data)->save();

        return $this->ok($kelas->fresh(), "Kelas {$kelas->name} diperbarui.");
    }

    private function validasiKelas(Request $request, bool $baru, ?SchoolClass $kelas = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id'   => "{$wajib}|integer",
            'academic_year_id' => "{$wajib}|integer",
            'name'             => "{$wajib}|string|max:50",
            'grade_level'      => "{$wajib}|integer|min:1|max:13",
            'school_shift_id'  => 'sometimes|nullable|integer',
            'major'            => 'sometimes|nullable|string|max:50',
            'homeroom_user_id' => 'sometimes|nullable|integer',
            'capacity'         => 'sometimes|nullable|integer|min:1|max:200',
            'is_active'        => 'sometimes|boolean',
        ]);

        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        if (!empty($data['academic_year_id'])) {
            AcademicYear::findOrFail($data['academic_year_id']);
        }
        if (!empty($data['school_shift_id'])) {
            SchoolShift::findOrFail($data['school_shift_id']);
        }
        if (!empty($data['homeroom_user_id'])
            && !User::where('id', $data['homeroom_user_id'])->where('company_id', $this->lembagaId())->where('is_active', true)->exists()) {
            throw new \DomainException('Wali kelas harus pegawai aktif sekolah ini.');
        }

        $tahun = $data['academic_year_id'] ?? $kelas?->academic_year_id;
        $nama = $data['name'] ?? $kelas?->name;
        if ($tahun && $nama && SchoolClass::where('academic_year_id', $tahun)->where('name', $nama)
            ->when($kelas, fn ($q) => $q->where('id', '!=', $kelas->id))->exists()) {
            throw new \DomainException("Kelas {$nama} sudah ada di tahun ajaran ini.");
        }

        return $data;
    }
}
