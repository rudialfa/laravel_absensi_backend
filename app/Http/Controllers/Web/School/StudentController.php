<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolGuardianController as ApiWali;
use App\Http\Controllers\Api\School\SchoolRfidController as ApiKartu;
use App\Http\Controllers\Api\School\SchoolStudentController as ApiSiswa;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentClassHistory;
use App\Services\School\SchoolQuota;
use App\Support\School\Biodata;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * W4: data siswa di web admin sekolah - daftar, tambah, ubah biodata, pindah kelas (satu / banyak sekaligus),
 * status keluar & aktif lagi, wali murid, kartu RFID, impor Excel, unduh Excel.
 * Semua perubahan lewat controller API sekolah (App\Http\Controllers\Api\School\*).
 */
class StudentController extends Controller
{
    use PakaiApiSekolah;

    public const STATUS = ['aktif' => 'Aktif', 'lulus' => 'Lulus', 'pindah' => 'Pindah', 'keluar' => 'Keluar', 'nonaktif' => 'Nonaktif', 'semua' => 'Semua'];

    public const ALASAN_KELAS = ['pindah_kelas' => 'Pindah kelas', 'masuk' => 'Masuk (siswa baru)', 'naik' => 'Naik kelas', 'tinggal' => 'Tinggal kelas'];

    private function cari(Request $request)
    {
        $status = $request->query('status', 'aktif');
        $q = trim((string) $request->query('q', ''));
        $kelas = (string) $request->query('kelas', '');

        return Student::query()->with(['currentClass:id,name,grade_level', 'unit:id,name', 'activeCard:id,cardable_type,cardable_id,uid,active_uid'])
            ->when($status !== 'semua', fn ($w) => $w->where('status', array_key_exists($status, self::STATUS) ? $status : 'aktif'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('nis', 'like', "%{$q}%")->orWhere('nisn', 'like', "%{$q}%")))
            ->when($kelas === 'tanpa', fn ($w) => $w->whereNull('current_class_id'))
            ->when(ctype_digit($kelas), fn ($w) => $w->where('current_class_id', (int) $kelas))
            ->when($request->filled('unit'), fn ($w) => $w->where('school_unit_id', (int) $request->query('unit')))
            ->when($request->query('kartu') === 'belum', fn ($w) => $w->whereDoesntHave('activeCard'))
            ->when($request->query('kartu') === 'sudah', fn ($w) => $w->whereHas('activeCard'))
            ->orderBy('name');
    }

    /** Kelas tahun ajaran aktif (untuk pilihan). */
    private function kelasAktif()
    {
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return $tahun ? SchoolClass::where('academic_year_id', $tahun)->with('unit:id,name')->orderBy('grade_level')->orderBy('name')->get() : collect();
    }

    public function index(Request $request)
    {
        $id = (int) SchoolContext::id();
        $rows = $this->cari($request)->paginate(30)->withQueryString();
        $kuota = app(SchoolQuota::class);
        $jumlah = Student::query()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status')->all();
        $jumlah['semua'] = array_sum($jumlah);

        return view('pages.school.students.index', [
            'rows'     => $rows,
            'jumlah'   => $jumlah,
            'kelas'    => $this->kelasAktif(),
            'units'    => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'kuota'    => ['aktif' => $kuota->jumlahSiswaAktif($id), 'batas' => $kuota->batasSiswa($id)],
            'tanpaKartu' => Student::where('status', 'aktif')->whereDoesntHave('activeCard')->count(),
            'tanpaKelas' => Student::where('status', 'aktif')->whereNull('current_class_id')->count(),
            'ubah'     => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request)
    {
        $siswa = $this->cari($request)->get();
        $pivot = DB::table('guardian_student')->where('company_id', SchoolContext::id())->whereIn('student_id', $siswa->pluck('id'))
            ->orderByDesc('is_primary')->orderBy('id')->get()->groupBy('student_id');
        $wali = Guardian::whereIn('id', $pivot->flatten()->pluck('guardian_id')->unique())->get(['id', 'name', 'phone'])->keyBy('id');
        $tgl = fn ($d) => $d ? $d->format('d/m/Y') : '';

        // Judul kolom = nama kolom impor, jadi file ini bisa diubah lalu diimpor lagi (NIK & No. KK tidak ikut diunduh).
        $judul = ['NIS', 'Nama', 'JK', 'NISN', 'Kelas', 'Unit', 'Tempat Lahir', 'Tanggal Lahir', 'Alamat', 'Tanggal Masuk', 'Mukim', 'UID Kartu',
            'Nama Wali', 'HP Wali', 'Hubungan Wali', 'Agama', 'Kewarganegaraan', 'Anak Ke', 'Nama Ayah', 'Nama Ibu', 'Jenis Tinggal',
            'RT', 'RW', 'Kelurahan', 'Kecamatan', 'Kabupaten', 'Provinsi', 'Kode Pos', 'Status'];
        $baris = $siswa->map(function (Student $s) use ($pivot, $wali, $tgl) {
            $p = $pivot->get($s->id)?->first();
            $w = $p ? $wali->get($p->guardian_id) : null;

            return [$s->nis, $s->name, $s->gender, (string) $s->nisn, $s->currentClass?->name ?? '', $s->unit?->name ?? '', (string) $s->birth_place,
                $tgl($s->birth_date), (string) $s->address, $tgl($s->entered_at), $s->is_boarding ? 'ya' : 'tidak', $s->activeCard?->uid ?? '',
                $w?->name ?? '', $w?->phone ?? '', $p?->relationship ?? '', (string) $s->religion, (string) $s->citizenship,
                $s->child_order === null ? '' : (string) $s->child_order, (string) $s->father_name, (string) $s->mother_name, (string) $s->living_with,
                (string) $s->rt, (string) $s->rw, (string) $s->village, (string) $s->district, (string) $s->regency, (string) $s->province,
                (string) $s->postal_code, $s->status];
        });

        return Spreadsheet::unduh('siswa_' . now()->format('Ymd'), 'Siswa', $judul, $baris);
    }

    public function create(Request $request)
    {
        $this->hanyaAdmin($request);

        return view('pages.school.students.form', $this->dataForm(null) + ['kelasAwal' => (int) $request->query('kelas')]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $hasil = $this->api($request, ApiSiswa::class, 'store');
        if ($hasil['ok']) {
            return redirect()->route('school.web.students.show', $hasil['body']['data']['id'])->with('success', $this->pesanApi($hasil, 'Siswa ditambahkan.'));
        }

        return $this->selesai($hasil, route('school.web.students.index'));
    }

    public function show(Request $request, int $id)
    {
        $s = Student::with(['currentClass:id,name,grade_level,academic_year_id', 'unit:id,name', 'activeCard'])->findOrFail($id);
        $pivot = DB::table('guardian_student')->where('company_id', SchoolContext::id())->where('student_id', $s->id)->get()->keyBy('guardian_id');
        $wali = Guardian::whereIn('id', $pivot->keys())->orderBy('name')->get()
            ->map(fn (Guardian $g) => ['g' => $g, 'p' => $pivot[$g->id]])->sortByDesc(fn ($x) => (int) $x['p']->is_primary)->values();
        $riwayat = StudentClassHistory::where('student_id', $s->id)->with(['schoolClass:id,name', 'academicYear:id,name'])->orderByDesc('started_at')->orderByDesc('id')->get();
        $kartu = $s->rfidCards()->orderByDesc('id')->limit(10)->get();

        return view('pages.school.students.show', [
            's' => $s, 'wali' => $wali, 'riwayat' => $riwayat, 'kartu' => $kartu, 'kelas' => $this->kelasAktif(),
            'ubah' => $this->bolehUbah($request), 'nik' => Biodata::samarkan($s->nik), 'kk' => Biodata::samarkan($s->kk_number),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return view('pages.school.students.form', $this->dataForm(Student::findOrFail($id)));
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        // NIK & No. KK ditampilkan tersamar; dikosongkan = tidak diubah.
        foreach (['nik', 'kk_number'] as $k) {
            if (trim((string) $request->input($k, '')) === '') {
                $request->request->remove($k);
                $request->query->remove($k);
            }
        }
        $request->request->remove('class_id');

        return $this->selesai($this->api($request, ApiSiswa::class, 'update', ['id' => $id]), route('school.web.students.show', $id), 'Data siswa diperbarui.');
    }

    public function move(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->validate(['class_id' => 'required|integer', 'reason' => 'required|in:' . implode(',', array_keys(self::ALASAN_KELAS)), 'date' => 'nullable|date_format:Y-m-d']);
        if (! $request->filled('date')) {
            $request->request->remove('date');
        }

        return $this->selesai($this->api($request, ApiSiswa::class, 'moveClass', ['id' => $id]), route('school.web.students.show', $id));
    }

    /** Pindahkan banyak siswa sekaligus ke satu kelas (dari daftar siswa). */
    public function bulkMove(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'ids'      => 'required|array|min:1|max:200',
            'ids.*'    => 'integer',
            'class_id' => 'required|integer',
            'reason'   => 'required|in:' . implode(',', array_keys(self::ALASAN_KELAS)),
        ]);
        $kelas = SchoolClass::findOrFail($data['class_id']);

        $ok = 0;
        $gagal = [];
        foreach (array_unique($data['ids']) as $sid) {
            $s = Student::find((int) $sid);
            if (! $s) {
                $gagal[] = "#{$sid}: tidak ditemukan";
                continue;
            }
            if ((int) $s->current_class_id === (int) $kelas->id) {
                $ok++;
                continue;
            }
            $h = $this->api($request, ApiSiswa::class, 'moveClass', ['id' => $s->id], ['class_id' => $kelas->id, 'reason' => $data['reason']]);
            if ($h['ok']) {
                $ok++;
            } else {
                $gagal[] = "{$s->name}: " . $this->pesanApi($h, 'gagal');
            }
        }

        $pesan = "{$ok} siswa sekarang di kelas {$kelas->name}.";
        if ($gagal) {
            return back()->with('error', $pesan . ' Gagal ' . count($gagal) . ': ' . implode('; ', array_slice($gagal, 0, 5)) . (count($gagal) > 5 ? '; ...' : ''));
        }

        return back()->with('success', $pesan);
    }

    public function leave(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        if (! $request->filled('date')) {
            $request->request->remove('date');
        }

        return $this->selesai($this->api($request, ApiSiswa::class, 'leave', ['id' => $id]), route('school.web.students.show', $id));
    }

    public function reactivate(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiSiswa::class, 'reactivate', ['id' => $id]), route('school.web.students.show', $id));
    }

    // ---------------------------------------------------------------- wali & kartu (dari halaman siswa)

    public function storeGuardian(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_primary' => $request->boolean('is_primary'), 'receive_notifications' => $request->boolean('receive_notifications')]);

        return $this->selesai($this->api($request, ApiWali::class, 'store', ['studentId' => $id]), route('school.web.students.show', $id) . '#wali');
    }

    public function detachGuardian(Request $request, int $id, int $guardianId)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiWali::class, 'detach', ['studentId' => $id, 'guardianId' => $guardianId]), route('school.web.students.show', $id) . '#wali');
    }

    public function card(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKartu::class, 'assignStudent', ['studentId' => $id]), route('school.web.students.show', $id) . '#kartu');
    }

    // ---------------------------------------------------------------- impor Excel

    public function importForm(Request $request)
    {
        return view('pages.school.students.import', ['hasil' => session('hasil_impor'), 'ubah' => $this->bolehUbah($request)]);
    }

    public function import(Request $request)
    {
        $this->hanyaAdmin($request);
        $simpan = $request->boolean('simpan');
        $request->merge(['simpan' => $simpan ? 1 : 0]);

        try {
            $h = $this->api($request, ApiSiswa::class, 'import');
        } catch (RuntimeException $e) {
            $h = ['ok' => false, 'code' => 422, 'body' => ['message' => $e->getMessage(), 'data' => ['errors' => [$e->getMessage()]]]];
        }

        $data = $h['body']['data'] ?? [];
        $hasil = [
            'ok'       => $h['ok'],
            'simpan'   => $simpan,
            'nama'     => (string) $request->file('file')?->getClientOriginalName(),
            'pesan'    => $this->pesanApi($h, 'Impor gagal.'),
            'total'    => (int) ($data['total'] ?? 0),
            'baru'     => (int) ($data['baru'] ?? 0),
            'sudah'    => (int) ($data['sudah_ada'] ?? 0),
            'kelas'    => (int) ($data['kelas_diatur'] ?? 0),
            'kartu'    => (int) ($data['kartu_dipasang'] ?? 0),
            'wali'     => (int) ($data['wali_dihubungkan'] ?? 0),
            'errors'   => array_slice(array_values((array) ($data['errors'] ?? [])), 0, 300),
            'disimpan' => (bool) ($data['disimpan'] ?? false),
        ];

        return redirect()->route('school.web.students.import')->with('hasil_impor', $hasil)
            ->with($h['ok'] ? 'success' : 'error', $hasil['pesan']);
    }

    public function template(Request $request)
    {
        return app()->call([app(ApiSiswa::class), 'template']);
    }

    // ---------------------------------------------------------------- pembantu

    private function dataForm(?Student $s): array
    {
        return [
            's'      => $s,
            'units'  => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'kelas'  => $this->kelasAktif(),
            'nik'    => Biodata::samarkan($s?->nik),
            'kk'     => Biodata::samarkan($s?->kk_number),
        ];
    }
}
