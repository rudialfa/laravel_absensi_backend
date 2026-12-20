<?php

namespace App\Services\Hardware;

use App\Models\Company;
use App\Models\Hardware\Assignment;
use App\Models\Hardware\Device;
use App\Models\Hardware\DeviceType;
use App\Models\Hardware\Price;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** H1: bacaan bersama untuk API & web superadmin (ringkasan, daftar alat, alat harus ditarik, harga, pelanggan). */
class HardwareQuery
{
    public function ringkasan(): array
    {
        $perStatus = Device::selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status');

        return [
            'total'            => (int) $perStatus->sum(),
            'per_status'       => collect(Device::STATUS)->mapWithKeys(fn ($s) => [$s => (int) ($perStatus[$s] ?? 0)])->all(),
            'at_customers'     => (int) Device::whereIn('status', Device::DI_PELANGGAN)->count(),
            'to_withdraw'      => (int) ($perStatus['return_requested'] ?? 0),
            'asset_value'      => (float) Device::whereNotIn('status', ['lost'])->sum('purchase_cost'),
            'customers'        => (int) Assignment::whereIn('status', Assignment::OPEN)->distinct('company_id')->count('company_id'),
            'setup_unpaid'     => (float) Assignment::whereIn('status', Assignment::OPEN)->whereNull('setup_paid_at')->sum('setup_fee'),
            'per_type'         => DeviceType::withCount(['devices', 'devices as at_customers' => fn ($q) => $q->whereIn('status', Device::DI_PELANGGAN)])
                ->orderBy('id')->get(['id', 'code', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'total' => $t->devices_count, 'at_customers' => $t->at_customers])->all(),
        ];
    }

    /** @param array<string, mixed> $f */
    public function daftarAlat(array $f): Builder
    {
        return Device::with(['type:id,name,code', 'company:id,name,type', 'currentAssignment'])
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('device_type_id', $t))
            ->when($f['company_id'] ?? null, fn ($q, $c) => $q->where('company_id', $c))
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%{$s}%")->orWhere('serial_number', 'like', "%{$s}%")
                ->orWhere('brand', 'like', "%{$s}%")->orWhere('model', 'like', "%{$s}%")))
            ->orderByRaw("FIELD(status, 'return_requested', 'assigned', 'active', 'returned', 'maintenance', 'available', 'damaged', 'lost')")
            ->orderBy('code');
    }

    /** Alat yang harus ditarik, dengan alasan & kontak pelanggan. */
    public function harusDitarik()
    {
        return Assignment::with(['device.type:id,name', 'company:id,name,type,address,city,email'])
            ->where('status', 'return_requested')->orderBy('return_requested_at')->get();
    }

    public function harga(): array
    {
        $tipe = DeviceType::orderBy('id')->get();
        $harga = Price::all()->keyBy(fn ($p) => $p->customer_type . ':' . $p->device_type_id);
        $baris = [];
        foreach (['school', 'company'] as $jenis) {
            foreach ($tipe as $t) {
                if ($t->customer_type && $t->customer_type !== $jenis) {
                    continue;
                }
                $p = $harga->get("{$jenis}:{$t->id}");
                $baris[] = [
                    'customer_type' => $jenis, 'device_type_id' => $t->id, 'device_type' => $t->name,
                    'setup_fee' => (float) ($p->setup_fee ?? 0), 'monthly_fee' => (float) ($p->monthly_fee ?? 0), 'free_months' => (int) ($p->free_months ?? 0),
                ];
            }
        }

        return $baris;
    }

    /** @param array<int, array<string, mixed>> $items */
    public function simpanHarga(array $items, ?int $oleh): void
    {
        DB::transaction(function () use ($items, $oleh) {
            foreach ($items as $b) {
                Price::updateOrCreate(
                    ['customer_type' => $b['customer_type'], 'device_type_id' => (int) $b['device_type_id']],
                    ['setup_fee' => (float) $b['setup_fee'], 'monthly_fee' => (float) ($b['monthly_fee'] ?? 0), 'free_months' => (int) ($b['free_months'] ?? 0), 'updated_by' => $oleh]
                );
            }
        });
    }

    public function paket()
    {
        return SubscriptionPlan::orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'slug', 'price', 'duration_days', 'is_free', 'is_active', 'company_type', 'solution']);
    }

    public function pelanggan(?string $cari = null)
    {
        $alat = Assignment::selectRaw('company_id, COUNT(*) n')->whereIn('status', Assignment::OPEN)->groupBy('company_id')->pluck('n', 'company_id');

        return Company::query()
            ->when($cari, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'attendance_solution', 'is_active'])
            ->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'type' => $c->type, 'is_active' => (bool) $c->is_active,
                'attendance_solution' => HardwareSolution::untuk($c),
                'devices' => (int) ($alat[$c->id] ?? 0),
                'subscription' => DB::table('company_subscriptions')->where('company_id', $c->id)->whereNull('deleted_at')->first(['status', 'expires_at']),
            ]);
    }

    public function aturSolusi(Company $c, string $solusi): void
    {
        if (!in_array($solusi, HardwareSolution::SOLUTIONS, true)) {
            throw new \InvalidArgumentException('Cara absen tidak dikenal.');
        }
        if ($solusi === 'rfid' && HardwareSolution::jenisPelanggan($c) === 'company') {
            throw new \DomainException('Hardware RFID untuk sekolah. Company memakai Barcode / QR.');
        }
        if ($solusi === 'barcode' && HardwareSolution::jenisPelanggan($c) === 'school') {
            throw new \DomainException('Hardware Barcode / QR untuk company. Sekolah memakai RFID.');
        }
        $c->forceFill(['attendance_solution' => $solusi])->save();
    }

    public function aturPaket(SubscriptionPlan $p, ?string $solusi): void
    {
        if ($solusi !== null && !in_array($solusi, ['rfid', 'barcode'], true)) {
            throw new \InvalidArgumentException('Pilihan paket: kosong (umum), rfid, atau barcode.');
        }
        $p->forceFill(['solution' => $solusi])->save();
    }

    /** Nilai bawaan isian alat: harga modal kosong = 0, kondisi kosong = tetap (alat lama) / baru (alat baru). */
    public static function rapikanAlat(array $data, ?Device $d = null): array
    {
        if (array_key_exists('purchase_cost', $data) && $data['purchase_cost'] === null) {
            $data['purchase_cost'] = 0;
        }
        if (empty($data['condition'])) {
            if ($d) {
                unset($data['condition']);
            } else {
                $data['condition'] = 'baru';
            }
        }

        return $data;
    }
}
