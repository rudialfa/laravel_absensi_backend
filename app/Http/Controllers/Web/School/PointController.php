<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolPointController as ApiPoin;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\PointThreshold;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentPoint;
use App\Models\School\ViolationType;
use App\Services\School\PointService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * W6: poin pelanggaran & prestasi - peringatan ambang (tandai ditindaklanjuti), rekap poin per kelas + Excel,
 * poin satu siswa (catat manual, batalkan dengan alasan), jenis pelanggaran/prestasi & ambang tindakan,
 * isi jenis & ambang bawaan, sinkron poin otomatis dari absensi. Perubahan lewat API sekolah (PointService).
 */
class PointController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    /** Sama dengan php artisan school:points-setup (bawaan yang bisa diubah sekolah). */
    private const JENIS_BAWAAN = [
        ['code' => 'TLB', 'name' => 'Terlambat masuk sekolah', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => 'terlambat'],
        ['code' => 'ALP', 'name' => 'Tidak masuk tanpa keterangan (alpa)', 'category' => 'pelanggaran', 'points' => 10, 'auto_source' => 'alpa'],
        ['code' => 'BLS', 'name' => 'Bolos jam pelajaran', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => 'alpa_pelajaran'],
        ['code' => 'SRG', 'name' => 'Seragam / atribut tidak lengkap', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => null],
        ['code' => 'HP', 'name' => 'Membawa / memakai HP tanpa izin', 'category' => 'pelanggaran', 'points' => 10, 'auto_source' => null],
        ['code' => 'KLH', 'name' => 'Berkelahi', 'category' => 'pelanggaran', 'points' => 50, 'auto_source' => null],
        ['code' => 'PRS', 'name' => 'Prestasi / juara lomba', 'category' => 'prestasi', 'points' => 10, 'auto_source' => null],
    ];

    private const AMBANG_BAWAAN = [
        ['points' => 25, 'name' => 'Teguran wali kelas', 'action' => 'Pembinaan oleh wali kelas'],
        ['points' => 50, 'name' => 'Surat Peringatan 1', 'action' => 'SP1 + pemberitahuan ke orang tua'],
        ['points' => 75, 'name' => 'Surat Peringatan 2', 'action' => 'SP2 + pembinaan BK'],
        ['points' => 100, 'name' => 'Panggilan orang tua', 'action' => 'SP3 + orang tua datang ke sekolah'],
    ];

    public const SUMBER = ['terlambat' => 'Terlambat (absensi harian)', 'alpa' => 'Alpa (absensi harian)', 'alpa_pelajaran' => 'Bolos jam pelajaran'];

    public function __construct(private PointService $poin)
    {
    }

    private function kelasAktif()
    {
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name']) : collect();
    }

    public function index(Request $request)
    {
        $semuaKelas = $this->kelasAktif();
        $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : $semuaKelas->first();

        return view('pages.school.points.index', [
            'alerts'     => $this->poin->daftarAmbang((int) SchoolContext::id(), $request->boolean('semua')),
            'semua'      => $request->boolean('semua'),
            'kelas'      => $kelas,
            'semuaKelas' => $semuaKelas,
            'rekap'      => $kelas ? $this->poin->rekapKelas($kelas, $this->hariIni()) : [],
            'adaJenis'   => ViolationType::exists(),
            'ubah'       => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request)
    {
        $kelas = SchoolClass::findOrFail((int) $request->query('kelas'));
        $rows = $this->poin->rekapKelas($kelas, $this->hariIni());

        return \App\Support\Pdf\PdfTabel::unduh('poin_kelas_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kelas->name) . '_' . now()->format('Ymd'), 'Poin ' . $kelas->name,
            ['NIS', 'Nama', 'Pelanggaran', 'Prestasi', 'Total', 'Ambang tercapai', 'Periode'],
            array_map(fn ($r) => [$r['nis'], $r['nama'], $r['pelanggaran'], $r['prestasi'], $r['total'], $r['ambang'], $r['periode']], $rows));
    }

    public function handleAlert(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPoin::class, 'handleAlert', ['id' => $id]), route('school.web.points.index'));
    }

    // ---------------------------------------------------------------- poin satu siswa

    public function student(Request $request, int $id)
    {
        $s = Student::withTrashed()->with('currentClass:id,name')->findOrFail($id);
        $tgl = $this->hariIni();
        [, $kunci, $kolom, $periodeId] = $this->poin->periode($s, $tgl);
        $riwayat = $kunci === null ? collect() : StudentPoint::with(['type:id,name', 'recorder:id,name'])
            ->where('student_id', $s->id)->where($kolom, $periodeId)->orderByDesc('date')->orderByDesc('id')->get();
        $jenis = ViolationType::where('is_active', true)->whereNull('auto_source')
            ->where(fn ($q) => $q->whereNull('school_unit_id')->orWhere('school_unit_id', $s->school_unit_id))
            ->orderBy('category')->orderBy('name')->get();

        return view('pages.school.points.student', [
            's' => $s, 'total' => $this->poin->total($s, $tgl), 'riwayat' => $riwayat, 'jenis' => $jenis, 'hariIni' => $tgl,
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function record(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        if (! $request->filled('date')) {
            $request->request->remove('date');
        }

        return $this->selesai($this->api($request, ApiPoin::class, 'record', ['id' => $id]), route('school.web.points.student', $id));
    }

    public function void(Request $request, int $pointId)
    {
        $this->hanyaAdmin($request);
        $sid = (int) StudentPoint::findOrFail($pointId)->student_id;

        return $this->selesai($this->api($request, ApiPoin::class, 'void', ['pointId' => $pointId]), route('school.web.points.student', $sid));
    }

    // ---------------------------------------------------------------- jenis, ambang, sinkron

    public function types(Request $request)
    {
        return view('pages.school.points.types', [
            'jenis'  => ViolationType::with('unit:id,name')->orderBy('category')->orderBy('name')->get(),
            'ambang' => PointThreshold::orderBy('points')->get(),
            'units'  => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'hariIni' => $this->hariIni(),
            'ubah'   => $this->bolehUbah($request),
        ]);
    }

    public function defaults(Request $request)
    {
        $this->hanyaAdmin($request);
        $dibuat = [];
        DB::transaction(function () use (&$dibuat) {
            if (! ViolationType::exists()) {
                foreach (self::JENIS_BAWAAN as $j) {
                    ViolationType::create($j);
                }
                $dibuat[] = count(self::JENIS_BAWAAN) . ' jenis';
            }
            if (! PointThreshold::exists()) {
                foreach (self::AMBANG_BAWAAN as $a) {
                    PointThreshold::create($a);
                }
                $dibuat[] = count(self::AMBANG_BAWAAN) . ' ambang';
            }
        });

        return redirect()->route('school.web.points.types')->with($dibuat ? 'success' : 'error',
            $dibuat ? 'Bawaan dibuat: ' . implode(' & ', $dibuat) . '. Silakan sesuaikan dengan tata tertib sekolah.' : 'Jenis & ambang sudah ada; bawaan tidak dibuat lagi.');
    }

    public function storeType(Request $request)
    {
        $this->hanyaAdmin($request);
        foreach (['school_unit_id', 'auto_source', 'effective_from', 'code', 'description'] as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }

        return $this->selesai($this->api($request, ApiPoin::class, 'storeType'), route('school.web.points.types'));
    }

    public function updateType(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_active' => $request->boolean('is_active')]);

        return $this->selesai($this->api($request, ApiPoin::class, 'updateType', ['id' => $id]), route('school.web.points.types'));
    }

    public function storeThreshold(Request $request)
    {
        $this->hanyaAdmin($request);
        $request->merge(['notify_guardian' => $request->boolean('notify_guardian')]);

        return $this->selesai($this->api($request, ApiPoin::class, 'storeThreshold'), route('school.web.points.types') . '#ambang');
    }

    public function updateThreshold(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        if ($request->has('notify_guardian')) {
            $request->merge(['notify_guardian' => $request->boolean('notify_guardian')]);
        }

        return $this->selesai($this->api($request, ApiPoin::class, 'updateThreshold', ['id' => $id]), route('school.web.points.types') . '#ambang');
    }

    public function destroyThreshold(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPoin::class, 'destroyThreshold', ['id' => $id]), route('school.web.points.types') . '#ambang');
    }

    public function sync(Request $request)
    {
        $this->hanyaAdmin($request);
        $hariIni = $this->hariIni();
        $request->merge([
            'from' => $request->input('from') ?: Carbon::parse($hariIni)->subDays(30)->toDateString(),
            'to'   => $request->input('to') ?: $hariIni,
        ]);

        return $this->selesai($this->api($request, ApiPoin::class, 'sync'), route('school.web.points.types') . '#sinkron');
    }
}
