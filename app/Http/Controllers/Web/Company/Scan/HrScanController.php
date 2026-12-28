<?php

namespace App\Http\Controllers\Web\Company\Scan;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Services\CompanyScan\StationService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * H3: halaman HR /absen-scan: aktifkan absen scan, aturan absen HP, foto kios, jeda pulang,
 * kelola stasiun kios, dan riwayat scan per tanggal. Khusus HR perusahaan (company) yang aktif.
 */
class HrScanController extends Controller
{
    public function __construct(private StationService $stations) {}

    public function index(Request $request)
    {
        $company = $this->company($request);
        $tanggal = $this->tanggal($request->query('tanggal'));

        $logs = ScanLog::with(['user:id,name,position', 'station:id,name'])->where('company_id', $company->id)
            ->whereBetween('scanned_at', [$tanggal->copy()->startOfDay(), $tanggal->copy()->endOfDay()])
            ->latest('scanned_at')->latest('id')->limit(300)->get();

        return view('pages.company-scan.index', [
            'company' => $company,
            'setting' => ScanSetting::untuk((int) $company->id),
            'stations' => ScanStation::with('device:id,code')->where('company_id', $company->id)->orderBy('name')->get(),
            'logs' => $logs,
            'tanggal' => $tanggal,
            'ringkas' => [
                'masuk' => Attendance::where('company_id', $company->id)->whereDate('date', $tanggal->toDateString())->where('in_method', 'qr')->count(),
                'pulang' => Attendance::where('company_id', $company->id)->whereDate('date', $tanggal->toDateString())->where('out_method', 'qr')->count(),
                'ditolak' => $logs->where('result', 'ditolak')->count(),
            ],
            'newKey' => session('scan_key'),
            'newKeyStation' => session('scan_key_station'),
        ]);
    }

    public function settings(Request $request)
    {
        $company = $this->company($request);
        $d = $request->validate([
            'phone_mode' => ['required', Rule::in(array_keys(ScanSetting::PHONE_MODES))],
            'min_out_minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'qr_mode' => ['nullable', Rule::in(array_keys(ScanSetting::QR_MODES))], // C17
        ], [], ['phone_mode' => 'absen HP', 'min_out_minutes' => 'jeda masuk-pulang', 'qr_mode' => 'QR yang diterima']);

        ScanSetting::updateOrCreate(['company_id' => $company->id], [
            'enabled' => $request->boolean('enabled'),
            'kiosk_photo' => $request->boolean('kiosk_photo'),
            'phone_mode' => $d['phone_mode'],
            'min_out_minutes' => (int) $d['min_out_minutes'],
            'qr_mode' => $d['qr_mode'] ?? (ScanSetting::untuk((int) $company->id)->qr_mode ?: 'kartu_dan_aplikasi'), // C17
            'alert_enabled' => $request->boolean('alert_enabled'), // C18: peringatan alat ke HR
            'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('company.scan.index')->with('nc_ok', $request->boolean('enabled')
            ? 'Pengaturan disimpan. Absen scan AKTIF.'
            : 'Pengaturan disimpan. Absen scan mati; absen HP berjalan seperti biasa.');
    }

    public function storeStation(Request $request)
    {
        $company = $this->company($request);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'nama stasiun']);
        if (ScanStation::where('company_id', $company->id)->count() >= 20) {
            return back()->with('nc_bad', 'Maksimal 20 stasiun per perusahaan.');
        }

        try {
            [$st, $kunci] = $this->stations->buat($company, $d['name'], 'kiosk', null, $request->user()->id);
        } catch (DomainException $e) {
            return back()->with('nc_bad', $e->getMessage());
        }

        return redirect()->route('company.scan.index')->with('scan_key', $kunci)->with('scan_key_station', $st->name);
    }

    public function updateStation(Request $request, int $station)
    {
        $st = $this->station($request, $station);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'nama stasiun']);
        $st->forceFill(['name' => trim($d['name']), 'is_active' => $request->boolean('is_active'),
            'lamp_mode' => $st->kind === 'device' ? \App\Support\LampuAlat::rapikan($request->input('lamp_mode'), $st->lamp_mode) : ($st->lamp_mode ?: 'mati')])->save(); // C19

        return redirect()->route('company.scan.index')->with('nc_ok', "Stasiun {$st->name} disimpan" . ($st->is_active ? '.' : ' (nonaktif).'));
    }

    public function resetKey(Request $request, int $station)
    {
        $st = $this->station($request, $station);
        if ($st->kind !== 'kiosk') {
            return back()->with('nc_bad', 'Kunci alat scanner diganti oleh admin Absen Pintar.');
        }
        $kunci = $this->stations->gantiKunci($st);

        return redirect()->route('company.scan.index')->with('scan_key', $kunci)->with('scan_key_station', $st->name);
    }

    // =================================================================

    private function company(Request $request): Company
    {
        $u = $request->user();
        $c = $u?->company;
        abort_unless($u && $c && $c->type === 'company' && $c->is_active && in_array($u->role, config('namecard.manager_roles', ['hr']), true),
            403, 'Halaman absen scan khusus HR perusahaan.');

        return $c;
    }

    private function station(Request $request, int $id): ScanStation
    {
        return ScanStation::where('company_id', $this->company($request)->id)->findOrFail($id);
    }

    private function tanggal(?string $s): Carbon
    {
        try {
            $t = $s ? Carbon::createFromFormat('Y-m-d', $s)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            $t = Carbon::today();
        }

        return $t->gt(Carbon::today()) ? Carbon::today() : $t;
    }
}
