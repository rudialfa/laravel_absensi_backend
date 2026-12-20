<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolLeaveController as ApiIzin;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\BoardingLeave;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentLeaveRequest;
use Illuminate\Http\Request;

/**
 * W6: izin di web admin sekolah - izin siswa, izin guru & staf, izin keluar / pulang asrama:
 * daftar per status, setujui / tolak (catatan), batalkan (absensi dikembalikan), dan catat izin siswa langsung (otomatis disetujui).
 * Semua keputusan lewat API sekolah (LeaveRequestService / BoardingService): absensi & notifikasi wali/pegawai tetap satu sumber.
 */
class PermissionController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const JENIS = ['siswa' => 'Izin siswa', 'pegawai' => 'Izin guru & staf', 'asrama' => 'Izin asrama'];

    public const STATUS = ['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'];

    private function query(string $jenis)
    {
        return match ($jenis) {
            'pegawai' => StaffLeaveRequest::query()->with(['user:id,name,role', 'decider:id,name']),
            'asrama'  => BoardingLeave::query()->with(['student:id,nis,name', 'dormitory:id,name', 'decider:id,name', 'submitter:id,name']),
            default   => StudentLeaveRequest::query()->with(['student:id,nis,name,current_class_id', 'student.currentClass:id,name', 'decider:id,name', 'submitter:id,name']),
        };
    }

    public function index(Request $request)
    {
        $jenis = array_key_exists($request->query('jenis'), self::JENIS) ? $request->query('jenis') : 'siswa';
        $status = (string) $request->query('status', 'menunggu');
        $q = trim((string) $request->query('q', ''));

        $rows = $this->query($jenis)
            ->when($status !== 'semua', fn ($w) => $w->where('status', $status))
            ->when($q !== '', function ($w) use ($q, $jenis) {
                $jenis === 'pegawai'
                    ? $w->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"))
                    : $w->whereHas('student', fn ($s) => $s->where('name', 'like', "%{$q}%")->orWhere('nis', $q));
            })
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('pages.school.permissions.index', [
            'jenis' => $jenis, 'status' => $status, 'rows' => $rows, 'tz' => $this->zonaSekolah(), 'hariIni' => $this->hariIni(),
            'menunggu' => [
                'siswa'   => StudentLeaveRequest::where('status', 'menunggu')->count(),
                'pegawai' => StaffLeaveRequest::where('status', 'menunggu')->count(),
                'asrama'  => BoardingLeave::where('status', 'menunggu')->count(),
            ],
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    private function kembali(string $jenis): string
    {
        return url()->previous(route('school.web.permissions.index', ['jenis' => $jenis]));
    }

    private function putuskan(Request $request, string $metode, string $jenis, int $id)
    {
        $this->hanyaAdmin($request);
        $request->validate(['approve' => 'required|boolean', 'note' => 'nullable|string|max:255']);

        return $this->selesai($this->api($request, ApiIzin::class, $metode, ['id' => $id]), $this->kembali($jenis));
    }

    private function batalkan(Request $request, string $metode, string $jenis, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiIzin::class, $metode, ['id' => $id]), $this->kembali($jenis));
    }

    public function decideStudent(Request $request, int $id)
    {
        return $this->putuskan($request, 'decideStudent', 'siswa', $id);
    }

    public function cancelStudent(Request $request, int $id)
    {
        return $this->batalkan($request, 'cancelStudent', 'siswa', $id);
    }

    public function decideStaff(Request $request, int $id)
    {
        return $this->putuskan($request, 'decideStaff', 'pegawai', $id);
    }

    public function cancelStaff(Request $request, int $id)
    {
        return $this->batalkan($request, 'cancelStaff', 'pegawai', $id);
    }

    public function decideBoarding(Request $request, int $id)
    {
        return $this->putuskan($request, 'decideBoarding', 'asrama', $id);
    }

    public function cancelBoarding(Request $request, int $id)
    {
        return $this->batalkan($request, 'cancelBoarding', 'asrama', $id);
    }

    /** Catat izin siswa langsung (dari surat / telepon orang tua): otomatis disetujui & mengisi absensi. */
    public function recordStudent(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate(['nis' => 'required|string|max:30']);
        $s = Student::where('nis', trim($data['nis']))->first();
        if (! $s) {
            return back()->withInput()->with('error', "Siswa dengan NIS {$data['nis']} tidak ditemukan.");
        }
        if (! $request->filled('end_date')) {
            $request->merge(['end_date' => $request->input('start_date')]);
        }
        $h = $this->api($request, ApiIzin::class, 'recordStudent', ['studentId' => $s->id]);
        if ($h['ok']) {
            return redirect()->route('school.web.permissions.index', ['jenis' => 'siswa', 'status' => 'disetujui'])->with('success', $this->pesanApi($h, 'Izin dicatat.'));
        }

        return back()->withInput()->with('error', $this->pesanApi($h, 'Izin gagal dicatat.'));
    }
}
