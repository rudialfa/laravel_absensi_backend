<?php

namespace App\Http\Controllers\Web\Santri;

use App\Http\Controllers\Api\Santri\SantriAttendanceController;
use App\Http\Controllers\Api\Santri\Santridashboardcontroller;
use App\Http\Controllers\Api\Santri\Santriholidaycontroller;
use App\Http\Controllers\Api\Santri\SantriNotesController;
use App\Http\Controllers\Api\Santri\Santriperformancecontroller;
use App\Http\Controllers\Api\Santri\SantriPrayerController;
use App\Http\Controllers\Api\Santri\SantriSchedulesController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\Note;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** C10: beranda, kehadiran, jadwal sholat, prestasi, hari libur, catatan ustadz, jadwal & undangan santri — lewat API santri yang sama dengan aplikasi HP. */
class SantriInfoController extends Controller
{
    use PanggilApi;

    private function bulan(Request $r): Carbon
    {
        $b = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('bulan')) ? Carbon::parse($r->query('bulan') . '-01') : now()->startOfMonth();

        return $b->greaterThan(now()) ? now()->startOfMonth() : $b;
    }

    public function home()
    {
        $d = $this->api(Santridashboardcontroller::class, 'index')['body']['data'] ?? [];
        $hariIni = $this->api(SantriSchedulesController::class, 'today')['body']['data']['schedules'] ?? [];

        return view('pages.santri.home', ['d' => $d, 'jadwalHariIni' => $hariIni]);
    }

    public function kehadiran(Request $request)
    {
        $b = $this->bulan($request);
        $semua = collect($this->api(SantriAttendanceController::class, 'history', ['limit' => 100])['body']['data'] ?? []);
        $isi = $semua->filter(fn ($a) => str_starts_with(Carbon::parse((string) ($a['date'] ?? ''))->timezone(config('app.timezone'))->format('Y-m-d'), $b->format('Y-m')))->values();
        $ringkas = $this->api(SantriAttendanceController::class, 'summary', ['month' => $b->month, 'year' => $b->year])['body']['data'] ?? [];

        return view('pages.santri.kehadiran', ['isi' => $isi, 'ringkas' => $ringkas, 'bulan' => $b]);
    }

    public function sholat()
    {
        $h = $this->api(SantriPrayerController::class, 'today');

        return view('pages.santri.sholat', ['ok' => $h['ok'], 'd' => $h['body']['data'] ?? [], 'pesan' => ApiBridge::pesan($h, 'Jadwal sholat tidak tersedia.')]);
    }

    public function prestasi(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $tahun = $tahun >= 2020 && $tahun <= now()->year + 1 ? $tahun : now()->year;
        $skor = $this->api(Santriperformancecontroller::class, 'index', ['year' => $tahun, 'per_page' => 12])['body']['data']['data'] ?? [];
        $skor = array_values(array_filter($skor, fn ($s) => (int) ($s['year'] ?? 0) === $tahun));
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan'))
            ? Carbon::parse($request->query('bulan') . '-01')
            : (isset($skor[0]['year'], $skor[0]['month']) ? Carbon::create((int) $skor[0]['year'], (int) $skor[0]['month'], 1) : now()->startOfMonth());
        $papan = $this->api(Santriperformancecontroller::class, 'leaderboard', ['month' => $bulan->month, 'year' => $bulan->year, 'limit' => 10])['body'] ?? [];

        return view('pages.santri.prestasi', ['skor' => $skor, 'tahun' => $tahun, 'bulan' => $bulan, 'papan' => $papan['data'] ?? [], 'peringkat' => $papan['my_rank'] ?? null]);
    }

    public function libur(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $isi = $this->api(Santriholidaycontroller::class, 'index', ['from' => $tahun . '-01-01', 'to' => $tahun . '-12-31', 'per_page' => 100])['body']['data']['data'] ?? [];

        return view('pages.santri.libur', ['isi' => $isi, 'tahun' => $tahun]);
    }

    // ---------------- CATATAN USTADZ ----------------
    public function catatan(Request $request)
    {
        $jenis = (string) $request->query('jenis');
        $pg = $this->api(SantriNotesController::class, 'index', $this->isi([
            'type' => in_array($jenis, Note::TYPES, true) ? $jenis : null,
            'is_read' => $request->query('baca') === 'belum' ? 0 : null,
            'page' => max(1, (int) $request->query('page', 1)),
        ]))['body']['data'] ?? [];

        return view('pages.santri.catatan', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'jenis' => Note::TYPE_LABELS]);
    }

    public function catatanShow(int $id)
    {
        $h = $this->api(SantriNotesController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.santri.catatan-show', ['n' => $h['body']['data'] ?? [], 'jenis' => Note::TYPE_LABELS]);
    }

    // ---------------- JADWAL & UNDANGAN ----------------
    public function jadwal(Request $request)
    {
        $semua = $request->query('lihat') === 'semua';
        $pg = $this->api(SantriSchedulesController::class, 'index', $this->isi([
            'start_date' => $semua ? null : now()->format('Y-m-d H:i:s'), 'end_date' => $semua ? null : now()->addYear()->format('Y-m-d H:i:s'),
            'per_page' => 20, 'page' => max(1, (int) $request->query('page', 1)),
        ]))['body']['data'] ?? [];

        return view('pages.santri.jadwal', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'semua' => $semua]);
    }

    public function jadwalShow(int $id)
    {
        $h = $this->api(SantriSchedulesController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.santri.jadwal-show', ['s' => $h['body']['data'] ?? []]);
    }

    /** Standar sama dengan web karyawan: menolak wajib alasan; jadwal yang sudah lewat / dibatalkan tidak bisa dijawab. */
    public function jadwalRespond(Request $request, int $id)
    {
        $request->validate(['status' => ['required', 'in:accepted,declined'], 'note' => ['nullable', 'required_if:status,declined', 'string', 'max:500']],
            ['note.required_if' => 'Alasan wajib diisi kalau tidak bisa hadir.']);
        $h = $this->api(SantriSchedulesController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);
        $s = $h['body']['data'] ?? [];
        $selesai = $s['end_datetime'] ?? $s['start_datetime'] ?? null;
        if (in_array($s['status'] ?? '', ['canceled', 'done'], true) || ($selesai && Carbon::parse($selesai)->lt(now()))) {
            return redirect()->route('santri.web.jadwal.show', $id)->with('error', 'Jadwal ini sudah lewat / selesai / dibatalkan.');
        }

        return $this->selesai($this->api(SantriSchedulesController::class, 'respond', $this->isi($request->only(['status', 'note'])), ['id' => $id]),
            'santri.web.jadwal.show', 'Jawaban terkirim.', [$id]);
    }
}
