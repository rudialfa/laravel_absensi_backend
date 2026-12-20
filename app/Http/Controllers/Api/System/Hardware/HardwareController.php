<?php

namespace App\Http\Controllers\Api\System\Hardware;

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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * H1: API superadmin inventaris & sewa hardware.   Prefix: /api/system/hardware   (auth:sanctum, context:system,superadmin)
 */
class HardwareController extends Controller
{
    public function __construct(private InventoryService $inventaris, private HardwareQuery $baca) {}

    public function summary(): JsonResponse
    {
        return $this->ok($this->baca->ringkasan());
    }

    // ------------------------------------------------------------- jenis alat

    public function types(): JsonResponse
    {
        return $this->ok(DeviceType::withCount('devices')->orderBy('id')->get());
    }

    public function storeType(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code'          => 'required|string|max:40|alpha_dash|unique:hardware_device_types,code',
            'name'          => 'required|string|max:100',
            'customer_type' => 'nullable|in:school,company',
        ]);

        return $this->ok(DeviceType::create($data + ['is_active' => true]), 'Jenis alat ditambahkan.', 201);
    }

    public function updateType(Request $request, int $id): JsonResponse
    {
        $t = DeviceType::findOrFail($id);
        $data = $request->validate([
            'name'          => 'sometimes|required|string|max:100',
            'customer_type' => 'sometimes|nullable|in:school,company',
            'is_active'     => 'sometimes|boolean',
        ]);
        $t->update($data);

        return $this->ok($t->fresh(), 'Jenis alat diperbarui.');
    }

    // ------------------------------------------------------------- alat

    public function devices(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(Device::STATUS)], 'type' => 'nullable|integer', 'company_id' => 'nullable|integer', 'q' => 'nullable|string|max:100']);
        $hal = $this->baca->daftarAlat($request->only(['status', 'type', 'company_id', 'q']))->paginate(min(100, max(1, (int) $request->query('per_page', 25))));

        return response()->json([
            'success' => true,
            'data'    => collect($hal->items())->map(fn (Device $d) => $this->bentukAlat($d))->values(),
            'meta'    => ['current_page' => $hal->currentPage(), 'last_page' => $hal->lastPage(), 'total' => $hal->total()],
        ]);
    }

    public function storeDevice(Request $request): JsonResponse
    {
        $d = $this->inventaris->buat($this->validasiAlat($request), $request->user());

        return $this->ok($this->bentukAlat($d->fresh(['type', 'company'])), "Alat {$d->code} dicatat.", 201);
    }

    public function showDevice(int $id): JsonResponse
    {
        $d = Device::with(['type', 'company:id,name,type', 'currentAssignment', 'schoolDevice:id,code,name,mode'])->findOrFail($id);

        return $this->ok($this->bentukAlat($d) + [
            'school_device' => $d->schoolDevice ? $d->schoolDevice->only(['id', 'code', 'name', 'mode']) : null,
            'assignments'   => $d->assignments()->with('company:id,name')->orderByDesc('id')->get()->map(fn (Assignment $a) => $this->bentukPenyerahan($a))->values(),
            'logs'          => DeviceLog::with(['user:id,name', 'company:id,name'])->where('hardware_device_id', $d->id)->orderByDesc('id')->limit(200)->get()
                ->map(fn (DeviceLog $l) => [
                    'at' => $l->created_at?->toIso8601String(), 'action' => $l->action, 'label' => DeviceLog::ACTION_LABEL[$l->action] ?? $l->action,
                    'from' => $l->from_status, 'to' => $l->to_status, 'company' => $l->company?->name, 'by' => $l->user?->name ?? 'Sistem',
                    'notes' => $l->notes, 'data' => $l->data,
                ])->values(),
        ]);
    }

    public function updateDevice(Request $request, int $id): JsonResponse
    {
        $d = Device::findOrFail($id);
        $d = $this->inventaris->ubah($d, $this->validasiAlat($request, $d), $request->user());

        return $this->ok($this->bentukAlat($d->fresh(['type', 'company'])), 'Data alat diperbarui.');
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'company_id'       => 'required|integer|exists:companies,id',
            'setup_fee'        => 'nullable|numeric|min:0|max:100000000',
            'monthly_fee'      => 'nullable|numeric|min:0|max:100000000',
            'free_months'      => 'nullable|integer|min:0|max:60',
            'assigned_at'      => 'nullable|date',
            'school_device_id' => 'nullable|integer',
            'notes'            => 'nullable|string|max:1000',
        ]);

        return $this->aksi(function () use ($data, $id, $request) {
            $a = $this->inventaris->serahkan(Device::findOrFail($id), Company::findOrFail($data['company_id']), $data, $request->user());

            return $this->ok($this->bentukPenyerahan($a->fresh('company')), 'Alat diserahkan ke pelanggan.', 201);
        });
    }

    public function activate(Request $request, int $id): JsonResponse
    {
        return $this->aksi(fn () => $this->ok($this->bentukPenyerahan($this->inventaris->aktifkan(Device::findOrFail($id), $request->user(), $request->input('notes'))->fresh('company')), 'Alat aktif dipakai pelanggan.'));
    }

    public function requestReturn(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(Assignment::REASONS))], 'notes' => 'nullable|string|max:1000']);

        return $this->aksi(fn () => $this->ok($this->bentukPenyerahan($this->inventaris->mintaKembali(Device::findOrFail($id), $data['reason'], $request->user(), $data['notes'] ?? null)->fresh('company')), 'Alat ditandai harus ditarik.'));
    }

    public function cancelReturn(Request $request, int $id): JsonResponse
    {
        return $this->aksi(fn () => $this->ok($this->bentukPenyerahan($this->inventaris->batalTarik(Device::findOrFail($id), $request->user(), $request->input('notes'))->fresh('company')), 'Penarikan dibatalkan.'));
    }

    public function receiveReturn(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['condition' => ['required', Rule::in(Device::CONDITIONS)], 'notes' => 'nullable|string|max:1000']);

        return $this->aksi(fn () => $this->ok($this->bentukPenyerahan($this->inventaris->terimaKembali(Device::findOrFail($id), $data['condition'], $request->user(), $data['notes'] ?? null)->fresh('company')), 'Alat diterima kembali.'));
    }

    public function setStatus(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['status' => 'required|in:available,maintenance,damaged,lost', 'notes' => 'nullable|string|max:1000']);

        return $this->aksi(fn () => $this->ok($this->bentukAlat($this->inventaris->ubahStatus(Device::findOrFail($id), $data['status'], $request->user(), $data['notes'] ?? null)->fresh(['type', 'company'])), 'Status alat diubah.'));
    }

    public function withdrawals(): JsonResponse
    {
        return $this->ok($this->baca->harusDitarik()->map(fn (Assignment $a) => $this->bentukPenyerahan($a) + [
            'device' => $a->device ? ['id' => $a->device->id, 'code' => $a->device->code, 'type' => $a->device->type?->name, 'serial_number' => $a->device->serial_number] : null,
        ])->values());
    }

    // ------------------------------------------------------------- harga, paket, pelanggan

    public function prices(): JsonResponse
    {
        return $this->ok(['prices' => $this->baca->harga(), 'plans' => $this->baca->paket()]);
    }

    public function updatePrices(Request $request): JsonResponse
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

        return $this->ok($this->baca->harga(), 'Harga hardware disimpan. Berlaku untuk penyerahan alat berikutnya.');
    }

    public function planSolution(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['solution' => 'nullable|in:rfid,barcode']);
        $p = SubscriptionPlan::findOrFail($id);

        return $this->aksi(function () use ($p, $data) {
            $this->baca->aturPaket($p, $data['solution'] ?? null);

            return $this->ok($p->fresh()->only(['id', 'name', 'solution']), 'Paket diperbarui.');
        });
    }

    public function customers(Request $request): JsonResponse
    {
        return $this->ok($this->baca->pelanggan($request->query('q')));
    }

    public function customerSolution(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['attendance_solution' => ['required', Rule::in(HardwareSolution::SOLUTIONS)]]);
        $c = Company::findOrFail($id);

        return $this->aksi(function () use ($c, $data) {
            $this->baca->aturSolusi($c, $data['attendance_solution']);

            return $this->ok(['id' => $c->id, 'name' => $c->name, 'attendance_solution' => $c->fresh()->attendance_solution], 'Cara absen pelanggan diperbarui.');
        });
    }

    // =================================================================

    private function validasiAlat(Request $request, ?Device $d = null): array
    {
        return \App\Services\Hardware\HardwareQuery::rapikanAlat($request->validate([
            'code'           => ['required', 'string', 'max:40', Rule::unique('hardware_devices', 'code')->ignore($d?->id)],
            'serial_number'  => ['nullable', 'string', 'max:100', Rule::unique('hardware_devices', 'serial_number')->ignore($d?->id)],
            'device_type_id' => 'required|integer|exists:hardware_device_types,id',
            'brand'          => 'nullable|string|max:100',
            'model'          => 'nullable|string|max:100',
            'purchase_cost'  => 'nullable|numeric|min:0|max:1000000000',
            'purchase_date'  => 'nullable|date',
            'condition'      => ['nullable', Rule::in(Device::CONDITIONS)],
            'notes'          => 'nullable|string|max:2000',
        ]), $d);
    }

    private function aksi(callable $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (DomainException|InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    private function ok($data, string $pesan = 'OK', int $kode = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $pesan, 'data' => $data], $kode);
    }

    private function bentukAlat(Device $d): array
    {
        return [
            'id'             => $d->id,
            'code'           => $d->code,
            'serial_number'  => $d->serial_number,
            'type'           => $d->type ? ['id' => $d->type->id, 'name' => $d->type->name, 'code' => $d->type->code] : null,
            'brand'          => $d->brand,
            'model'          => $d->model,
            'purchase_cost'  => (float) $d->purchase_cost,
            'purchase_date'  => $d->purchase_date?->toDateString(),
            'status'         => $d->status,
            'status_label'   => $d->statusLabel(),
            'condition'      => $d->condition,
            'company'        => $d->company ? ['id' => $d->company->id, 'name' => $d->company->name, 'type' => $d->company->type] : null,
            'assigned_at'    => $d->currentAssignment?->assigned_at?->toDateString(),
            'notes'          => $d->notes,
        ];
    }

    private function bentukPenyerahan(Assignment $a): array
    {
        return [
            'id'                  => $a->id,
            'device_id'           => $a->hardware_device_id,
            'company'             => $a->company ? ['id' => $a->company->id, 'name' => $a->company->name] : null,
            'status'              => $a->status,
            'assigned_at'         => $a->assigned_at?->toDateString(),
            'activated_at'        => $a->activated_at?->toDateString(),
            'return_requested_at' => $a->return_requested_at?->toDateString(),
            'return_reason'       => $a->return_reason,
            'return_reason_label' => $a->return_reason ? (Assignment::REASONS[$a->return_reason] ?? $a->return_reason) : null,
            'returned_at'         => $a->returned_at?->toDateString(),
            'return_condition'    => $a->return_condition,
            'setup_fee'           => (float) $a->setup_fee,
            'setup_paid_at'       => $a->setup_paid_at?->toDateString(),
            'monthly_fee'         => (float) $a->monthly_fee,
            'free_until'          => $a->free_until?->toDateString(),
            'billed_until'        => $a->billed_until?->toDateString(),
            'notes'               => $a->notes,
        ];
    }
}
