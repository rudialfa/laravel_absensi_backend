<?php

namespace App\Http\Controllers\Web\SuperAdmin\Scan;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\Hardware\Device;
use App\Services\CompanyScan\StationService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** H3: superadmin /superadmin/absen-scan: semua stasiun scan, daftarkan alat scanner dari inventaris, ganti kunci. */
class SuperAdminScanController extends Controller
{
    public function __construct(private StationService $stations) {}

    public function index(Request $request)
    {
        $companyId = (int) $request->query('company_id');
        $stations = ScanStation::with(['company:id,name', 'device:id,code'])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->orderBy('company_id')->orderBy('name')->paginate(30)->withQueryString();

        return view('pages.superadmin.scan.index', [
            'stations' => $stations,
            'companies' => Company::where('type', 'company')->orderBy('name')->get(['id', 'name']),
            'companyId' => $companyId,
            'enabled' => ScanSetting::where('enabled', true)->pluck('company_id')->all(),
            'devices' => Device::with(['type:id,code,name', 'company:id,name'])
                ->whereHas('type', fn ($q) => $q->where('code', 'barcode_scanner'))
                ->whereIn('status', Device::DI_PELANGGAN)->whereNotNull('company_id')
                ->whereNotIn('id', ScanStation::whereNotNull('hardware_device_id')->select('hardware_device_id'))
                ->orderBy('code')->get(),
            'today' => ScanLog::whereDate('scanned_at', now()->toDateString())->selectRaw('result, count(*) n')->groupBy('result')->pluck('n', 'result'),
            'newKey' => session('scan_key'),
            'newKeyStation' => session('scan_key_station'),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')->where('type', 'company')],
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(ScanStation::KINDS))],
            'hardware_device_id' => ['nullable', 'required_if:kind,device', 'integer', 'exists:hardware_devices,id'],
        ], [], ['company_id' => 'perusahaan', 'name' => 'nama stasiun', 'kind' => 'jenis', 'hardware_device_id' => 'alat']);

        try {
            [$st, $kunci] = $this->stations->buat(Company::findOrFail($d['company_id']), $d['name'], $d['kind'],
                $d['kind'] === 'device' ? Device::findOrFail($d['hardware_device_id']) : null, $request->user()->id);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('superadmin.scan.index', ['company_id' => $st->company_id])
            ->with('scan_key', $kunci)->with('scan_key_station', $st->name);
    }

    public function update(Request $request, int $id)
    {
        $st = ScanStation::findOrFail($id);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => 'nama stasiun']);
        $st->forceFill(['name' => trim($d['name']), 'is_active' => $request->boolean('is_active'),
            'lamp_mode' => $st->kind === 'device' ? \App\Support\LampuAlat::rapikan($request->input('lamp_mode'), $st->lamp_mode) : ($st->lamp_mode ?: 'mati')])->save(); // C19

        return back()->with('success', "Stasiun {$st->name} disimpan.");
    }

    public function resetKey(int $id)
    {
        $st = ScanStation::findOrFail($id);
        $kunci = $this->stations->gantiKunci($st);

        return redirect()->route('superadmin.scan.index', ['company_id' => $st->company_id])
            ->with('scan_key', $kunci)->with('scan_key_station', $st->name);
    }
}
