<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\MutabaahYaumiyah;
use App\Models\Permission;
use App\Services\Pondok\PondokAttendanceReport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W9a: dashboard web ustadz (/pondok) - absensi santri hari ini, izin menunggu, mutaba'ah hari ini, absen ustadz sendiri. */
class PondokDashboardController extends Controller
{
    public function __construct(private PondokAttendanceReport $laporan) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $c = $u->company;
        $hari = $this->laporan->hari($c, Carbon::today());
        $ngaji = MutabaahYaumiyah::ofCompany((int) $c->id)->hariIni()->get(['id', 'santri_id', 'sesi', 'signed_by', 'keterangan']);

        return view('pages.pondok.dashboard', [
            'c' => $c, 'hari' => $hari,
            'izin' => Permission::with('user:id,name,department')->where('company_id', $c->id)->whereNull('is_approved')
                ->whereHas('user', fn ($q) => $q->where('role', 'santri'))->orderBy('date_permission')->limit(5)->get(),
            'izinTotal' => Permission::where('company_id', $c->id)->whereNull('is_approved')->whereHas('user', fn ($q) => $q->where('role', 'santri'))->count(),
            'ngaji' => ['sesi' => $ngaji->count(), 'santri' => $ngaji->pluck('santri_id')->unique()->count(), 'belum_paraf' => $ngaji->whereNull('signed_by')->count()],
            'saya' => Attendance::where('company_id', $c->id)->where('user_id', $u->id)->whereDate('date', Carbon::today())->first(),
        ]);
    }
}
