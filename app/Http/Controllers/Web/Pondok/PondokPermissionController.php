<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenUstadzSantriPermissionController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Permission;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * W9a: izin santri (web ustadz). Daftar & saring; setujui / tolak lewat controller API ustadz yang SAMA dengan aplikasi HP
 * (izin yang sudah diputuskan tidak bisa diputuskan ulang). PDF memakai pembuat PDF yang sama dengan aplikasi.
 */
class PondokPermissionController extends Controller
{
    use PakaiApi;

    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'semua' => 'Semua'];

    public function index(Request $request)
    {
        $cid = (int) $request->user()->company_id;
        $status = array_key_exists((string) $request->query('status'), self::STATUS) ? (string) $request->query('status') : 'pending';
        $q = trim((string) $request->query('q', ''));
        $dasar = fn () => Permission::where('company_id', $cid)->whereHas('user', fn ($u) => $u->where('role', 'santri'));
        $rows = $dasar()->with('user:id,name,department,position')
            ->when($status === 'pending', fn ($w) => $w->whereNull('is_approved'))
            ->when($status === 'approved', fn ($w) => $w->where('is_approved', true))
            ->when($status === 'rejected', fn ($w) => $w->where('is_approved', false))
            ->when($request->filled('kelas'), fn ($w) => $w->whereHas('user', fn ($u) => $u->where('department', $request->query('kelas'))))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('reason', 'like', "%{$q}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%"))))
            ->orderByDesc('date_permission')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('pages.pondok.permissions.index', [
            'rows' => $rows, 'status' => $status, 'q' => $q,
            'menunggu' => $dasar()->whereNull('is_approved')->count(),
            'kelas' => PondokSantriController::daftarPilihan($cid)['kelas'],
        ]);
    }

    public function decide(Request $request, int $id)
    {
        $metode = $request->boolean('setuju') ? 'approve' : 'reject';

        return $this->selesai($this->api($request, PesantrenUstadzSantriPermissionController::class, $metode, ['id' => $id]),
            route('pondok.web.permissions.index', array_filter(['status' => $request->input('kembali_status')])));
    }

    public function pdf(Request $request)
    {
        $status = (string) $request->query('status', '');
        $request->query->replace(array_filter(['status' => $status === 'semua' ? null : $status, 'q' => $request->query('q')]));
        return PondokAttendanceController::pdfAman(fn () => app()->call([app(PesantrenUstadzSantriPermissionController::class), 'export']));
    }
}
