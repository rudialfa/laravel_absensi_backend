<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Services\School\PromotionService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;

/**
 * W7a: kenaikan kelas massal di web (sama dengan php artisan school:promote).
 * 1. Pilih tahun asal & tujuan -> rencana otomatis (7A -> 8A, tingkat tertinggi -> lulus), bisa diubah per kelas (peta) dan per siswa.
 * 2. "Periksa" menyusun ulang rencana; "Jalankan" hanya bila rencana tanpa kesalahan, dalam satu transaksi
 *    (riwayat kelas tersimpan, siswa lulus/keluar: kartu nonaktif & keluar asrama). Tahun tujuan bisa langsung diaktifkan.
 * Kenaikan kelas hanya admin sekolah; kepala sekolah bisa melihat rencananya.
 */
class PromotionController extends Controller
{
    use PakaiApiSekolah;

    public const AKSI_SISWA = ['tinggal' => 'Tinggal kelas', 'lulus' => 'Lulus', 'keluar' => 'Keluar'];

    public function __construct(private PromotionService $naik)
    {
    }

    public function index(Request $request)
    {
        return $this->tampil($request, $this->peta($request->query('peta')), []);
    }

    public function run(Request $request)
    {
        $this->hanyaAdmin($request);
        $peta = $this->peta($request->input('peta'));
        $perSiswa = $this->perSiswa($request->input('siswa'));
        if (! $request->boolean('jalankan')) {
            return $this->tampil($request, $peta, $perSiswa);
        }

        [$dari, $ke] = $this->tahun($request);
        if (! $dari || ! $ke) {
            return back()->with('error', 'Pilih tahun ajaran asal dan tujuan.');
        }
        try {
            $rencana = $this->naik->plan((int) SchoolContext::id(), $dari->id, $ke->id, $peta, $perSiswa);
            if ($rencana['errors']) {
                return $this->tampil($request, $peta, $perSiswa)->with('galatJalankan', 'Kenaikan kelas TIDAK dijalankan: rencana masih punya ' . count($rencana['errors']) . ' kesalahan.');
            }
            $tanggal = $request->filled('tanggal') ? Carbon::createFromFormat('!Y-m-d', (string) $request->input('tanggal'))->toDateString() : null;
            $hasil = $this->naik->execute((int) SchoolContext::id(), $rencana, $tanggal, $request->boolean('aktifkan'));
        } catch (DomainException|\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('school.web.classes.index')->with('success', "Kenaikan kelas {$dari->name} -> {$ke->name} selesai: naik {$hasil['naik']}, tinggal kelas {$hasil['tinggal']}, "
            . "lulus {$hasil['lulus']}, keluar {$hasil['keluar']}, dilewati {$hasil['dilewati']}." . ($request->boolean('aktifkan') ? " Tahun ajaran aktif sekarang {$ke->name}." : ''));
    }

    private function tampil(Request $request, array $peta, array $perSiswa)
    {
        $tahunList = AcademicYear::orderBy('start_date')->get(['id', 'name', 'start_date', 'end_date', 'is_active']);
        [$dari, $ke] = $this->tahun($request, $tahunList);
        $rencana = null;
        $galat = null;
        if ($dari && $ke) {
            try {
                $rencana = $this->naik->plan((int) SchoolContext::id(), $dari->id, $ke->id, $peta, $perSiswa);
            } catch (DomainException $e) {
                $galat = $e->getMessage();
            }
        }
        $kelasAsal = $dari ? SchoolClass::where('academic_year_id', $dari->id)->withCount(['students' => fn ($q) => $q->where('status', 'aktif')])
            ->orderBy('school_unit_id')->orderBy('grade_level')->orderBy('name')->get() : collect();
        $kelasTujuan = $ke ? SchoolClass::where('academic_year_id', $ke->id)->where('is_active', true)->orderBy('grade_level')->orderBy('name')->get(['id', 'name', 'grade_level', 'school_unit_id'])
            : collect();

        return view('pages.school.classes.promotion', [
            'tahunList' => $tahunList, 'dari' => $dari, 'ke' => $ke, 'rencana' => $rencana, 'galat' => $galat,
            'kelasAsal' => $kelasAsal, 'kelasTujuan' => $kelasTujuan, 'peta' => $peta, 'perSiswa' => $perSiswa,
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    /** Tahun asal (bawaan: tahun aktif) & tujuan (bawaan: tahun berikutnya). @return array{0: ?AcademicYear, 1: ?AcademicYear} */
    private function tahun(Request $request, $daftar = null): array
    {
        $daftar ??= AcademicYear::orderBy('start_date')->get(['id', 'name', 'start_date', 'end_date', 'is_active']);
        $pilih = function (string $k) use ($request, $daftar) {
            $v = $request->input($k);
            if ($v === null || $v === '') {
                return null;
            }

            return $daftar->firstWhere('id', (int) $v) ?? abort(404);
        };
        $dari = $pilih('dari') ?? $daftar->firstWhere('is_active', true);
        $ke = $pilih('ke') ?? ($dari ? $daftar->first(fn ($t) => $t->start_date && $dari->start_date && $t->start_date->gt($dari->start_date)) : null);

        return [$dari, $ke];
    }

    /** peta[id kelas asal] = id kelas tujuan | 'lulus' | '' (otomatis). */
    private function peta(mixed $v): array
    {
        $hasil = [];
        foreach ((array) $v as $asal => $tujuan) {
            $tujuan = trim((string) $tujuan);
            if (ctype_digit((string) $asal) && ($tujuan === 'lulus' || ctype_digit($tujuan))) {
                $hasil[(int) $asal] = $tujuan === 'lulus' ? 'lulus' : (int) $tujuan;
            }
        }

        return $hasil;
    }

    /** siswa[id] = '' (ikut kelas) | tinggal | lulus | keluar | id kelas tujuan. */
    private function perSiswa(mixed $v): array
    {
        $hasil = [];
        foreach ((array) $v as $id => $aksi) {
            $aksi = trim((string) $aksi);
            if (ctype_digit((string) $id) && (array_key_exists($aksi, self::AKSI_SISWA) || ctype_digit($aksi))) {
                $hasil[(int) $id] = ctype_digit($aksi) ? (int) $aksi : $aksi;
            }
        }

        return $hasil;
    }
}
