<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\AcademicYear;
use App\Models\School\ClassSchedule;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Subject;
use App\Models\User;
use App\Services\School\ScheduleImportService;
use App\Support\School\SpreadsheetWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Mata pelajaran & jadwal pelajaran (tahap S4a-2).
 *
 *   GET  subjects                     daftar mapel (unit_id, active)
 *   POST subjects                     tambah mapel
 *   PUT  subjects/{id}                ubah / nonaktifkan mapel
 *   GET  schedules                    jadwal (semester_id = bawaan semester aktif, class_id, teacher_id, day)
 *   POST schedules                    tambah jadwal (bentrok kelas / guru ditolak)
 *   PUT  schedules/{id}               ubah jadwal
 *   DELETE schedules/{id}             hapus jadwal; kalau sudah punya jurnal mengajar -> dinonaktifkan
 *   POST schedules/import             impor jadwal Excel/CSV (simpan=0 uji coba, simpan=1 simpan)
 *   GET  schedules/import-template    unduh template impor jadwal
 */
class SchoolLessonController extends Controller
{
    use ResponsSekolah;

    // ============================================================
    // MATA PELAJARAN
    // ============================================================

    public function subjects(Request $request): JsonResponse
    {
        $q = Subject::query()->orderBy('school_unit_id')->orderBy('group')->orderBy('name');
        if ($request->filled('unit_id')) {
            $q->where('school_unit_id', (int) $request->query('unit_id'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }

        return $this->ok($q->get());
    }

    public function storeSubject(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'school_unit_id' => 'required|integer',
            'name'           => 'required|string|max:100',
            'code'           => 'sometimes|nullable|string|max:20',
            'group'          => 'sometimes|nullable|string|max:50',
        ]);
        SchoolUnit::findOrFail($data['school_unit_id']);

        $mapel = new Subject();
        $mapel->forceFill($data + ['is_active' => true])->save();

        return $this->ok($mapel->fresh(), "Mapel {$mapel->name} ditambahkan.", 201);
    }

    public function updateSubject(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $mapel = Subject::findOrFail($id);
        $data = $request->validate([
            'name'      => 'sometimes|string|max:100',
            'code'      => 'sometimes|nullable|string|max:20',
            'group'     => 'sometimes|nullable|string|max:50',
            'is_active' => 'sometimes|boolean',
        ]);
        $mapel->forceFill($data)->save();

        return $this->ok($mapel->fresh(), 'Mapel diperbarui.');
    }

    // ============================================================
    // JADWAL PELAJARAN
    // ============================================================

    public function schedules(Request $request): JsonResponse
    {
        $semesterId = $request->filled('semester_id') ? (int) $request->query('semester_id') : $this->semesterAktifId();
        $q = ClassSchedule::query()
            ->with(['subject:id,name,code', 'teacher:id,name', 'schoolClass:id,name,grade_level'])
            ->where('semester_id', $semesterId)
            ->orderBy('day_of_week')->orderBy('start_time');

        if ($request->filled('class_id')) {
            $q->where('school_class_id', (int) $request->query('class_id'));
        }
        if ($request->filled('teacher_id')) {
            $q->where('teacher_user_id', (int) $request->query('teacher_id'));
        }
        if ($request->filled('day')) {
            $q->where('day_of_week', ClassSchedule::hari($request->query('day')));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        } else {
            $q->where('is_active', true);
        }

        return $this->ok([
            'semester_id' => $semesterId,
            'jadwal'      => $q->get()->map(fn (ClassSchedule $j) => $this->bentukJadwal($j))->values(),
        ]);
    }

    public function storeSchedule(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasiJadwal($request, true);
        $jadwal = new ClassSchedule();
        $jadwal->forceFill($data + ['is_active' => true])->save();

        return $this->ok($this->bentukJadwal($jadwal->fresh(['subject', 'teacher', 'schoolClass'])), 'Jadwal ditambahkan.', 201);
    }

    public function updateSchedule(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $jadwal = ClassSchedule::findOrFail($id);
        $data = $this->validasiJadwal($request, false);
        $jadwal->forceFill($data)->save();

        return $this->ok($this->bentukJadwal($jadwal->fresh(['subject', 'teacher', 'schoolClass'])), 'Jadwal diperbarui.');
    }

    public function destroySchedule(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $jadwal = ClassSchedule::findOrFail($id);
        if ($jadwal->sessions()->exists()) {
            $jadwal->forceFill(['is_active' => false])->save();

            return $this->ok(['id' => $jadwal->id, 'is_active' => false, 'deleted' => false],
                'Jadwal sudah punya jurnal mengajar, jadi dinonaktifkan (riwayat tetap tersimpan).');
        }
        $jadwal->delete();

        return $this->ok(['id' => $id, 'deleted' => true], 'Jadwal dihapus.');
    }

    public function import(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $request->validate([
            'file'        => 'required|file|max:5120|mimes:xlsx,xls,csv,txt',
            'simpan'      => 'sometimes|boolean',
            'semester_id' => 'sometimes|nullable|integer',
            'buat_mapel'  => 'sometimes|boolean',
            'ganti'       => 'sometimes|boolean',
        ]);
        $opsi = [
            'buat_mapel' => $request->boolean('buat_mapel'),
            'ganti'      => $request->boolean('ganti'),
        ];
        if ($request->filled('semester_id')) {
            $opsi['semester_id'] = Semester::findOrFail((int) $request->input('semester_id'))->id;
        }

        $berkas = $request->file('file');
        $ext = strtolower($berkas->getClientOriginalExtension() ?: 'xlsx');
        $ext = in_array($ext, ['xlsx', 'xls', 'csv'], true) ? $ext : 'csv';
        $folder = storage_path('app/tmp_import');
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $nama = 'jadwal_' . $this->lembagaId() . '_' . Str::random(12) . '.' . $ext;
        $berkas->move($folder, $nama);
        $path = $folder . DIRECTORY_SEPARATOR . $nama;

        try {
            $hasil = app(ScheduleImportService::class)->import($this->lembagaId(), $path, $request->boolean('simpan'), $opsi);
        } finally {
            @unlink($path);
        }

        $adaGalat = !empty($hasil['errors']);

        return response()->json([
            'status'  => !$adaGalat,
            'message' => $adaGalat ? 'File berisi kesalahan. Tidak ada jadwal yang disimpan.'
                : ($request->boolean('simpan') ? 'Impor jadwal berhasil disimpan.' : 'Uji coba berhasil. Kirim lagi dengan simpan=1 untuk menyimpan.'),
            'data'    => $hasil,
        ], $adaGalat ? 422 : 200);
    }

    public function template()
    {
        $folder = storage_path('app/tmp_import');
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $path = SpreadsheetWriter::write($folder . DIRECTORY_SEPARATOR . 'template_jadwal_' . Str::random(8) . '.xlsx', ScheduleImportService::templateRows(), 'Jadwal');

        return response()->download($path, 'template_impor_jadwal.xlsx')->deleteFileAfterSend(true);
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function semesterAktifId(): ?int
    {
        $tahun = AcademicYear::where('is_active', true)->orderByDesc('id')->first();
        $id = $tahun ? $tahun->semesters()->where('is_active', true)->value('id') : null;

        return $id ? (int) $id : null;
    }

    private function validasiJadwal(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'semester_id'     => 'sometimes|nullable|integer',
            'school_class_id' => "{$wajib}|integer",
            'subject_id'      => "{$wajib}|integer",
            'teacher_user_id' => "{$wajib}|integer",
            'day_of_week'     => "{$wajib}",
            'start_time'      => "{$wajib}|string|max:8",
            'end_time'        => "{$wajib}|string|max:8",
            'period_start'    => 'sometimes|nullable|integer|min:1|max:20',
            'period_end'      => 'sometimes|nullable|integer|min:1|max:20',
            'room'            => 'sometimes|nullable|string|max:50',
            'is_active'       => 'sometimes|boolean',
        ]);

        if ($baru && empty($data['semester_id'])) {
            $data['semester_id'] = $this->semesterAktifId();
            if (!$data['semester_id']) {
                throw new \DomainException('Belum ada semester aktif. Aktifkan semester dulu atau kirim semester_id.');
            }
        }
        if (array_key_exists('semester_id', $data) && $data['semester_id'] === null) {
            unset($data['semester_id']);
        }

        // Rujukan wajib milik sekolah ini (findOrFail memakai filter sekolah otomatis -> 404 bila bukan)
        if (!empty($data['semester_id'])) {
            Semester::findOrFail($data['semester_id']);
        }
        if (!empty($data['school_class_id'])) {
            SchoolClass::findOrFail($data['school_class_id']);
        }
        if (!empty($data['subject_id'])) {
            Subject::findOrFail($data['subject_id']);
        }
        if (!empty($data['teacher_user_id'])) {
            $this->pastikanPegawai((int) $data['teacher_user_id'], 'Guru pengampu');
        }

        return $data;
    }

    private function pastikanPegawai(int $userId, string $label): void
    {
        $ok = User::where('id', $userId)->where('company_id', $this->lembagaId())
            ->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->exists();
        if (!$ok) {
            throw new \DomainException("{$label} harus pegawai aktif sekolah ini.");
        }
    }

    private function bentukJadwal(ClassSchedule $j): array
    {
        return [
            'id'           => $j->id,
            'semester_id'  => $j->semester_id,
            'day_of_week'  => $j->day_of_week,
            'day_name'     => ClassSchedule::HARI[$j->day_of_week] ?? null,
            'start_time'   => substr((string) $j->start_time, 0, 5),
            'end_time'     => substr((string) $j->end_time, 0, 5),
            'period_start' => $j->period_start,
            'period_end'   => $j->period_end,
            'room'         => $j->room,
            'is_active'    => (bool) $j->is_active,
            'class'        => $j->schoolClass ? ['id' => $j->schoolClass->id, 'name' => $j->schoolClass->name] : null,
            'subject'      => $j->subject ? ['id' => $j->subject->id, 'name' => $j->subject->name, 'code' => $j->subject->code] : null,
            'teacher'      => $j->teacher ? ['id' => $j->teacher->id, 'name' => $j->teacher->name] : null,
        ];
    }
}
