<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolAttendanceController as ApiAbsen;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Services\School\ReportService;
use App\Services\School\SchoolHoursService;
use App\Support\SchoolContext;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;

/**
 * W5: absensi siswa di web admin sekolah - harian per kelas (isi / koreksi status), absensi satu siswa per bulan,
 * rekap per kelas / per siswa + Excel. Data dibaca dari ReportService (sama dengan laporan API),
 * perubahan status lewat API PUT students/{id}/attendance (jam tap kartu tidak dihapus).
 */
class AttendanceController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const LABEL = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa',
        'belum_tercatat' => 'Belum tercatat', 'libur' => 'Libur'];

    public function __construct(private ReportService $laporan)
    {
    }

    private function kelasAktif()
    {
        $tahun = AcademicYear::where('is_active', true)->value('id');

        return $tahun ? SchoolClass::where('academic_year_id', $tahun)->orderBy('grade_level')->orderBy('name')->get(['id', 'name', 'school_unit_id']) : collect();
    }

    public function index(Request $request)
    {
        $tgl = $this->tanggalDari($request);
        $kelasId = (int) $request->query('kelas', 0);
        $kelas = $kelasId ? SchoolClass::findOrFail($kelasId) : null;
        $baris = $this->laporan->dailyReport((int) SchoolContext::id(), $tgl, $kelas?->id);
        $ringkas = array_count_values(array_column($baris, 'status'));

        $perKelas = [];
        if (! $kelas) {
            foreach ($baris as $b) {
                $k = $b['kelas'] !== '' ? $b['kelas'] : '(tanpa kelas)';
                $perKelas[$k] ??= ['jumlah' => 0] + array_fill_keys(array_keys(self::LABEL), 0);
                $perKelas[$k]['jumlah']++;
                $perKelas[$k][$b['status']] = ($perKelas[$k][$b['status']] ?? 0) + 1;
            }
            ksort($perKelas, SORT_NATURAL);
        }

        return view('pages.school.attendance.index', [
            'tgl' => $tgl, 'hariIni' => $this->hariIni(), 'kelas' => $kelas, 'semuaKelas' => $this->kelasAktif(),
            'baris' => $kelas ? $baris : [], 'ringkas' => $ringkas, 'perKelas' => $perKelas,
            'ubah' => $this->bolehUbah($request),
        ]);
    }

    /** Simpan status banyak siswa sekaligus (hanya yang berubah). */
    public function save(Request $request)
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'tanggal'   => 'required|date_format:Y-m-d',
            'kelas'     => 'required|integer',
            'status'    => 'required|array',
            'status.*'  => 'nullable|in:' . implode(',', StudentAttendance::STATUS),
            'catatan'   => 'sometimes|array',
            'catatan.*' => 'nullable|string|max:255',
        ]);
        $kelas = SchoolClass::findOrFail($data['kelas']);
        $kembali = route('school.web.attendance.index', ['tanggal' => $data['tanggal'], 'kelas' => $kelas->id]);
        if ($data['tanggal'] > $this->hariIni()) {
            return redirect($kembali)->with('error', 'Absensi tidak boleh diisi untuk tanggal yang akan datang. Untuk izin ke depan, pakai pengajuan izin.');
        }

        $sekarang = collect($this->laporan->dailyReport((int) SchoolContext::id(), $data['tanggal'], $kelas->id))->keyBy('_id');
        $ubah = 0;
        $gagal = [];
        foreach ($data['status'] as $sid => $status) {
            $lama = $sekarang->get((int) $sid);
            if (! $lama || $status === null || $status === '') {
                continue; // bukan siswa kelas ini, atau tidak diisi
            }
            $catatan = trim((string) ($data['catatan'][$sid] ?? ''));
            if ($status === $lama['status'] && $catatan === (string) $lama['keterangan']) {
                continue;
            }
            $h = $this->api($request, ApiAbsen::class, 'setStudent', ['studentId' => (int) $sid],
                ['date' => $data['tanggal'], 'status' => $status, 'notes' => $catatan === '' ? null : $catatan]);
            if ($h['ok']) {
                $ubah++;
            } else {
                $gagal[] = $lama['nama'] . ': ' . $this->pesanApi($h, 'gagal');
            }
        }

        if ($gagal) {
            return redirect($kembali)->with('error', "{$ubah} absensi disimpan. Gagal " . count($gagal) . ': ' . implode('; ', array_slice($gagal, 0, 5)));
        }

        return redirect($kembali)->with('success', $ubah ? "{$ubah} absensi siswa disimpan." : 'Tidak ada perubahan.');
    }

    /** Absensi satu siswa dalam satu bulan. */
    public function student(Request $request, int $id)
    {
        $s = Student::with(['currentClass', 'unit'])->findOrFail($id);
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan')) ? $request->query('bulan') : substr($this->hariIni(), 0, 7);
        $awal = Carbon::parse($bulan . '-01');
        $akhir = $awal->copy()->endOfMonth();
        $hariIni = $this->hariIni();

        $catat = StudentAttendance::where('student_id', $s->id)->whereBetween('date', [$awal->toDateString(), $akhir->toDateString()])
            ->get()->keyBy(fn ($a) => $a->date->toDateString());
        $unit = $s->unit ?? SchoolUnit::orderBy('id')->first();
        $hariSekolah = $unit ? app(SchoolHoursService::class)->schoolDays($unit, $s->currentClass, $awal->toDateString(), $akhir->toDateString()) : [];
        $tz = $unit?->timezone ?: config('app.timezone');

        $hari = [];
        $jumlah = array_fill_keys(array_keys(self::LABEL), 0);
        for ($d = $awal->copy(); $d->lte($akhir); $d->addDay()) {
            $t = $d->toDateString();
            $a = $catat->get($t);
            $status = $a ? $a->status : ($t > $hariIni ? 'nanti' : (in_array($t, $hariSekolah, true) ? 'belum_tercatat' : 'libur'));
            if (isset($jumlah[$status])) {
                $jumlah[$status]++;
            }
            $hari[] = [
                'tanggal' => $t, 'status' => $status, 'hari' => $d->isoWeekday(),
                'masuk'   => $a?->check_in_at?->setTimezone($tz)->format('H:i') ?? '',
                'pulang'  => $a?->check_out_at?->setTimezone($tz)->format('H:i') ?? '',
                'telat'   => (int) ($a?->late_minutes ?? 0),
                'catatan' => (string) ($a?->notes ?? ''), 'sumber' => (string) ($a?->source ?? ''),
            ];
        }

        return view('pages.school.attendance.student', ['s' => $s, 'bulan' => $bulan, 'hari' => $hari, 'jumlah' => $jumlah]);
    }

    public function recap(Request $request)
    {
        [$dari, $sampai] = $this->rentangDari($request);
        $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : null;
        $pesan = null;
        try {
            $rows = $kelas ? $this->laporan->studentRecap((int) SchoolContext::id(), $dari, $sampai, $kelas->id)
                : $this->laporan->classRecap((int) SchoolContext::id(), $dari, $sampai);
        } catch (DomainException $e) {
            $rows = [];
            $pesan = $e->getMessage();
        }

        return view('pages.school.attendance.recap', [
            'dari' => $dari, 'sampai' => $sampai, 'kelas' => $kelas, 'semuaKelas' => $this->kelasAktif(), 'rows' => $rows, 'pesan' => $pesan,
        ]);
    }

    public function export(Request $request)
    {
        [$dari, $sampai] = $this->rentangDari($request);
        $kelas = $request->filled('kelas') ? SchoolClass::findOrFail((int) $request->query('kelas')) : null;
        try {
            $rows = $kelas ? $this->laporan->studentRecap((int) SchoolContext::id(), $dari, $sampai, $kelas->id)
                : $this->laporan->classRecap((int) SchoolContext::id(), $dari, $sampai);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        $rows = array_map(fn ($r) => array_filter($r, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), $rows);
        $judul = $rows ? array_map(fn ($k) => ucfirst(str_replace('_', ' ', $k)), array_keys($rows[0])) : ['Keterangan'];
        if (! $rows) {
            $rows = [['Tidak ada data pada rentang ini']];
        }
        $nama = ($kelas ? 'rekap_absensi_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kelas->name) : 'rekap_absensi_kelas') . "_{$dari}_{$sampai}";

        return \App\Support\Pdf\PdfTabel::unduh($nama, $kelas ? 'Kelas ' . $kelas->name : 'Rekap kelas', $judul, array_map('array_values', $rows));
    }
}
