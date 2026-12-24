<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyAttendanceController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hr\HrAttendanceReport;
use App\Support\Web\ApiBridge;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W1: absensi harian, rekap bulanan, riwayat per karyawan, unduhan Excel & PDF (web HR). */
class HrAttendanceController extends Controller
{
    public function __construct(private HrAttendanceReport $laporan) {}

    public function daily(Request $request)
    {
        $c = $request->user()->company;
        $tanggal = $this->tanggal($request->query('tanggal'));
        $hari = $this->laporan->hari($c, $tanggal);
        $filter = (string) $request->query('status', '');
        $cari = trim((string) $request->query('q', ''));
        $rows = collect($hari['rows'])
            ->when($filter !== '', fn ($r) => $r->filter(fn ($x) => $filter === 'hadir' ? in_array($x['kode'], ['hadir', 'terlambat'], true) : $x['kode'] === $filter))
            ->when($cari !== '', fn ($r) => $r->filter(fn ($x) => str_contains(mb_strtolower($x['user']->name . ' ' . $x['user']->department), mb_strtolower($cari))));

        return view('pages.hr.attendance-daily', ['hari' => $hari, 'rows' => $rows, 'filter' => $filter, 'cari' => $cari]);
    }

    public function dailyExport(Request $request)
    {
        $c = $request->user()->company;
        $tanggal = $this->tanggal($request->query('tanggal'));
        $hari = $this->laporan->hari($c, $tanggal);

        return \App\Support\Pdf\PdfTabel::unduh('absensi-' . $tanggal->toDateString(), 'Absensi ' . $tanggal->format('d-m-Y'),
            ['Nama', 'Jabatan', 'Departemen', 'Status', 'Jam masuk', 'Jam pulang', 'Telat (menit)', 'Pulang cepat (menit)', 'Cara absen', 'Catatan'],
            collect($hari['rows'])->map(fn ($r) => [$r['user']->name, $r['user']->position, $r['user']->department, $r['label'],
                $r['masuk'], $r['pulang'], $r['telat'], $r['pulang_cepat'], $r['cara'], $r['catatan']]));
    }

    public function recap(Request $request)
    {
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));

        return view('pages.hr.attendance-recap', [
            'rekap' => $this->laporan->bulan($request->user()->company, $tahun, $bulan),
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan),
        ]);
    }

    public function recapExport(Request $request)
    {
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $r = $this->laporan->bulan($request->user()->company, $tahun, $bulan);

        return \App\Support\Pdf\PdfTabel::unduh(sprintf('rekap-absensi-%04d-%02d', $tahun, $bulan), sprintf('Rekap %02d-%04d', $bulan, $tahun),
            ['Nama', 'Jabatan', 'Departemen', 'Hadir (hari)', 'Tepat waktu', 'Terlambat (kali)', 'Total telat (menit)', 'Pulang cepat (kali)',
                'Total pulang cepat (menit)', 'Izin (hari)', 'Cuti (hari)', 'Tanpa keterangan (hari)', 'Lembur disetujui (menit)', 'Absen lewat scan'],
            collect($r['rows'])->map(fn ($x) => [$x['user']->name, $x['user']->position, $x['user']->department, $x['hadir'], $x['tepat'], $x['terlambat'],
                $x['menit_telat'], $x['pulang_cepat'], $x['menit_pulang_cepat'], $x['izin'], $x['cuti'], $x['tanpa_keterangan'], $x['menit_lembur'], $x['lewat_scan']]));
    }

    /** PDF rekap memakai pembuat PDF yang sama dengan aplikasi HP. */
    public function recapPdf(Request $request)
    {
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $request->merge(['month' => $bulan, 'year' => $tahun]);
        $hasil = ApiBridge::unduh(fn () => app()->call([app(HrCompanyAttendanceController::class), 'exportAllPdf']));

        return is_array($hasil) ? back()->with('error', ApiBridge::pesan($hasil, 'PDF gagal dibuat.')) : $hasil;
    }

    public function employee(Request $request, int $user)
    {
        $c = $request->user()->company;
        $u = User::where('company_id', $c->id)->where('role', 'employee')->findOrFail($user);
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $rekap = collect($this->laporan->bulan($c, $tahun, $bulan)['rows'])->first(fn ($r) => (int) $r['user']->id === (int) $u->id);

        return view('pages.hr.attendance-employee', [
            'karyawan' => $u,
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan),
            'rekap' => $rekap,
            'hari' => $this->laporan->karyawanBulan($c, $u, $tahun, $bulan),
        ]);
    }

    public function employeePdf(Request $request, int $user)
    {
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $request->merge(['month' => $bulan, 'year' => $tahun]);
        $hasil = ApiBridge::unduh(fn () => app()->call([app(HrCompanyAttendanceController::class), 'exportEmployeePdf'], ['id' => $user]));

        return is_array($hasil) ? back()->with('error', ApiBridge::pesan($hasil, 'PDF gagal dibuat.')) : $hasil;
    }

    private function tanggal(?string $s): Carbon
    {
        try {
            $t = $s ? Carbon::createFromFormat('Y-m-d', $s)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            $t = Carbon::today();
        }

        return $t->gt(Carbon::today()) ? Carbon::today() : $t;
    }

    /** @return array{0: int, 1: int} */
    private function bulan(?string $s): array
    {
        if ($s && preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2020 && (int) $m[1] <= 2099) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [(int) Carbon::today()->year, (int) Carbon::today()->month];
    }
}
