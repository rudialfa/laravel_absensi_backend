<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentClassHistory;
use App\Services\School\StudentImportService;
use App\Support\School\Biodata;
use App\Support\School\SpreadsheetWriter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Data siswa (tahap S4a).
 *
 *   GET  students                      daftar (q, class_id, unit_id, status, per_page)
 *   GET  students/{id}                 detail (NIK & No. KK disamarkan)
 *   POST students                      tambah siswa (opsional langsung masuk kelas)
 *   PUT  students/{id}                 ubah biodata
 *   POST students/{id}/move-class      pindah / naik kelas
 *   POST students/{id}/leave           lulus / pindah / keluar / nonaktif
 *   POST students/{id}/reactivate      aktifkan lagi (kuota paket diperiksa)
 *   POST students/import               impor Excel/CSV (simpan=0 uji coba, simpan=1 simpan)
 *   GET  students/import-template      unduh template impor
 */
class SchoolStudentController extends Controller
{
    use ResponsSekolah;

    private const BIODATA = ['nisn', 'nik', 'kk_number', 'birth_place', 'birth_date', 'religion', 'citizenship', 'child_order',
        'father_name', 'mother_name', 'living_with', 'address', 'rt', 'rw', 'village', 'district', 'regency', 'province',
        'postal_code', 'is_boarding', 'entered_at', 'notes'];

    public function index(Request $request): JsonResponse
    {
        $q = Student::query()->with(['currentClass:id,name,grade_level', 'unit:id,name'])->orderBy('name');

        if ($request->filled('q')) {
            $cari = '%' . trim((string) $request->query('q')) . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $cari)->orWhere('nis', 'like', $cari)->orWhere('nisn', 'like', $cari));
        }
        if ($request->filled('class_id')) {
            $q->where('current_class_id', (int) $request->query('class_id'));
        }
        if ($request->filled('unit_id')) {
            $q->where('school_unit_id', (int) $request->query('unit_id'));
        }
        $q->where('status', $request->query('status', 'aktif'));

        $hal = $q->paginate($this->perHalaman($request));
        $hal->getCollection()->transform(fn (Student $s) => $this->ringkas($s));

        return $this->ok($hal);
    }

    public function show(int $id): JsonResponse
    {
        $s = Student::with(['currentClass:id,name,grade_level', 'unit:id,name', 'activeCard'])->findOrFail($id);

        return $this->ok($this->detail($s));
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate($this->aturan(true));
        $kelasId = $data['class_id'] ?? null;
        unset($data['class_id']);

        SchoolUnit::findOrFail($data['school_unit_id']);
        $kelas = $kelasId ? SchoolClass::findOrFail($kelasId) : null;

        $siswa = DB::transaction(function () use ($data, $kelas) {
            $s = new Student();
            $s->forceFill($data + ['status' => 'aktif'])->save();
            if ($kelas) {
                $s->assignToClass($kelas, 'masuk', !empty($data['entered_at']) ? Carbon::parse($data['entered_at']) : null);
            }

            return $s;
        });

        return $this->ok($this->detail($siswa->fresh(['currentClass', 'unit', 'activeCard'])), "Siswa {$siswa->name} ditambahkan.", 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $siswa = Student::findOrFail($id);
        $data = $request->validate($this->aturan(false, $siswa));
        unset($data['class_id']);
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }
        $siswa->forceFill($data)->save();

        return $this->ok($this->detail($siswa->fresh(['currentClass', 'unit', 'activeCard'])), 'Data siswa diperbarui.');
    }

    public function moveClass(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'class_id' => 'required|integer',
            'reason'   => ['sometimes', Rule::in(['masuk', 'naik', 'tinggal', 'pindah_kelas'])],
            'date'     => 'sometimes|date_format:Y-m-d',
        ]);
        $siswa = Student::findOrFail($id);
        $kelas = SchoolClass::findOrFail($data['class_id']);
        if ($siswa->status !== 'aktif') {
            return $this->gagal('Hanya siswa aktif yang bisa dipindah kelas.');
        }

        $siswa->assignToClass($kelas, $data['reason'] ?? 'pindah_kelas', !empty($data['date']) ? Carbon::parse($data['date']) : null);

        return $this->ok($this->detail($siswa->fresh(['currentClass', 'unit', 'activeCard'])), "Siswa dipindah ke kelas {$kelas->name}.");
    }

    public function leave(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['lulus', 'pindah', 'keluar', 'nonaktif'])],
            'date'   => 'sometimes|date_format:Y-m-d',
        ]);
        $siswa = Student::findOrFail($id);
        $siswa->markLeft($data['status'], !empty($data['date']) ? Carbon::parse($data['date']) : null);

        return $this->ok($this->detail($siswa->fresh(['currentClass', 'unit', 'activeCard'])), "Status siswa diubah menjadi {$data['status']}.");
    }

    public function reactivate(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $siswa = Student::findOrFail($id);
        if ($siswa->status === 'aktif') {
            return $this->gagal('Siswa sudah aktif.');
        }
        $siswa->forceFill(['status' => 'aktif', 'left_at' => null])->save();

        return $this->ok($this->detail($siswa->fresh(['currentClass', 'unit', 'activeCard'])), 'Siswa diaktifkan kembali. Atur kelasnya bila perlu.');
    }

    // ============================================================
    // IMPOR
    // ============================================================

    public function import(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $request->validate([
            'file'   => 'required|file|max:5120|mimes:xlsx,xls,csv,txt',
            'simpan' => 'sometimes|boolean',
        ]);

        $berkas = $request->file('file');
        $ext = strtolower($berkas->getClientOriginalExtension() ?: 'xlsx');
        $ext = in_array($ext, ['xlsx', 'xls', 'csv'], true) ? $ext : 'csv';
        $folder = storage_path('app/tmp_import');
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $nama = 'siswa_' . $this->lembagaId() . '_' . Str::random(12) . '.' . $ext;
        $berkas->move($folder, $nama);
        $path = $folder . DIRECTORY_SEPARATOR . $nama;

        try {
            $hasil = app(StudentImportService::class)->import($this->lembagaId(), $path, $request->boolean('simpan'));
        } finally {
            @unlink($path);
        }

        $adaGalat = !empty($hasil['errors']);

        return response()->json([
            'status'  => !$adaGalat,
            'message' => $adaGalat ? 'File berisi kesalahan. Tidak ada data yang disimpan.'
                : ($request->boolean('simpan') ? 'Impor siswa berhasil disimpan.' : 'Uji coba berhasil. Kirim lagi dengan simpan=1 untuk menyimpan.'),
            'data'    => $hasil,
        ], $adaGalat ? 422 : 200);
    }

    public function template()
    {
        $folder = storage_path('app/tmp_import');
        if (!is_dir($folder)) {
            mkdir($folder, 0775, true);
        }
        $path = SpreadsheetWriter::write($folder . DIRECTORY_SEPARATOR . 'template_siswa_' . Str::random(8) . '.xlsx', StudentImportService::templateRows(), 'Siswa');

        return response()->download($path, 'template_impor_siswa.xlsx')->deleteFileAfterSend(true);
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function aturan(bool $baru, ?Student $siswa = null): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $nisUnik = Rule::unique('students', 'nis')->where('company_id', $this->lembagaId())->whereNull('deleted_at');
        if ($siswa) {
            $nisUnik->ignore($siswa->id);
        }

        return [
            'school_unit_id' => "{$wajib}|integer",
            'class_id'       => 'sometimes|nullable|integer',
            'nis'            => [$wajib, 'string', 'max:30', $nisUnik],
            'name'           => "{$wajib}|string|max:150",
            'gender'         => [$wajib, Rule::in(['L', 'P'])],
            'nisn'           => 'sometimes|nullable|string|max:20',
            'nik'            => 'sometimes|nullable|string|max:20',
            'kk_number'      => 'sometimes|nullable|string|max:20',
            'birth_place'    => 'sometimes|nullable|string|max:100',
            'birth_date'     => 'sometimes|nullable|date_format:Y-m-d',
            'religion'       => 'sometimes|nullable|string|max:20',
            'citizenship'    => 'sometimes|nullable|string|max:3',
            'child_order'    => 'sometimes|nullable|integer|min:1|max:30',
            'father_name'    => 'sometimes|nullable|string|max:150',
            'mother_name'    => 'sometimes|nullable|string|max:150',
            'living_with'    => 'sometimes|nullable|string|max:20',
            'address'        => 'sometimes|nullable|string|max:500',
            'rt'             => 'sometimes|nullable|string|max:3',
            'rw'             => 'sometimes|nullable|string|max:3',
            'village'        => 'sometimes|nullable|string|max:100',
            'district'       => 'sometimes|nullable|string|max:100',
            'regency'        => 'sometimes|nullable|string|max:100',
            'province'       => 'sometimes|nullable|string|max:100',
            'postal_code'    => 'sometimes|nullable|string|max:5',
            'is_boarding'    => 'sometimes|boolean',
            'entered_at'     => 'sometimes|nullable|date_format:Y-m-d',
            'notes'          => 'sometimes|nullable|string|max:1000',
        ];
    }

    private function ringkas(Student $s): array
    {
        return [
            'id'          => $s->id,
            'nis'         => $s->nis,
            'nisn'        => $s->nisn,
            'name'        => $s->name,
            'gender'      => $s->gender,
            'status'      => $s->status,
            'is_boarding' => (bool) $s->is_boarding,
            'unit'        => $s->unit ? ['id' => $s->unit->id, 'name' => $s->unit->name] : null,
            'class'       => $s->currentClass ? ['id' => $s->currentClass->id, 'name' => $s->currentClass->name, 'grade_level' => $s->currentClass->grade_level] : null,
        ];
    }

    private function detail(Student $s): array
    {
        $data = $this->ringkas($s);
        foreach (self::BIODATA as $k) {
            $data[$k] = $s->{$k};
        }
        // Data kependudukan disamarkan (UU PDP). Untuk mengubah, kirim nilai lengkap lewat PUT.
        $data['nik'] = Biodata::samarkan($s->nik);
        $data['kk_number'] = Biodata::samarkan($s->kk_number);
        $data['left_at'] = $s->left_at;
        $data['card'] = $s->activeCard ? ['id' => $s->activeCard->id, 'uid' => $s->activeCard->uid, 'status' => $s->activeCard->status] : null;

        $pivot = DB::table('guardian_student')->where('company_id', $this->lembagaId())->where('student_id', $s->id)->get()->keyBy('guardian_id');
        $data['guardians'] = Guardian::whereIn('id', $pivot->keys())->get()->map(fn (Guardian $g) => [
            'id'                    => $g->id,
            'name'                  => $g->name,
            'phone'                 => $g->phone,
            'relationship'          => $pivot[$g->id]->relationship,
            'is_primary'            => (bool) $pivot[$g->id]->is_primary,
            'receive_notifications' => (bool) $pivot[$g->id]->receive_notifications,
            'activated'             => $g->isActivated(),
        ])->values();

        $data['class_history'] = StudentClassHistory::where('student_id', $s->id)->with('schoolClass:id,name')->orderByDesc('started_at')->get()
            ->map(fn ($h) => [
                'class'      => $h->schoolClass?->name,
                'started_at' => $h->started_at,
                'ended_at'   => $h->ended_at,
                'reason'     => $h->reason,
            ])->values();

        return $data;
    }
}
