<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\Staff\StaffSelfController as ApiDiri;
use App\Http\Controllers\Api\School\Staff\StaffStudentController as ApiSiswa;
use App\Http\Controllers\Api\School\Staff\StaffTeachingController as ApiMengajar;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Models\School\ClassSchedule;
use App\Models\School\LessonAttendance;
use App\Models\School\SchoolClass;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\StudentLeaveRequest;
use App\Services\School\StaffAppService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * W8b: menu web guru, staf, musyrif ("Tugas Saya") - sama persis dengan aplikasi HP guru (API /api/school/v1/my):
 *   Mengajar  : jadwal mengajar per tanggal, buka pertemuan (juga sebagai guru pengganti), tandai kosong, daftar hadir per jam, jurnal
 *   Wali Kelas: absensi harian kelas perwalian / kelas yang diajar, izin siswa (setujui / tolak), data siswa, catat izin & poin
 *   Absen Saya: absen hari ini & per bulan, ajukan / batalkan izin
 * Hak akses (wali kelas, pengampu, batas hari mundur) diperiksa oleh API & layanan yang sama.
 */
class MyController extends Controller
{
    use PakaiApiSekolah;

    public const STATUS_HADIR = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'];

    public function __construct(private StaffAppService $akses)
    {
    }

    // ================================================================ Mengajar

    public function teaching(Request $request)
    {
        $u = $request->user();
        $hariIni = $this->akses->hariIni($u);
        $tgl = $this->tanggal($request, $hariIni, true);
        $request->merge(['date' => $tgl]);
        $h = $this->api($request, ApiMengajar::class, 'schedule');
        $request->query->remove('date');
        $request->merge(['from' => Carbon::parse($hariIni)->subDays(14)->toDateString(), 'to' => $hariIni]);
        $riwayat = $this->api($request, ApiMengajar::class, 'index');

        // jadwal guru lain pada hari itu, untuk menggantikan (guru berhalangan)
        $lain = ClassSchedule::with(['schoolClass:id,name', 'subject:id,name', 'teacher:id,name'])
            ->where('is_active', true)->where('day_of_week', Carbon::parse($tgl)->dayOfWeekIso)->where('teacher_user_id', '!=', $u->id)
            ->whereHas('semester', fn ($q) => $q->whereDate('start_date', '<=', $tgl)->whereDate('end_date', '>=', $tgl))
            ->orderBy('start_time')->limit(200)->get();

        return view('pages.school.my.teaching', [
            'tgl' => $tgl, 'hariIni' => $hariIni, 'ok' => $h['ok'], 'pesan' => $h['ok'] ? null : $this->pesanApi($h, 'Jadwal tidak bisa dimuat.'),
            'items' => $h['body']['data']['items'] ?? [], 'riwayat' => $riwayat['ok'] ? ($riwayat['body']['data'] ?? []) : [], 'lain' => $lain,
        ]);
    }

    public function open(Request $request)
    {
        $request->merge(['substitute' => $request->boolean('substitute')]);
        $h = $this->api($request, ApiMengajar::class, 'open');
        if (! $h['ok']) {
            return $this->selesai($h, route('school.web.my.teaching'));
        }

        return redirect()->route('school.web.my.teaching.show', $h['body']['data']['id'])->with('success', $this->pesanApi($h, 'Pertemuan dibuka.'));
    }

    public function markEmpty(Request $request)
    {
        return $this->selesai($this->api($request, ApiMengajar::class, 'markEmpty'),
            route('school.web.my.teaching', array_filter(['tanggal' => $request->input('date')])));
    }

    public function session(Request $request, int $id)
    {
        $h = $this->api($request, ApiMengajar::class, 'show', ['id' => $id]);
        if (! $h['ok']) {
            return redirect()->route('school.web.my.teaching')->with('error', $this->pesanApi($h, 'Pertemuan tidak bisa dibuka.'));
        }

        return view('pages.school.my.session', ['s' => $h['body']['data']]);
    }

    public function saveAttendance(Request $request, int $id)
    {
        $data = $request->validate([
            'status'    => 'required|array|min:1',
            'status.*'  => 'required|in:' . implode(',', LessonAttendance::STATUS),
            'catatan'   => 'sometimes|array',
            'catatan.*' => 'nullable|string|max:255',
        ]);
        $items = [];
        foreach ($data['status'] as $sid => $st) {
            $items[] = ['student_id' => (int) $sid, 'status' => $st, 'notes' => $data['catatan'][$sid] ?? null];
        }
        $request->request->remove('status');
        $request->request->remove('catatan');
        $request->merge(['items' => $items]);

        return $this->selesai($this->api($request, ApiMengajar::class, 'attendance', ['id' => $id]), route('school.web.my.teaching.show', $id));
    }

    public function journal(Request $request, int $id)
    {
        return $this->selesai($this->api($request, ApiMengajar::class, 'journal', ['id' => $id]), route('school.web.my.teaching.show', $id));
    }

    // ================================================================ Wali kelas

    public function homeroom(Request $request)
    {
        $u = $request->user();
        $hariIni = $this->akses->hariIni($u);
        $tgl = $this->tanggal($request, $hariIni);
        $perwalian = $this->akses->kelasPerwalian($u);
        $diajar = SchoolClass::whereIn('id', $this->akses->kelasDiajar($u))->whereNotIn('id', $perwalian->pluck('id'))->orderBy('name')->get(['id', 'name']);
        $pilihan = $perwalian->concat($diajar)->values();
        $kelasId = $request->filled('kelas') ? (int) $request->query('kelas') : $pilihan->first()?->id;
        $absen = null;
        $pesan = null;
        if ($kelasId) {
            $request->merge(['date' => $tgl]);
            $h = $this->api($request, ApiSiswa::class, 'classAttendance', ['classId' => $kelasId]);
            $h['ok'] ? $absen = $h['body']['data'] : $pesan = $this->pesanApi($h, 'Absensi kelas tidak bisa dimuat.');
        }
        $menunggu = $perwalian->isEmpty() ? 0 : StudentLeaveRequest::where('status', 'menunggu')
            ->whereHas('student', fn ($q) => $q->whereIn('current_class_id', $perwalian->pluck('id')))->count();

        return view('pages.school.my.homeroom', [
            'tgl' => $tgl, 'hariIni' => $hariIni, 'perwalian' => $perwalian, 'pilihan' => $pilihan, 'kelasId' => $kelasId,
            'absen' => $absen, 'pesan' => $pesan, 'menunggu' => $menunggu,
        ]);
    }

    public function leaves(Request $request)
    {
        $status = array_key_exists((string) $request->query('status'), array_flip(array_merge(StudentLeaveRequest::STATUS, ['semua'])))
            ? (string) $request->query('status') : 'menunggu';
        $request->merge(['status' => $status]);
        $h = $this->api($request, ApiSiswa::class, 'leaves');

        return view('pages.school.my.leaves', ['status' => $status, 'rows' => $h['ok'] ? ($h['body']['data'] ?? []) : [],
            'wali' => $this->akses->kelasPerwalian($request->user())->isNotEmpty()]);
    }

    public function decideLeave(Request $request, int $id)
    {
        return $this->selesai($this->api($request, ApiSiswa::class, 'decideLeave', ['id' => $id]), route('school.web.my.homeroom.leaves'));
    }

    public function student(Request $request, int $id)
    {
        $h = $this->api($request, ApiSiswa::class, 'student', ['id' => $id]);
        if (! $h['ok']) {
            return redirect()->route('school.web.my.homeroom')->with('error', $this->pesanApi($h, 'Data siswa tidak bisa dibuka.'));
        }
        $jenis = $this->api($request, ApiSiswa::class, 'violationTypes');

        return view('pages.school.my.student', [
            's' => $h['body']['data'], 'jenis' => $jenis['ok'] ? ($jenis['body']['data'] ?? []) : [],
            'hariIni' => $this->akses->hariIni($request->user()),
        ]);
    }

    public function recordLeave(Request $request, int $id)
    {
        if (! $request->filled('end_date')) {
            $request->merge(['end_date' => $request->input('start_date')]);
        }

        return $this->selesai($this->api($request, ApiSiswa::class, 'recordLeave', ['studentId' => $id]), route('school.web.my.students.show', $id));
    }

    public function recordPoint(Request $request, int $id)
    {
        foreach (['date', 'notes'] as $k) {
            if (! $request->filled($k)) {
                $request->request->remove($k);
            }
        }

        return $this->selesai($this->api($request, ApiSiswa::class, 'recordPoint', ['studentId' => $id]), route('school.web.my.students.show', $id));
    }

    // ================================================================ Absen saya

    public function attendance(Request $request)
    {
        $u = $request->user();
        $hariIni = $this->akses->hariIni($u);
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan')) ? (string) $request->query('bulan') : substr($hariIni, 0, 7);
        if ($bulan > substr($hariIni, 0, 7)) {
            $bulan = substr($hariIni, 0, 7);
        }
        $hari = $this->api($request, ApiDiri::class, 'today');
        $request->merge(['month' => $bulan]);
        $rekap = $this->api($request, ApiDiri::class, 'attendance');
        $izin = $this->api($request, ApiDiri::class, 'leaves');

        return view('pages.school.my.attendance', [
            'hariIni' => $hariIni, 'bulan' => $bulan, 'today' => $hari['body']['data'] ?? null,
            'rekap' => $rekap['body']['data'] ?? ['summary' => [], 'days' => []], 'izin' => $izin['body']['data'] ?? [],
            'jenis' => StaffLeaveRequest::TYPES,
        ]);
    }

    public function submitLeave(Request $request)
    {
        if (! $request->filled('end_date')) {
            $request->merge(['end_date' => $request->input('start_date')]);
        }

        return $this->selesai($this->api($request, ApiDiri::class, 'submitLeave'), route('school.web.my.attendance'));
    }

    public function cancelLeave(Request $request, int $id)
    {
        return $this->selesai($this->api($request, ApiDiri::class, 'cancelLeave', ['id' => $id]), route('school.web.my.attendance'));
    }

    // ================================================================ pembantu

    private function tanggal(Request $request, string $hariIni, bool $bolehDepan = false): string
    {
        $t = (string) $request->query('tanggal', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
            return $hariIni;
        }
        try {
            $t = Carbon::createFromFormat('!Y-m-d', $t)->toDateString();
        } catch (\Throwable) {
            return $hariIni;
        }

        return ! $bolehDepan && $t > $hariIni ? $hariIni : $t;
    }
}
