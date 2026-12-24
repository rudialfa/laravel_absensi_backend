<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Api\HrCompany\HrCompanyEmployeeController;
use App\Http\Controllers\Api\HrCompany\HrCompanyUserShiftOverrideController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserShiftOverride;
use App\Services\AttendanceRuleService;
use App\Support\Web\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** W2: data karyawan (web HR) + shift khusus per karyawan. */
class HrEmployeeController extends Controller
{
    use PakaiApi;

    public function __construct(private AttendanceRuleService $aturan) {}

    private function cari(Request $request)
    {
        $c = $request->user()->company;
        $status = $request->query('status', 'aktif');
        $q = trim((string) $request->query('q', ''));

        return User::where('company_id', $c->id)->where('role', 'employee')
            ->when($status === 'aktif', fn ($w) => $w->where('is_active', true))
            ->when($status === 'nonaktif', fn ($w) => $w->where('is_active', false))
            ->when($request->filled('departemen'), fn ($w) => $w->where('department', $request->query('departemen')))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")->orWhere('position', 'like', "%{$q}%")))
            ->orderBy('name');
    }

    private function karyawan(Request $request, int $id): User
    {
        return User::where('company_id', $request->user()->company_id)->where('role', 'employee')->findOrFail($id);
    }

    public function shiftHariIni(User $u): ?Shift
    {
        try {
            return $this->aturan->resolveShift($u, Carbon::today()->toDateString());
        } catch (\Throwable) {
            return null;
        }
    }

    public function index(Request $request)
    {
        $c = $request->user()->company;
        $rows = $this->cari($request)->paginate(25)->withQueryString();
        $shift = [];
        foreach ($rows as $u) {
            $shift[$u->id] = $this->shiftHariIni($u);
        }

        return view('pages.hr.employees.index', [
            'rows' => $rows,
            'shift' => $shift,
            'departemen' => User::where('company_id', $c->id)->where('role', 'employee')->whereNotNull('department')->where('department', '!=', '')
                ->distinct()->orderBy('department')->pluck('department'),
            'jumlah' => [
                'aktif' => User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', true)->count(),
                'nonaktif' => User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', false)->count(),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->cari($request)->get();

        return \App\Support\Pdf\PdfTabel::unduh('karyawan-' . now()->format('Y-m-d'), 'Karyawan',
            ['Nama', 'Email', 'No. HP', 'Jabatan', 'Departemen', 'Status', 'Shift hari ini', 'Jam shift'],
            $rows->map(function ($u) {
                $s = $this->shiftHariIni($u);

                return [$u->name, $u->email, $u->phone, $u->position, $u->department, $u->is_active ? 'Aktif' : 'Nonaktif',
                    $s?->name, $s ? substr((string) $s->start_time, 0, 5) . '-' . substr((string) $s->end_time, 0, 5) : null];
            }));
    }

    public function create()
    {
        return view('pages.hr.employees.form', ['u' => null]);
    }

    public function store(Request $request)
    {
        $hasil = $this->api($request, HrCompanyEmployeeController::class, 'store', [], [
            'name' => $this->pilihan($request, 'name'), 'email' => $this->pilihan($request, 'email'),
            'phone' => $this->pilihan($request, 'phone'), 'position' => $this->pilihan($request, 'position'),
            'department' => $this->pilihan($request, 'department'), 'password' => (string) $request->input('password', ''),
        ]);
        $id = (int) ($hasil['body']['data']['id'] ?? 0);

        return $this->selesai($hasil, $id ? route('hr.employees.show', $id) : route('hr.employees.index'),
            'Karyawan ditambahkan. Berikan email & password ini kepada karyawan untuk masuk ke aplikasi HP.');
    }

    public function show(Request $request, int $id)
    {
        $u = $this->karyawan($request, $id);

        return view('pages.hr.employees.show', [
            'u' => $u,
            'shiftHariIni' => $this->shiftHariIni($u),
            'grup' => $u->shiftGroups()->orderBy('name')->get(),
            'khusus' => UserShiftOverride::with('shift:id,name,start_time,end_time')->where('company_id', $u->company_id)
                ->where('user_id', $u->id)->orderByDesc('start_date')->limit(30)->get(),
            'shifts' => Shift::where('company_id', $u->company_id)->orderByDesc('is_default')->orderBy('start_time')->get(),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        return view('pages.hr.employees.form', ['u' => $this->karyawan($request, $id)]);
    }

    public function update(Request $request, int $id)
    {
        $this->karyawan($request, $id);
        $isi = [
            'name' => $this->pilihan($request, 'name'), 'email' => $this->pilihan($request, 'email'),
            'phone' => $this->pilihan($request, 'phone'), 'position' => $this->pilihan($request, 'position'),
            'department' => $this->pilihan($request, 'department'),
        ];
        if ($request->filled('password')) {
            $isi['password'] = (string) $request->input('password');
        } else {
            $request->request->remove('password');
        }

        return $this->selesai($this->api($request, HrCompanyEmployeeController::class, 'update', ['id' => $id], $isi),
            route('hr.employees.show', $id), 'Data karyawan disimpan.');
    }

    /** Nonaktif: tidak bisa masuk aplikasi (sesi HP langsung keluar) & tidak dihitung di absensi. Data lama tetap ada. */
    public function status(Request $request, int $id)
    {
        $u = $this->karyawan($request, $id);
        $aktif = $request->boolean('aktif');
        $u->forceFill(['is_active' => $aktif])->save();
        if (! $aktif) {
            $u->tokens()->delete();
        }

        return back()->with('success', $aktif
            ? "{$u->name} diaktifkan kembali."
            : "{$u->name} dinonaktifkan: tidak bisa masuk aplikasi & tidak dihitung di absensi. Riwayat absennya tetap tersimpan.");
    }

    public function overrideStore(Request $request, int $id)
    {
        $u = $this->karyawan($request, $id);
        $request->validate(['shift_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('shifts', 'id')->where('company_id', $u->company_id)]],
            ['shift_id.required' => 'Pilih shift.', 'shift_id.exists' => 'Shift tidak ditemukan.']);

        return $this->selesai($this->api($request, HrCompanyUserShiftOverrideController::class, 'store', ['userId' => $id], [
            'shift_id' => (int) $request->input('shift_id'), 'start_date' => $this->pilihan($request, 'start_date'),
            'end_date' => $this->pilihan($request, 'end_date'), 'reason' => $this->pilihan($request, 'reason'),
            'notify' => $request->boolean('notify'),
        ]), route('hr.employees.show', $id), 'Shift khusus disimpan.');
    }

    public function overrideCancel(Request $request, int $id)
    {
        $o = UserShiftOverride::where('company_id', $request->user()->company_id)->findOrFail($id);

        return $this->selesai($this->api($request, HrCompanyUserShiftOverrideController::class, 'cancel', ['id' => $id]),
            route('hr.employees.show', $o->user_id), 'Shift khusus dibatalkan.');
    }
}
