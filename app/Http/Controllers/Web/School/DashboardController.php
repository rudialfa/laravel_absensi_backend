<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\RfidCard;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\ReportService;
use App\Services\School\SchoolQuota;
use App\Support\SchoolContext;
use Illuminate\Http\Request;

/**
 * W5: dashboard admin & kepala sekolah (/sekolah): absensi siswa hari ini (ringkas + per kelas),
 * absensi guru & staf hari ini, alat RFID online, dan pengingat data yang belum lengkap.
 * Dipanggil dari TenantHomeController::school (route /sekolah tidak memakai SchoolWeb, jadi konteks diisi di sini).
 */
class DashboardController extends Controller
{
    use TanggalSekolah;

    public function index(Request $request)
    {
        $cid = (int) $request->user()->company_id;

        return SchoolContext::run($cid, fn () => $this->isi($request, $cid));
    }

    private function isi(Request $request, int $cid)
    {
        $tgl = $this->hariIni();
        $siswa = app(ReportService::class)->dailyReport($cid, $tgl);
        $ringkas = array_count_values(array_column($siswa, 'status'));

        $perKelas = [];
        foreach ($siswa as $b) {
            $k = $b['kelas'] !== '' ? $b['kelas'] : '(tanpa kelas)';
            $perKelas[$k] ??= ['jumlah' => 0, 'masuk' => 0, 'izin' => 0, 'alpa' => 0, 'belum' => 0];
            $perKelas[$k]['jumlah']++;
            match ($b['status']) {
                'hadir', 'terlambat' => $perKelas[$k]['masuk']++,
                'izin', 'sakit' => $perKelas[$k]['izin']++,
                'alpa' => $perKelas[$k]['alpa']++,
                'belum_tercatat' => $perKelas[$k]['belum']++,
                default => null,
            };
        }
        ksort($perKelas, SORT_NATURAL);

        $pegawaiAktif = User::where('company_id', $cid)->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->count();
        $pegawai = StaffAttendance::where('date', $tgl)->get()->countBy('status')->all();
        $alat = SchoolDevice::where('is_active', true)->get();
        $unit = SchoolUnit::orderBy('id')->first();
        $kuota = app(SchoolQuota::class);

        return view('pages.school.dashboard.index', [
            'tgl' => $tgl, 'ringkas' => $ringkas, 'jumlahSiswa' => count($siswa), 'perKelas' => $perKelas,
            'pegawaiAktif' => $pegawaiAktif, 'pegawai' => $pegawai,
            'alatOnline' => $alat->filter->isOnline()->count(), 'alatTotal' => $alat->count(), 'alatMati' => $alat->reject->isOnline()->values(),
            'unit' => $unit,
            'tanpaKelas' => Student::where('status', 'aktif')->whereNull('current_class_id')->count(),
            'tanpaKartu' => Student::where('status', 'aktif')->whereDoesntHave('activeCard')->count(),
            'kartuPegawai' => RfidCard::whereNotNull('active_uid')->where('cardable_type', (new User())->getMorphClass())->count(),
            'kuota' => ['aktif' => $kuota->jumlahSiswaAktif($cid), 'batas' => $kuota->batasSiswa($cid)],
            'ubah' => $request->user()->role === 'admin',
        ]);
    }
}
