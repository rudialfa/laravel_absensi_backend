<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolDormController as ApiAsrama;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\BoardingLeave;
use App\Models\School\DormMovement;
use App\Models\School\DormResident;
use App\Models\School\DormRoom;
use App\Models\School\Dormitory;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\BoardingService;
use App\Services\School\ReportService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * W7b: asrama di web admin sekolah - daftar asrama & kamar (keterisian), tambah / ubah asrama & kamar,
 * penghuni (tempatkan lewat NIS, pindah kamar, keluar asrama), santri yang sedang di luar + catat keluar/masuk manual,
 * riwayat keluar-masuk, rekap asrama + Excel.
 * Simpanan lewat API sekolah (SchoolDormController) dan BoardingService yang sama dengan aplikasi HP & alat RFID asrama.
 * Izin keluar / pulang asrama ada di menu Izin (W6).
 */
class BoardingController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const JENIS = ['' => 'Campur', 'L' => 'Putra', 'P' => 'Putri'];

    public function index(Request $request)
    {
        $asrama = Dormitory::with(['rooms' => fn ($q) => $q->orderBy('name'), 'supervisor:id,name', 'unit:id,name'])->orderByDesc('is_active')->orderBy('name')->get();
        $terisi = DormResident::whereNull('end_date')->selectRaw('dorm_room_id, dormitory_id, COUNT(*) as n')->groupBy('dorm_room_id', 'dormitory_id')->get();
        $diLuar = app(BoardingService::class)->outsideNow((int) SchoolContext::id());

        return view('pages.school.boarding.index', [
            'asrama' => $asrama,
            'penghuni' => $terisi->groupBy('dormitory_id')->map(fn ($g) => (int) $g->sum('n')),
            'diLuar' => $diLuar->countBy('dormitory_id'), 'jumlahDiLuar' => $diLuar->count(),
            'menunggu' => BoardingLeave::where('status', 'menunggu')->count(),
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']), 'pengasuh' => $this->daftarPegawai(),
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $this->rapikanIsian($request);
        $h = $this->api($request, ApiAsrama::class, 'store');

        return $this->selesai($h, isset($h['body']['data']['id']) ? route('school.web.boarding.show', $h['body']['data']['id']) : route('school.web.boarding.index'));
    }

    public function show(Request $request, int $id)
    {
        $d = Dormitory::with(['rooms' => fn ($q) => $q->orderBy('name'), 'supervisor:id,name', 'unit:id,name'])->findOrFail($id);
        $penghuni = DormResident::where('dormitory_id', $d->id)->whereNull('end_date')
            ->with(['student:id,nis,name,gender,current_class_id,status', 'student.currentClass:id,name', 'room:id,name'])->get()
            ->sortBy(fn ($r) => [$r->room?->name ?? 'zzz', $r->student?->name])->values();
        $diLuar = app(BoardingService::class)->outsideNow((int) SchoolContext::id(), $d->id)->pluck('student_id')->map(fn ($v) => (int) $v)->flip();

        return view('pages.school.boarding.show', [
            'd' => $d, 'penghuni' => $penghuni, 'diLuar' => $diLuar,
            'terisi' => $penghuni->countBy('dorm_room_id'),
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']), 'pengasuh' => $this->daftarPegawai(),
            'hariIni' => $this->hariIni(), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        Dormitory::findOrFail($id);
        $this->rapikanIsian($request, true);

        return $this->selesai($this->api($request, ApiAsrama::class, 'update', ['id' => $id]), route('school.web.boarding.show', $id));
    }

    // ---------------------------------------------------------------- kamar

    public function storeRoom(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        if (! $request->filled('capacity')) {
            $request->request->remove('capacity');
        }

        return $this->selesai($this->api($request, ApiAsrama::class, 'storeRoom', ['id' => $id]), route('school.web.boarding.show', $id));
    }

    public function updateRoom(Request $request, int $roomId)
    {
        $this->hanyaAdmin($request);
        $k = DormRoom::findOrFail($roomId);
        $request->merge(['is_active' => $request->boolean('is_active')]);
        if (! $request->filled('capacity')) {
            $request->merge(['capacity' => null]);
        }

        return $this->selesai($this->api($request, ApiAsrama::class, 'updateRoom', ['roomId' => $roomId]), route('school.web.boarding.show', $k->dormitory_id));
    }

    // ---------------------------------------------------------------- penghuni

    /** Tempatkan santri (lewat NIS) atau pindahkan penghuni (lewat student_id) ke asrama & kamar ini. */
    public function storeResident(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $d = Dormitory::findOrFail($id);
        $tujuan = route('school.web.boarding.show', $d->id);
        if ($request->filled('student_id')) {
            $siswa = Student::findOrFail((int) $request->input('student_id'));
        } else {
            $nis = trim((string) $request->input('nis'));
            $siswa = $nis !== '' ? Student::where('nis', $nis)->first() : null;
            if (! $siswa) {
                return back()->withInput()->with('error', $nis === '' ? 'Isi NIS santri.' : "Santri dengan NIS {$nis} tidak ditemukan di sekolah ini.");
            }
        }
        $request->merge(['dormitory_id' => $d->id]);
        foreach (['room_id', 'date', 'notes'] as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }

        return $this->selesai($this->api($request, ApiAsrama::class, 'assign', ['studentId' => $siswa->id]), $tujuan);
    }

    public function releaseResident(Request $request, int $studentId)
    {
        $this->hanyaAdmin($request);
        $r = DormResident::where('student_id', $studentId)->whereNull('end_date')->firstOrFail();
        if (! $request->filled('date')) {
            $request->request->remove('date');
        }

        return $this->selesai($this->api($request, ApiAsrama::class, 'release', ['studentId' => $studentId]), route('school.web.boarding.show', $r->dormitory_id));
    }

    // ---------------------------------------------------------------- keluar / masuk

    public function outside(Request $request)
    {
        $asramaId = $request->filled('asrama') ? Dormitory::findOrFail((int) $request->query('asrama'))->id : null;
        $diLuar = app(BoardingService::class)->outsideNow((int) SchoolContext::id(), $asramaId)->load(['dormitory:id,name', 'student.currentClass:id,name']);
        $riwayat = DormMovement::with(['student:id,nis,name', 'dormitory:id,name', 'recorder:id,name', 'leave:id,type'])
            ->when($asramaId, fn ($q) => $q->where('dormitory_id', $asramaId))
            ->orderByDesc('moved_at')->orderByDesc('id')->limit(100)->get();

        return view('pages.school.boarding.outside', [
            'diLuar' => $diLuar, 'riwayat' => $riwayat, 'asramaId' => $asramaId,
            'semua' => Dormitory::orderBy('name')->get(['id', 'name']), 'tz' => $this->zonaSekolah(),
            'sekarang' => Carbon::now($this->zonaSekolah())->format('Y-m-d\TH:i'), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function storeMovement(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'nis'     => 'required|string|max:30',
            'arah'    => 'required|in:keluar,masuk',
            'jam'     => 'nullable|string|max:20',
            'catatan' => 'nullable|string|max:255',
        ]);
        $siswa = Student::where('nis', trim($data['nis']))->first();
        if (! $siswa) {
            return back()->withInput()->with('error', "Santri dengan NIS {$data['nis']} tidak ditemukan di sekolah ini.");
        }
        $jam = null;
        if (! empty($data['jam'])) {
            try {
                $jam = Carbon::parse(str_replace('T', ' ', $data['jam']))->format('Y-m-d H:i');
            } catch (\Throwable) {
                return back()->withInput()->with('error', 'Format jam tidak valid.');
            }
        }
        try {
            $r = app(BoardingService::class)->recordManual($request->user(), $siswa, $data['arah'], $jam, $data['catatan'] ?? null);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with($r['code'] === 'KELUAR_TANPA_IZIN' || $r['code'] === 'KEMBALI_TERLAMBAT' ? 'error' : 'success', "{$siswa->name}: {$r['message']}.");
    }

    // ---------------------------------------------------------------- rekap

    public function recap(Request $request)
    {
        [$dari, $sampai, $d, $rows] = $this->dataRekap($request);

        return view('pages.school.boarding.recap', [
            'dari' => $dari, 'sampai' => $sampai, 'd' => $d, 'rows' => $rows, 'semua' => Dormitory::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function recapExport(Request $request)
    {
        [$dari, $sampai, $d, $rows] = $this->dataRekap($request);
        $rows = array_map(fn ($r) => array_filter($r, fn ($x) => ! str_starts_with((string) $x, '_'), ARRAY_FILTER_USE_KEY), $rows);

        return \App\Support\Pdf\PdfTabel::unduh("rekap_asrama_{$dari}_{$sampai}", 'Rekap asrama',
            $rows ? array_map(fn ($x) => str_replace('_', ' ', $x), array_keys($rows[0])) : ['keterangan'],
            $rows ? array_map('array_values', $rows) : [['Tidak ada data pada rentang ini']]);
    }

    private function dataRekap(Request $request): array
    {
        [$dari, $sampai] = $this->rentangDari($request);
        if ((int) Carbon::parse($dari)->diffInDays(Carbon::parse($sampai), true) > 365) {
            $dari = Carbon::parse($sampai)->subDays(365)->toDateString();
        }
        $d = $request->filled('asrama') ? Dormitory::findOrFail((int) $request->query('asrama')) : null;

        return [$dari, $sampai, $d, app(ReportService::class)->dormRecap((int) SchoolContext::id(), $dari, $sampai, $d?->id)];
    }

    // ---------------------------------------------------------------- pembantu

    private function rapikanIsian(Request $request, bool $ubah = false): void
    {
        foreach (['school_unit_id', 'supervisor_user_id', 'curfew_time', 'gender'] as $k) {
            if (! $request->filled($k)) {
                $ubah ? $request->merge([$k => null]) : $request->request->remove($k);
            }
        }
        if ($ubah) {
            $request->merge(['is_active' => $request->boolean('is_active')]);
        }
    }

    private function daftarPegawai()
    {
        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']);
    }
}
