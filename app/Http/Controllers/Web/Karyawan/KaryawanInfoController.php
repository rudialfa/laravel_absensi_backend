<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeNotesController;
use App\Http\Controllers\Api\Employee\EmployeePerformanceScoreController;
use App\Http\Controllers\Api\Employee\EmployeeSchedulesController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Karyawan\Concerns\PanggilApi;
use App\Models\Note;
use App\Modules\NameCard\Http\Controllers\NameCardApiController;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** C9: catatan HR, jadwal & undangan, KPI, kartu nama karyawan di web — data dari API karyawan yang sama dengan aplikasi HP. */
class KaryawanInfoController extends Controller
{
    use PanggilApi;

    // ---------------- CATATAN HR ----------------
    public function catatan(Request $request)
    {
        $jenis = (string) $request->query('jenis');
        $h = $this->api(EmployeeNotesController::class, 'index', $this->isi([
            'type' => in_array($jenis, Note::TYPES, true) ? $jenis : null,
            'is_read' => $request->query('baca') === 'belum' ? 0 : null,
            'page' => max(1, (int) $request->query('page', 1)),
        ]));
        $pg = $h['body']['data'] ?? [];

        return view('pages.karyawan.c9.catatan', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'belum' => (int) ($h['body']['unread_count'] ?? 0), 'jenis' => Note::TYPE_LABELS]);
    }

    public function catatanShow(int $id)
    {
        $h = $this->api(EmployeeNotesController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.karyawan.c9.catatan-show', ['n' => $h['body']['data'] ?? []]);
    }

    public function catatanReadAll()
    {
        return $this->selesai($this->api(EmployeeNotesController::class, 'markAllRead'), 'karyawan.catatan', 'Semua catatan ditandai sudah dibaca.');
    }

    // ---------------- JADWAL & UNDANGAN ----------------
    public function jadwal(Request $request)
    {
        $semua = $request->query('lihat') === 'semua';
        $pg = $this->api(EmployeeSchedulesController::class, 'index', $this->isi([
            'upcoming' => $semua ? null : 1, 'per_page' => 20, 'page' => max(1, (int) $request->query('page', 1)),
        ]))['body']['data'] ?? [];
        $undangan = $this->api(EmployeeSchedulesController::class, 'invitations', ['status' => 'invited', 'per_page' => 50])['body']['data']['data'] ?? [];

        return view('pages.karyawan.c9.jadwal', ['isi' => $pg['data'] ?? [], 'hal' => $this->hal($pg), 'semua' => $semua, 'undangan' => $undangan]);
    }

    public function jadwalShow(int $id)
    {
        $h = $this->api(EmployeeSchedulesController::class, 'show', [], ['id' => $id]);
        abort_unless($h['ok'], 404);

        return view('pages.karyawan.c9.jadwal-show', ['s' => $h['body']['data'] ?? []]);
    }

    public function jadwalRespond(Request $request, int $id)
    {
        $d = $this->isi($request->only(['status', 'note']));

        return $this->selesai($this->api(EmployeeSchedulesController::class, 'respond', $d, ['id' => $id]), 'karyawan.jadwal.show', 'Jawaban terkirim.', [$id]);
    }

    // ---------------- KPI ----------------
    public function kpi(Request $request)
    {
        $tahun = (int) $request->query('tahun', now()->year);
        $tahun = $tahun >= 2020 && $tahun <= now()->year + 1 ? $tahun : now()->year;
        $skor = $this->api(EmployeePerformanceScoreController::class, 'index', ['year' => $tahun, 'per_page' => 12])['body']['data']['data'] ?? [];
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan'))
            ? Carbon::parse($request->query('bulan') . '-01')
            : (isset($skor[0]['year'], $skor[0]['month']) ? Carbon::create((int) $skor[0]['year'], (int) $skor[0]['month'], 1) : now()->startOfMonth());
        $papan = $this->api(EmployeePerformanceScoreController::class, 'leaderboard', ['month' => $bulan->month, 'year' => $bulan->year, 'limit' => 10])['body'] ?? [];

        return view('pages.karyawan.c9.kpi', ['skor' => $skor, 'tahun' => $tahun, 'bulan' => $bulan, 'papan' => $papan['data'] ?? [],
            'peringkat' => $papan['my_rank'] ?? null, 'saya' => $papan['my_score'] ?? null]);
    }

    // ---------------- KARTU NAMA ----------------
    public function kartu()
    {
        $h = $this->api(NameCardApiController::class, 'me');

        return view('pages.karyawan.c9.kartu', ['ok' => $h['ok'], 'pesan' => (string) ($h['body']['message'] ?? ''), 'd' => $h['body']['data'] ?? []]);
    }
}
