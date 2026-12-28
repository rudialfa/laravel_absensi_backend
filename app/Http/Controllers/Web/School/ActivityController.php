<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolActivityController as ApiKegiatan;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\ActivityAttendance;
use App\Models\School\ActivityMember;
use App\Models\School\ActivitySchedule;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\ActivityService;
use App\Services\School\ReportService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * W7b: kegiatan sekolah di web admin - ekskul, ibadah, upacara, kajian, les.
 * Daftar & tambah kegiatan, detail (ubah, jadwal berulang, anggota lewat NIS / satu kelas, kelas peserta, alat RFID mode kegiatan),
 * kehadiran per sesi (isi / koreksi status), rekap kehadiran + Excel.
 * Simpanan lewat API sekolah yang sama dengan aplikasi HP (SchoolActivityController) dan ActivityService.
 */
class ActivityController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const KATEGORI = ['ekskul' => 'Ekskul', 'ibadah' => 'Ibadah', 'upacara' => 'Upacara', 'kajian' => 'Kajian', 'les' => 'Les', 'lainnya' => 'Lainnya'];

    public const CAKUPAN = ['anggota' => 'Anggota terdaftar', 'unit' => 'Semua siswa unit', 'kelas' => 'Kelas tertentu'];

    public const STATUS = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'];

    public function index(Request $request)
    {
        $kategori = array_key_exists((string) $request->query('kategori'), self::KATEGORI) ? (string) $request->query('kategori') : '';
        $rows = SchoolActivity::with(['schedules', 'supervisor:id,name', 'unit:id,name'])
            ->withCount(['members as anggota_count' => fn ($q) => $q->whereNull('left_at')])
            ->when($kategori, fn ($q) => $q->where('category', $kategori))
            ->orderByDesc('is_active')->orderBy('name')->get();

        return view('pages.school.activities.index', [
            'rows' => $rows, 'kategori' => $kategori, 'units' => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'pembina' => $this->daftarPegawai(), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $this->rapikanIsian($request);
        $h = $this->api($request, ApiKegiatan::class, 'store');

        return $this->selesai($h, isset($h['body']['data']['id']) ? route('school.web.activities.show', $h['body']['data']['id']) : route('school.web.activities.index'));
    }

    public function show(Request $request, int $id)
    {
        $k = SchoolActivity::with(['schedules', 'supervisor:id,name', 'unit:id,name'])->findOrFail($id);
        $anggota = ActivityMember::where('school_activity_id', $k->id)->whereNull('left_at')
            ->with(['student:id,nis,name,current_class_id,status', 'student.currentClass:id,name'])->get()->sortBy(fn ($m) => $m->student?->name)->values();
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return view('pages.school.activities.show', [
            'k' => $k, 'anggota' => $anggota,
            'kelas' => $k->classes()->orderBy('school_classes.name')->get(['school_classes.id', 'school_classes.name']),
            'alat' => $k->devices()->orderBy('school_devices.name')->get(['school_devices.id', 'school_devices.name', 'school_devices.code']),
            'semuaKelas' => $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name']) : collect(),
            'alatKegiatan' => SchoolDevice::where('mode', 'kegiatan')->orderBy('name')->get(['id', 'name', 'code']),
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']), 'pembina' => $this->daftarPegawai(),
            'ubah' => $this->bolehUbah($request), 'hariIni' => $this->hariIni(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        SchoolActivity::findOrFail($id);
        $this->rapikanIsian($request, true);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'update', ['id' => $id]), route('school.web.activities.show', $id));
    }

    // ---------------------------------------------------------------- jadwal

    public function storeSchedule(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        SchoolActivity::findOrFail($id);
        if (! $request->filled('day_of_week')) {
            $request->request->remove('day_of_week');
        }

        return $this->selesai($this->api($request, ApiKegiatan::class, 'storeSchedule', ['id' => $id]), route('school.web.activities.show', $id));
    }

    public function destroySchedule(Request $request, int $scheduleId)
    {
        $this->hanyaAdmin($request);
        $j = ActivitySchedule::findOrFail($scheduleId);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'destroySchedule', ['scheduleId' => $scheduleId]), route('school.web.activities.show', $j->school_activity_id));
    }

    // ---------------------------------------------------------------- anggota

    public function storeMembers(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        SchoolActivity::findOrFail($id);
        $tujuan = route('school.web.activities.show', $id);

        if ($request->filled('class_id')) {
            $kelas = SchoolClass::findOrFail((int) $request->input('class_id'));
            $ids = Student::where('current_class_id', $kelas->id)->where('status', 'aktif')->pluck('id')->all();
            if (! $ids) {
                return redirect($tujuan)->with('error', "Tidak ada siswa aktif di kelas {$kelas->name}.");
            }
        } else {
            $nis = collect(preg_split('/[\s,;]+/', (string) $request->input('nis_list'), -1, PREG_SPLIT_NO_EMPTY))->unique()->values();
            if ($nis->isEmpty()) {
                return redirect($tujuan)->with('error', 'Isi minimal satu NIS atau pilih satu kelas.');
            }
            $ketemu = Student::whereIn('nis', $nis)->pluck('id', 'nis');
            $hilang = $nis->reject(fn ($n) => $ketemu->has($n));
            if ($hilang->isNotEmpty()) {
                return redirect($tujuan)->with('error', 'NIS tidak ditemukan di sekolah ini: ' . $hilang->implode(', ') . '.');
            }
            $ids = $ketemu->values()->all();
        }
        $request->request->remove('class_id');
        $request->request->remove('nis_list');
        $request->merge(['student_ids' => array_map('intval', $ids)]);
        if (! $request->filled('joined_at')) {
            $request->request->remove('joined_at');
        }

        return $this->selesai($this->api($request, ApiKegiatan::class, 'addMembers', ['id' => $id]), $tujuan);
    }

    public function destroyMember(Request $request, int $id, int $studentId)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'removeMember', ['id' => $id, 'studentId' => $studentId]), route('school.web.activities.show', $id));
    }

    // ---------------------------------------------------------------- kelas & alat

    public function storeClass(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'attachClass', ['id' => $id]), route('school.web.activities.show', $id));
    }

    public function destroyClass(Request $request, int $id, int $classId)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'detachClass', ['id' => $id, 'classId' => $classId]), route('school.web.activities.show', $id));
    }

    public function storeDevice(Request $request, int $id)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'attachDevice', ['id' => $id]), route('school.web.activities.show', $id));
    }

    public function destroyDevice(Request $request, int $id, int $deviceId)
    {
        $this->hanyaAdmin($request);

        return $this->selesai($this->api($request, ApiKegiatan::class, 'detachDevice', ['id' => $id, 'deviceId' => $deviceId]), route('school.web.activities.show', $id));
    }

    // ---------------------------------------------------------------- kehadiran per sesi

    public function attendance(Request $request, int $id)
    {
        $k = SchoolActivity::with('schedules')->findOrFail($id);
        $tanggal = $this->tanggalDari($request, 'tanggal');
        [$sesi, $j] = $this->sesiPada($k, $tanggal, $request->query('jadwal'));
        $peserta = collect();
        $hadir = collect();
        if ($j) {
            $peserta = app(ActivityService::class)->participants($k, $tanggal)->with('currentClass:id,name')->orderBy('name')->get(['id', 'nis', 'name', 'current_class_id']);
            $hadir = ActivityAttendance::where('activity_schedule_id', $j->id)->whereDate('date', $tanggal)->get()->keyBy('student_id');
        }

        return view('pages.school.activities.attendance', [
            'k' => $k, 'tanggal' => $tanggal, 'sesi' => $sesi, 'j' => $j, 'peserta' => $peserta, 'hadir' => $hadir,
            'tz' => $this->zonaSekolah(), 'hariIni' => $this->hariIni(), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function saveAttendance(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $k = SchoolActivity::findOrFail($id);
        $data = $request->validate([
            'tanggal'   => 'required|date_format:Y-m-d',
            'jadwal'    => 'required|integer',
            'status'    => 'sometimes|array',
            'status.*'  => 'nullable|in:' . implode(',', array_keys(self::STATUS)),
            'catatan'   => 'sometimes|array',
            'catatan.*' => 'nullable|string|max:255',
        ]);
        $j = ActivitySchedule::where('school_activity_id', $k->id)->findOrFail((int) $data['jadwal']);
        $kembali = route('school.web.activities.attendance', ['id' => $k->id, 'tanggal' => $data['tanggal'], 'jadwal' => $j->id]);
        if ($data['tanggal'] > $this->hariIni()) {
            return redirect($kembali)->with('error', 'Kehadiran tanggal yang akan datang belum bisa diisi.');
        }
        $boleh = app(ActivityService::class)->participants($k, $data['tanggal'])->pluck('id')->map(fn ($v) => (int) $v)->flip();
        $lama = ActivityAttendance::where('activity_schedule_id', $j->id)->whereDate('date', $data['tanggal'])->get()->keyBy('student_id');
        $ubahan = 0;
        try {
            DB::transaction(function () use ($data, $j, $boleh, $lama, $request, &$ubahan) {
                foreach ((array) ($data['status'] ?? []) as $sid => $st) {
                    $sid = (int) $sid;
                    $catatan = isset($data['catatan'][$sid]) && trim((string) $data['catatan'][$sid]) !== '' ? trim((string) $data['catatan'][$sid]) : null;
                    if (! $st || ! $boleh->has($sid)) {
                        continue;
                    }
                    $a = $lama->get($sid);
                    if ($a && $a->status === $st && $a->notes === $catatan) {
                        continue;
                    }
                    app(ActivityService::class)->setStatus($j, Student::findOrFail($sid), $data['tanggal'], $st, $catatan, $request->user());
                    $ubahan++;
                }
            });
        } catch (DomainException|InvalidArgumentException $e) {
            return redirect($kembali)->with('error', $e->getMessage());
        }

        return redirect($kembali)->with('success', $ubahan ? "{$ubahan} kehadiran disimpan." : 'Tidak ada perubahan.');
    }

    // ---------------------------------------------------------------- rekap

    public function recap(Request $request)
    {
        [$dari, $sampai, $k, $rows] = $this->dataRekap($request);

        return view('pages.school.activities.recap', [
            'dari' => $dari, 'sampai' => $sampai, 'k' => $k, 'rows' => $rows,
            'semua' => SchoolActivity::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function recapExport(Request $request)
    {
        [$dari, $sampai, $k, $rows] = $this->dataRekap($request);
        $rows = array_map(fn ($r) => array_filter($r, fn ($x) => ! str_starts_with((string) $x, '_'), ARRAY_FILTER_USE_KEY), $rows);

        return \App\Support\Pdf\PdfTabel::unduh("rekap_kegiatan_{$dari}_{$sampai}", 'Rekap kegiatan',
            $rows ? array_map(fn ($x) => str_replace('_', ' ', $x), array_keys($rows[0])) : ['keterangan'],
            $rows ? array_map('array_values', $rows) : [['Tidak ada data pada rentang ini']]);
    }

    private function dataRekap(Request $request): array
    {
        [$dari, $sampai] = $this->rentangDari($request);
        if ((int) Carbon::parse($dari)->diffInDays(Carbon::parse($sampai), true) > 365) {
            $dari = Carbon::parse($sampai)->subDays(365)->toDateString();
        }
        $k = $request->filled('kegiatan') ? SchoolActivity::findOrFail((int) $request->query('kegiatan')) : null;

        return [$dari, $sampai, $k, app(ReportService::class)->activityRecap((int) SchoolContext::id(), $dari, $sampai, $k?->id)];
    }

    // ---------------------------------------------------------------- pembantu

    /** Jadwal kegiatan yang berlaku pada tanggal itu; $pilih = id jadwal (bila ada beberapa sesi sehari). @return array{0: \Illuminate\Support\Collection, 1: ?ActivitySchedule} */
    private function sesiPada(SchoolActivity $k, string $tanggal, mixed $pilih): array
    {
        $dow = Carbon::parse($tanggal)->dayOfWeekIso;
        $sesi = $k->schedules->filter(fn ($j) => $j->day_of_week === null || (int) $j->day_of_week === $dow)->sortBy('start_time')->values();
        $j = $pilih ? $sesi->firstWhere('id', (int) $pilih) : $sesi->first();

        return [$sesi, $j];
    }

    private function rapikanIsian(Request $request, bool $ubah = false): void
    {
        foreach (['school_unit_id', 'supervisor_user_id'] as $k) {
            if (! $request->filled($k)) {
                $ubah ? $request->merge([$k => null]) : $request->request->remove($k);
            }
        }
        foreach (['open_before_minutes', 'late_after_minutes'] as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }
        $request->merge(['is_mandatory' => $request->boolean('is_mandatory'), 'skip_holidays' => $request->boolean('skip_holidays')]);
        if ($ubah) {
            $request->merge(['is_active' => $request->boolean('is_active')]);
        }
    }

    private function daftarPegawai()
    {
        return User::where('company_id', SchoolContext::id())->whereIn('role', SchoolStaff::ROLES)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']);
    }
}
