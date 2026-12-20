<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Controller;
use App\Models\Leaves;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Services\Hr\HrAttendanceReport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W1: dashboard HR company (web). */
class HrDashboardController extends Controller
{
    public function __invoke(Request $request, HrAttendanceReport $laporan)
    {
        $c = $request->user()->company;
        $hari = $laporan->hari($c, Carbon::today());

        return view('pages.hr.dashboard', [
            'company' => $c,
            'hari' => $hari,
            'terbaru' => collect($hari['rows'])->filter(fn ($r) => $r['masuk'])->sortByDesc('masuk')->take(8),
            'belum' => collect($hari['rows'])->whereIn('kode', ['belum', 'tidak_hadir'])->take(12),
            'pending' => [
                'izin' => Permission::where('company_id', $c->id)->whereNull('is_approved')->count(),
                'cuti' => Leaves::where('company_id', $c->id)->where('status', 'pending')->count(),
                'lembur' => OvertimeRequest::where('company_id', $c->id)->where('status', 'pending')->count(),
            ],
            'izinTerbaru' => Permission::with('user:id,name')->where('company_id', $c->id)->whereNull('is_approved')
                ->orderBy('date_permission')->limit(5)->get(),
        ]);
    }
}
