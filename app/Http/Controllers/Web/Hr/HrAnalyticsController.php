<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyAnalyticsController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Web\ApiBridge;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** C5: analitik kehadiran bulanan & detail per karyawan (web HR) — data dari API analitik yang sama dengan aplikasi HP. */
class HrAnalyticsController extends Controller
{
    public function index(Request $request)
    {
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $request->merge(['month' => $bulan, 'year' => $tahun]);
        $h = ApiBridge::json(fn () => app()->call([app(HrCompanyAnalyticsController::class), 'monthly']));

        return view('pages.hr.c5.analytics', [
            'd' => $h['body']['data'] ?? [], 'ok' => $h['ok'], 'pesan' => ApiBridge::pesan($h, 'Analitik gagal dimuat.'),
            'bulan' => sprintf('%04d-%02d', $tahun, $bulan),
            'karyawan' => User::where('company_id', $request->user()->company_id)->where('role', 'employee')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function employee(Request $request, int $user)
    {
        abort_unless(User::where('company_id', $request->user()->company_id)->where('role', 'employee')->whereKey($user)->exists(), 404);
        [$tahun, $bulan] = $this->bulan($request->query('bulan'));
        $request->merge(['month' => $bulan, 'year' => $tahun]);
        $h = ApiBridge::json(fn () => app()->call([app(HrCompanyAnalyticsController::class), 'employeeDetail'], ['userId' => $user]));

        return view('pages.hr.c5.analytics-employee', ['d' => $h['body']['data'] ?? [], 'bulan' => sprintf('%04d-%02d', $tahun, $bulan), 'id' => $user]);
    }

    /** @return array{0: int, 1: int} */
    private function bulan(?string $s): array
    {
        if ($s && preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12 && (int) $m[1] >= 2020 && (int) $m[1] <= 2099) {
            return [(int) $m[1], (int) $m[2]];
        }

        return [(int) Carbon::today()->year, (int) Carbon::today()->month];
    }
}
