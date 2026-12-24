<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolRfidController as ApiKartu;
use App\Http\Controllers\Api\School\SchoolStaffController as ApiPegawai;
use App\Http\Controllers\Api\School\SchoolWorkScheduleController as ApiJadwalKerja;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\ClassSchedule;
use App\Models\School\Dormitory;
use App\Models\School\RfidCard;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffSchedule;
use App\Models\User;
use App\Support\School\Biodata;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * W8a: data guru & staf di web admin sekolah - daftar & cari, tambah (akun login + password awal tampil sekali),
 * ubah biodata & peran, nonaktifkan / aktifkan (sesi login dicabut), reset password (tampil sekali),
 * kartu RFID pegawai, jadwal kerja per hari, Excel.
 * Simpanan lewat API sekolah yang sama dengan aplikasi HP (SchoolStaffController, SchoolRfidController, SchoolWorkScheduleController).
 */
class StaffController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const PERAN = ['admin' => 'Admin sekolah', 'kepsek' => 'Kepala sekolah', 'guru' => 'Guru', 'staf' => 'Staf / TU', 'musyrif' => 'Musyrif / pengasuh'];

    public const STATUS_PEG = ['PNS', 'PPPK', 'GTY', 'GTT', 'PTY', 'PTT', 'Honorer', 'Kontrak'];

    private const KOLOM = ['phone', 'school_unit_id', 'nip', 'nuptk', 'gender', 'birth_place', 'birth_date', 'religion', 'education_level',
        'position', 'employment_status', 'joined_at'];

    public function index(Request $request)
    {
        $rows = $this->cari($request)->paginate(30)->withQueryString();
        $ids = $rows->getCollection()->pluck('id');

        return view('pages.school.staff.index', [
            'rows'  => $rows,
            'staf'  => SchoolStaff::with('unit:id,name')->whereIn('user_id', $ids)->get()->keyBy('user_id'),
            'kartu' => RfidCard::where('cardable_type', (new User())->getMorphClass())->whereIn('cardable_id', $ids)->whereNotNull('active_uid')->pluck('uid', 'cardable_id'),
            'hitung' => User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)
                ->selectRaw('role, COUNT(*) as n')->groupBy('role')->pluck('n', 'role'),
            'ubah'  => $this->bolehUbah($request),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->cari($request)->get();
        $staf = SchoolStaff::with('unit:id,name')->whereIn('user_id', $rows->pluck('id'))->get()->keyBy('user_id');
        $kartu = RfidCard::where('cardable_type', (new User())->getMorphClass())->whereIn('cardable_id', $rows->pluck('id'))->whereNotNull('active_uid')->pluck('uid', 'cardable_id');

        return \App\Support\Pdf\PdfTabel::unduh('guru_staf_' . now()->format('Ymd'), 'Guru & staf',
            ['Nama', 'Email', 'No. HP', 'Peran', 'NIP', 'NUPTK', 'Jabatan', 'Status kepegawaian', 'Unit', 'Mulai bertugas', 'UID kartu', 'Aktif'],
            $rows->map(function (User $u) use ($staf, $kartu) {
                $s = $staf->get($u->id);

                return [$u->name, $u->email, (string) $u->phone, self::PERAN[$u->role] ?? $u->role, (string) $s?->nip, (string) $s?->nuptk, (string) $s?->position,
                    (string) $s?->employment_status, (string) $s?->unit?->name, $s?->joined_at?->format('d/m/Y') ?? '', (string) ($kartu[$u->id] ?? ''), $u->is_active ? 'ya' : 'tidak'];
            })->all());
    }

    public function create(Request $request)
    {
        $this->hanyaAdmin($request);

        return view('pages.school.staff.form', ['u' => null, 's' => null, 'units' => SchoolUnit::orderBy('id')->get(['id', 'name'])]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        foreach (array_merge(self::KOLOM, ['nik']) as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }
        $h = $this->api($request, ApiPegawai::class, 'store');
        if (! $h['ok']) {
            return $this->selesai($h, route('school.web.staff.index'));
        }
        $d = $h['body']['data'];

        return redirect()->route('school.web.staff.show', $d['user_id'])
            ->with('success', $this->pesanApi($h, 'Pegawai ditambahkan.'))
            ->with('sandi_sekali', ['judul' => 'Password awal', 'email' => $d['email'], 'sandi' => $d['initial_password']]);
    }

    public function show(Request $request, int $id)
    {
        $u = $this->pegawai($id);
        $s = SchoolStaff::with('unit:id,name')->where('user_id', $u->id)->first();
        $hariIni = $this->hariIni();
        $bulan = Carbon::parse($hariIni)->startOfMonth();
        $absen = StaffAttendance::where('user_id', $u->id)->whereBetween('date', [$bulan->toDateString(), $hariIni])->get();

        return view('pages.school.staff.show', [
            'u' => $u, 's' => $s,
            'kartu' => RfidCard::where('cardable_type', $u->getMorphClass())->where('cardable_id', $u->id)->orderByDesc('id')->get(),
            'jadwalKerja' => StaffSchedule::where('user_id', $u->id)->get()->keyBy('day_of_week'),
            'rekap' => $absen->countBy('status'), 'telat' => (int) $absen->sum('late_minutes'), 'bulan' => $bulan,
            'perwalian' => SchoolClass::where('homeroom_user_id', $u->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'jamMengajar' => ClassSchedule::where('teacher_user_id', $u->id)->where('is_active', true)
                ->whereHas('semester', fn ($q) => $q->whereDate('start_date', '<=', $hariIni)->whereDate('end_date', '>=', $hariIni))->count(),
            'kegiatan' => SchoolActivity::where('supervisor_user_id', $u->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'asrama' => Dormitory::where('supervisor_user_id', $u->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'sandi' => session('sandi_sekali'), 'diriSendiri' => (int) $request->user()->id === (int) $u->id,
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $u = $this->pegawai($id);

        return view('pages.school.staff.form', [
            'u' => $u, 's' => SchoolStaff::where('user_id', $u->id)->first(), 'units' => SchoolUnit::orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $this->pegawai($id);
        if (! $request->filled('nik')) {
            $request->request->remove('nik'); // kosong = NIK tidak diubah
        }
        foreach (self::KOLOM as $k) {
            if (! $request->filled($k)) {
                $request->merge([$k => null]);
            }
        }

        return $this->selesai($this->api($request, ApiPegawai::class, 'update', ['userId' => $id]), route('school.web.staff.show', $id));
    }

    public function deactivate(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPegawai::class, 'deactivate', ['userId' => $id]), route('school.web.staff.show', $id));
    }

    public function activate(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiPegawai::class, 'activate', ['userId' => $id]), route('school.web.staff.show', $id));
    }

    public function resetPassword(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $u = $this->pegawai($id);
        if ((int) $request->user()->id === (int) $u->id) {
            return back()->with('error', 'Untuk akun Anda sendiri, ganti password lewat menu profil.');
        }
        $h = $this->api($request, ApiPegawai::class, 'resetPassword', ['userId' => $id]);
        if (! $h['ok']) {
            return $this->selesai($h, route('school.web.staff.show', $id));
        }

        return redirect()->route('school.web.staff.show', $id)->with('success', $this->pesanApi($h, 'Password baru dibuat.'))
            ->with('sandi_sekali', ['judul' => 'Password baru', 'email' => $u->email, 'sandi' => $h['body']['data']['new_password']]);
    }

    public function card(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $this->pegawai($id);

        return $this->selesai($this->api($request, ApiKartu::class, 'assignStaff', ['userId' => $id]), route('school.web.staff.show', $id));
    }

    /** Form 7 baris hari; baris yang dicentang "masuk" disimpan. Tidak ada yang dicentang = kembali ke jam bawaan unit. */
    public function schedule(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $this->pegawai($id);
        $hari = [];
        foreach ((array) $request->input('hari', []) as $n => $isi) {
            if (! is_array($isi) || empty($isi['masuk']) || ! ctype_digit((string) $n)) {
                continue;
            }
            $baris = ['day_of_week' => (int) $n];
            foreach (StaffSchedule::JAM as $k) {
                $v = trim((string) ($isi[$k] ?? ''));
                $baris[$k] = $v === '' ? null : substr($v, 0, 5);
            }
            $hari[] = $baris;
        }
        $request->request->remove('hari');
        $request->merge(['days' => $hari]);

        return $this->selesai($this->api($request, ApiJadwalKerja::class, 'update', ['userId' => $id]), route('school.web.staff.show', $id) . '#jadwal-kerja');
    }

    // ---------------------------------------------------------------- pembantu

    private function pegawai(int $id): User
    {
        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->findOrFail($id);
    }

    private function cari(Request $request)
    {
        $peran = (string) $request->query('peran', '');
        $status = (string) $request->query('status', 'aktif');
        $q = trim((string) $request->query('q', ''));

        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)
            ->when(array_key_exists($peran, self::PERAN), fn ($w) => $w->where('role', $peran))
            ->when($status === 'aktif', fn ($w) => $w->where('is_active', true))
            ->when($status === 'nonaktif', fn ($w) => $w->where('is_active', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")
                ->orWhereIn('id', SchoolStaff::where(fn ($s) => $s->where('nip', $q)->orWhere('nuptk', $q))->select('user_id'))))
            ->orderBy('name');
    }

    public static function agama(): array
    {
        return Biodata::AGAMA;
    }

    public static function pendidikan(): array
    {
        return Biodata::PENDIDIKAN;
    }
}
