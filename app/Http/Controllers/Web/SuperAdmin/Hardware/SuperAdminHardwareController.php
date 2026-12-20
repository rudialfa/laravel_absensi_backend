<?php

namespace App\Http\Controllers\Web\SuperAdmin\Hardware;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Hardware\Assignment;
use App\Models\Hardware\Device;
use App\Models\Hardware\DeviceLog;
use App\Models\Hardware\DeviceType;
use App\Models\SubscriptionPlan;
use App\Services\Hardware\HardwareQuery;
use App\Services\Hardware\HardwareSolution;
use App\Services\Hardware\InventoryService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * H1: halaman web superadmin "Hardware" (inventaris, serah terima, penarikan, harga, cara absen pelanggan).
 * Semua perubahan memakai InventoryService yang sama dengan API, jadi aturannya selalu sama.
 */
class SuperAdminHardwareController extends Controller
{
    public function __construct(private InventoryService $inventaris, private HardwareQuery $baca) {}

    public function index(Request $request)
    {
        $f = $request->only(['status', 'type', 'company_id', 'q']);

        return view('pages.superadmin.hardware.index', [
            'ringkasan' => $this->baca->ringkasan(),
            'devices'   => $this->baca->daftarAlat($f)->paginate(25)->withQueryString(),
            'types'     => DeviceType::orderBy('id')->get(),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create()
    {
        return view('pages.superadmin.hardware.form', ['device' => new Device(['condition' => 'baru']), 'types' => DeviceType::where('is_active', true)->orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->inventaris->buat($this->validasiAlat($request), $request->user());

        return redirect()->route('superadmin.hardware.show', $d->id)->with('success', "Alat {$d->code} dicatat di inventaris.");
    }

    public function show(int $id)
    {
        $d = Device::with(['type', 'company', 'currentAssignment', 'schoolDevice'])->findOrFail($id);
        $jenis = $d->type?->customer_type;

        return view('pages.superadmin.hardware.show', [
            'device'      => $d,
            'assignments' => $d->assignments()->with('company:id,name')->orderByDesc('id')->get(),
            'logs'        => DeviceLog::with(['user:id,name', 'company:id,name'])->where('hardware_device_id', $d->id)->orderByDesc('id')->limit(200)->get(),
            'companies'   => Company::where('is_active', true)
                ->when($jenis === 'company', fn ($q) => $q->where('type', 'company'))
                ->when($jenis === 'school', fn ($q) => $q->where('type', '!=', 'company'))
                ->orderBy('name')->get(['id', 'name', 'type']),
            'schoolDevices' => $d->company_id
                ? DB::table('school_devices')->where('company_id', $d->company_id)->orderBy('name')->get(['id', 'code', 'name', 'mode'])
                : collect(),
            'prices'      => collect($this->baca->harga())->keyBy(fn ($p) => $p['customer_type'] . ':' . $p['device_type_id']),
        ]);
    }

    public function edit(int $id)
    {
        return view('pages.superadmin.hardware.form', ['device' => Device::findOrFail($id), 'types' => DeviceType::orderBy('id')->get()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $d = Device::findOrFail($id);
        $this->inventaris->ubah($d, $this->validasiAlat($request, $d), $request->user());

        return redirect()->route('superadmin.hardware.show', $id)->with('success', 'Data alat diperbarui.');
    }

    public function assign(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'company_id'       => 'required|integer|exists:companies,id',
            'setup_fee'        => 'nullable|numeric|min:0|max:100000000',
            'monthly_fee'      => 'nullable|numeric|min:0|max:100000000',
            'free_months'      => 'nullable|integer|min:0|max:60',
            'assigned_at'      => 'nullable|date',
            'notes'            => 'nullable|string|max:1000',
        ], [], ['company_id' => 'pelanggan', 'setup_fee' => 'biaya awal', 'monthly_fee' => 'sewa per bulan', 'free_months' => 'bulan gratis']);

        return $this->aksi($id, fn () => $this->inventaris->serahkan(Device::findOrFail($id), Company::findOrFail($data['company_id']), $data, $request->user()), 'Alat diserahkan ke pelanggan.');
    }

    public function activate(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['school_device_id' => 'nullable|integer', 'notes' => 'nullable|string|max:1000']);

        return $this->aksi($id, function () use ($id, $data, $request) {
            if (!empty($data['school_device_id'])) {
                $this->tautkanAlatSekolah($id, (int) $data['school_device_id']);
            }

            return $this->inventaris->aktifkan(Device::findOrFail($id), $request->user(), $data['notes'] ?? null);
        }, 'Alat terpasang dan aktif.');
    }

    public function requestReturn(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(Assignment::REASONS))], 'notes' => 'nullable|string|max:1000']);

        return $this->aksi($id, fn () => $this->inventaris->mintaKembali(Device::findOrFail($id), $data['reason'], $request->user(), $data['notes'] ?? null), 'Alat ditandai harus ditarik.');
    }

    public function cancelReturn(Request $request, int $id): RedirectResponse
    {
        return $this->aksi($id, fn () => $this->inventaris->batalTarik(Device::findOrFail($id), $request->user(), $request->input('notes')), 'Penarikan dibatalkan.');
    }

    public function receiveReturn(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['condition' => ['required', Rule::in(Device::CONDITIONS)], 'notes' => 'nullable|string|max:1000']);

        return $this->aksi($id, fn () => $this->inventaris->terimaKembali(Device::findOrFail($id), $data['condition'], $request->user(), $data['notes'] ?? null), 'Alat diterima kembali. Periksa lalu ubah status menjadi Tersedia / Perbaikan / Rusak.');
    }

    public function setStatus(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:available,maintenance,damaged,lost', 'notes' => 'nullable|string|max:1000']);

        return $this->aksi($id, fn () => $this->inventaris->ubahStatus(Device::findOrFail($id), $data['status'], $request->user(), $data['notes'] ?? null), 'Status alat diubah.');
    }

    public function withdrawals()
    {
        return view('pages.superadmin.hardware.withdrawals', ['items' => $this->baca->harusDitarik()]);
    }

    public function prices()
    {
        return view('pages.superadmin.hardware.prices', ['prices' => $this->baca->harga(), 'plans' => $this->baca->paket(), 'types' => DeviceType::withCount('devices')->orderBy('id')->get()]);
    }

    public function updatePrices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items'                  => 'required|array|min:1|max:100',
            'items.*.customer_type'  => 'required|in:school,company',
            'items.*.device_type_id' => 'required|integer|exists:hardware_device_types,id',
            'items.*.setup_fee'      => 'required|numeric|min:0|max:100000000',
            'items.*.monthly_fee'    => 'nullable|numeric|min:0|max:100000000',
            'items.*.free_months'    => 'nullable|integer|min:0|max:60',
        ]);
        $this->baca->simpanHarga($data['items'], $request->user()?->id);

        return back()->with('success', 'Harga hardware disimpan. Berlaku untuk penyerahan alat berikutnya; alat yang sudah diserahkan memakai harga saat diserahkan.');
    }

    public function planSolution(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['solution' => 'nullable|in:rfid,barcode']);
        $p = SubscriptionPlan::findOrFail($id);
        $this->baca->aturPaket($p, $data['solution'] ?? null);

        return back()->with('success', "Paket {$p->name}: " . ($p->solution ? 'khusus pelanggan ' . HardwareSolution::LABEL[$p->solution] : 'paket umum') . '.');
    }

    public function storeType(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code'          => 'required|string|max:40|alpha_dash|unique:hardware_device_types,code',
            'name'          => 'required|string|max:100',
            'customer_type' => 'nullable|in:school,company',
        ], [], ['code' => 'kode', 'name' => 'nama', 'customer_type' => 'untuk pelanggan']);
        $t = DeviceType::create($data + ['is_active' => true]);
        foreach (['school', 'company'] as $jenis) {
            if (!$t->customer_type || $t->customer_type === $jenis) {
                \App\Models\Hardware\Price::firstOrCreate(['customer_type' => $jenis, 'device_type_id' => $t->id], ['setup_fee' => 0, 'monthly_fee' => 0, 'free_months' => 0]);
            }
        }

        return back()->with('success', "Jenis alat {$t->name} ditambahkan. Atur harganya di tabel di bawah.");
    }

    public function customers(Request $request)
    {
        return view('pages.superadmin.hardware.customers', ['customers' => $this->baca->pelanggan($request->query('q'))]);
    }

    public function customerSolution(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['attendance_solution' => ['required', Rule::in(HardwareSolution::SOLUTIONS)]]);
        $c = Company::findOrFail($id);
        try {
            $this->baca->aturSolusi($c, $data['attendance_solution']);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Cara absen {$c->name}: " . HardwareSolution::LABEL[$data['attendance_solution']] . '.');
    }

    // =================================================================

    private function tautkanAlatSekolah(int $deviceId, int $schoolDeviceId): void
    {
        DB::transaction(function () use ($deviceId, $schoolDeviceId) {
            $d = Device::whereKey($deviceId)->lockForUpdate()->firstOrFail();
            $s = DB::table('school_devices')->where('id', $schoolDeviceId)->first(['id', 'company_id']);
            if (!$s || (int) $s->company_id !== (int) $d->company_id) {
                throw new DomainException('Alat sekolah yang dipilih bukan milik pelanggan ini.');
            }
            if (Device::where('school_device_id', $schoolDeviceId)->where('id', '!=', $d->id)->exists()) {
                throw new DomainException('Alat sekolah itu sudah ditautkan ke aset lain.');
            }
            $d->forceFill(['school_device_id' => $schoolDeviceId])->save();
        });
    }

    private function aksi(int $id, callable $fn, string $pesan): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException|InvalidArgumentException $e) {
            return redirect()->route('superadmin.hardware.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('superadmin.hardware.show', $id)->with('success', $pesan);
    }

    private function validasiAlat(Request $request, ?Device $d = null): array
    {
        return HardwareQuery::rapikanAlat($request->validate([
            'code'           => ['required', 'string', 'max:40', Rule::unique('hardware_devices', 'code')->ignore($d?->id)],
            'serial_number'  => ['nullable', 'string', 'max:100', Rule::unique('hardware_devices', 'serial_number')->ignore($d?->id)],
            'device_type_id' => 'required|integer|exists:hardware_device_types,id',
            'brand'          => 'nullable|string|max:100',
            'model'          => 'nullable|string|max:100',
            'purchase_cost'  => 'nullable|numeric|min:0|max:1000000000',
            'purchase_date'  => 'nullable|date',
            'condition'      => ['nullable', Rule::in(Device::CONDITIONS)],
            'notes'          => 'nullable|string|max:2000',
        ], [], ['code' => 'kode alat', 'serial_number' => 'nomor seri', 'device_type_id' => 'jenis alat', 'purchase_cost' => 'harga modal', 'purchase_date' => 'tanggal beli']), $d);
    }
}
