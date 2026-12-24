<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeAttendanceController;
use App\Http\Controllers\Api\Employee\EmployeeHolidayController;
use App\Http\Controllers\Api\Employee\EmployeeShiftController;
use App\Http\Controllers\Controller;
use App\Support\Web\AbsenWeb;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** C7: beranda, riwayat absen, shift & hari libur karyawan di web — data dari API karyawan yang sama dengan aplikasi HP. */
class KaryawanHomeController extends Controller
{
    private function api(string $kelas, string $metode, array $q = [], array $arg = []): array
    {
        $r = request();
        $simpan = $r->query->all();
        $r->query->replace($q);
        $r->replace($q);
        try {
            return ApiBridge::json(fn () => app()->call([app($kelas), $metode], $arg));
        } finally {
            $r->query->replace($simpan);
            $r->replace($simpan);
        }
    }

    public function index(Request $request)
    {
        $status = $this->api(EmployeeAttendanceController::class, 'isCheckedIn')['body'] ?? [];
        $shift = $this->api(EmployeeShiftController::class, 'today')['body']['data'] ?? [];
        $bulan = $this->api(EmployeeAttendanceController::class, 'summary', ['month' => now()->month, 'year' => now()->year])['body']['data'] ?? [];
        $riwayat = array_slice($this->api(EmployeeAttendanceController::class, 'history', ['limit' => 7])['body']['data'] ?? [], 0, 7);
        $libur = $this->api(EmployeeHolidayController::class, 'index', ['upcoming' => 1, 'per_page' => 3])['body']['data']['data'] ?? [];

        return view('pages.karyawan.home', [
            'status' => $status, 'shift' => $shift, 'bulan' => $bulan, 'riwayat' => $riwayat, 'libur' => $libur,
            'bolehWeb' => AbsenWeb::boleh($request->user()),
        ]);
    }

    public function history(Request $request)
    {
        $bulan = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('bulan')) ? Carbon::parse($request->query('bulan') . '-01') : now()->startOfMonth();
        if ($bulan->greaterThan(now())) {
            $bulan = now()->startOfMonth();
        }
        $semua = collect($this->api(EmployeeAttendanceController::class, 'history', ['limit' => 100])['body']['data'] ?? []);
        $isi = $semua->filter(fn ($a) => str_starts_with((string) ($a['date'] ?? ''), $bulan->format('Y-m')))->values();
        $ringkas = $this->api(EmployeeAttendanceController::class, 'summary', ['month' => $bulan->month, 'year' => $bulan->year])['body']['data'] ?? [];

        return view('pages.karyawan.history', ['isi' => $isi, 'ringkas' => $ringkas, 'bulan' => $bulan]);
    }

    public function shift(Request $request)
    {
        $mulai = now()->startOfDay();
        $jadwal = $this->api(EmployeeShiftController::class, 'schedule', ['start' => $mulai->toDateString(), 'end' => $mulai->copy()->addDays(13)->toDateString()])['body']['data']['items'] ?? [];
        $libur = $this->api(EmployeeHolidayController::class, 'index', ['year' => now()->year, 'per_page' => 50])['body']['data']['data'] ?? [];

        return view('pages.karyawan.shift', ['jadwal' => $jadwal, 'libur' => $libur]);
    }
}
