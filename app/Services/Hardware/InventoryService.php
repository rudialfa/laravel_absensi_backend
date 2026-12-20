<?php

namespace App\Services\Hardware;

use App\Models\Company;
use App\Models\Hardware\Assignment;
use App\Models\Hardware\Device;
use App\Models\Hardware\DeviceLog;
use App\Models\Hardware\Price;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * H1: semua perubahan inventaris alat lewat sini (web superadmin, API superadmin, perintah otomatis).
 * Setiap perubahan: transaksi database + kunci baris alat + catatan riwayat.
 * Aturan utama: satu alat hanya dipegang satu pelanggan dalam satu waktu; data tidak pernah dihapus.
 */
class InventoryService
{
    /** @param array<string, mixed> $data */
    public function buat(array $data, ?User $oleh): Device
    {
        return DB::transaction(function () use ($data, $oleh) {
            $d = new Device();
            $d->fill($data);
            $d->status = 'available';
            $d->created_by = $oleh?->id;
            $d->save();
            $this->catat($d, 'created', null, 'available', $oleh, $data['notes'] ?? null);

            return $d;
        });
    }

    /** @param array<string, mixed> $data */
    public function ubah(Device $d, array $data, ?User $oleh): Device
    {
        return DB::transaction(function () use ($d, $data, $oleh) {
            $d = $this->kunci($d);
            $d->fill($data);
            $beda = array_keys($d->getDirty());
            $d->save();
            if ($beda) {
                $this->catat($d, 'updated', $d->status, $d->status, $oleh, null, ['fields' => $beda]);
            }

            return $d;
        });
    }

    /**
     * Serahkan alat ke pelanggan. Harga diambil dari tabel harga (jenis pelanggan + jenis alat),
     * boleh diubah khusus untuk penyerahan ini (mis. alat kedua tanpa biaya awal).
     *
     * @param array{setup_fee?: numeric|null, monthly_fee?: numeric|null, free_months?: int|null, assigned_at?: string|null, school_device_id?: int|null, notes?: string|null} $opsi
     */
    public function serahkan(Device $d, Company $c, array $opsi, ?User $oleh): Assignment
    {
        return DB::transaction(function () use ($d, $c, $opsi, $oleh) {
            $d = $this->kunci($d);
            if ($d->status !== 'available') {
                throw new DomainException("Alat {$d->code} tidak tersedia (status: {$d->statusLabel()}). Hanya alat berstatus Tersedia yang bisa diserahkan.");
            }
            if (!$c->is_active) {
                throw new DomainException("Pelanggan {$c->name} sedang dinonaktifkan.");
            }
            $tipe = $d->type;
            $jenis = HardwareSolution::jenisPelanggan($c);
            if ($tipe->customer_type && $tipe->customer_type !== $jenis) {
                throw new DomainException("{$tipe->name} hanya untuk pelanggan " . ($tipe->customer_type === 'school' ? 'sekolah' : 'company') . '.');
            }
            $harga = Price::where('customer_type', $jenis)->where('device_type_id', $tipe->id)->first();
            $tanggal = isset($opsi['assigned_at']) && $opsi['assigned_at'] ? Carbon::parse($opsi['assigned_at']) : now();
            $gratis = (int) ($opsi['free_months'] ?? $harga?->free_months ?? 0);

            $a = Assignment::create([
                'hardware_device_id' => $d->id,
                'company_id'         => $c->id,
                'status'             => 'assigned',
                'open_device_id'     => $d->id,
                'assigned_at'        => $tanggal,
                'setup_fee'          => (float) ($opsi['setup_fee'] ?? $harga?->setup_fee ?? 0),
                'monthly_fee'        => (float) ($opsi['monthly_fee'] ?? $harga?->monthly_fee ?? 0),
                'free_months'        => $gratis,
                'free_until'         => $tanggal->copy()->startOfDay()->addMonthsNoOverflow($gratis)->toDateString(),
                'notes'              => $opsi['notes'] ?? null,
                'created_by'         => $oleh?->id,
            ]);

            $sekolahAlat = null;
            if (!empty($opsi['school_device_id'])) {
                $sekolahAlat = $this->alatSekolah((int) $opsi['school_device_id'], $c, $d);
            }

            $dari = $d->status;
            $d->forceFill(['status' => 'assigned', 'company_id' => $c->id, 'current_assignment_id' => $a->id,
                'school_device_id' => $sekolahAlat])->save();
            $this->catat($d, 'assigned', $dari, 'assigned', $oleh, $opsi['notes'] ?? null,
                ['setup_fee' => (float) $a->setup_fee, 'monthly_fee' => (float) $a->monthly_fee, 'free_months' => $gratis], $a);

            return $a;
        });
    }

    public function aktifkan(Device $d, ?User $oleh, ?string $catatan = null): Assignment
    {
        return DB::transaction(function () use ($d, $oleh, $catatan) {
            [$d, $a] = $this->denganPenyerahan($d, ['assigned']);
            $a->forceFill(['status' => 'active', 'activated_at' => now()])->save();
            $d->forceFill(['status' => 'active'])->save();
            $this->catat($d, 'activated', 'assigned', 'active', $oleh, $catatan, null, $a);

            return $a;
        });
    }

    public function mintaKembali(Device $d, string $alasan, ?User $oleh, ?string $catatan = null): Assignment
    {
        if (!array_key_exists($alasan, Assignment::REASONS)) {
            throw new \InvalidArgumentException('Alasan penarikan tidak dikenal.');
        }

        return DB::transaction(function () use ($d, $alasan, $oleh, $catatan) {
            [$d, $a] = $this->denganPenyerahan($d, ['assigned', 'active']);
            $dari = $d->status;
            $a->forceFill(['status' => 'return_requested', 'return_requested_at' => now(), 'return_reason' => $alasan,
                'notes' => trim(($a->notes ? $a->notes . "\n" : '') . ($catatan ?? '')) ?: null])->save();
            $d->forceFill(['status' => 'return_requested'])->save();
            $this->catat($d, 'return_requested', $dari, 'return_requested', $oleh, $catatan, ['reason' => $alasan], $a);

            return $a;
        });
    }

    public function batalTarik(Device $d, ?User $oleh, ?string $catatan = null): Assignment
    {
        return DB::transaction(function () use ($d, $oleh, $catatan) {
            [$d, $a] = $this->denganPenyerahan($d, ['return_requested']);
            $ke = $a->activated_at ? 'active' : 'assigned';
            $a->forceFill(['status' => $ke, 'return_requested_at' => null, 'return_reason' => null])->save();
            $d->forceFill(['status' => $ke])->save();
            $this->catat($d, 'return_cancelled', 'return_requested', $ke, $oleh, $catatan, null, $a);

            return $a;
        });
    }

    /** Alat diterima kembali dari pelanggan. Penyerahan ditutup; alat menunggu diperiksa (status Sudah kembali). */
    public function terimaKembali(Device $d, string $kondisi, ?User $oleh, ?string $catatan = null): Assignment
    {
        if (!in_array($kondisi, Device::CONDITIONS, true)) {
            throw new \InvalidArgumentException('Kondisi alat tidak dikenal.');
        }

        return DB::transaction(function () use ($d, $kondisi, $oleh, $catatan) {
            [$d, $a] = $this->denganPenyerahan($d, Assignment::OPEN);
            $dari = $d->status;
            $a->forceFill(['status' => 'returned', 'open_device_id' => null, 'returned_at' => now(), 'return_condition' => $kondisi,
                'return_reason' => $a->return_reason ?? 'permintaan_pelanggan', 'closed_by' => $oleh?->id])->save();
            $this->lepasAlatSekolah($d);
            $d->forceFill(['status' => 'returned', 'condition' => $kondisi, 'company_id' => null, 'current_assignment_id' => null, 'school_device_id' => null])->save();
            $this->catat($d, 'returned', $dari, 'returned', $oleh, $catatan, ['condition' => $kondisi], $a);

            return $a;
        });
    }

    /**
     * Ubah status alat di gudang (tidak sedang dipegang pelanggan): available, maintenance, damaged, lost.
     * Bila alat masih di pelanggan dan dilaporkan rusak / hilang, penyerahan ikut ditutup dengan status itu.
     */
    public function ubahStatus(Device $d, string $status, ?User $oleh, ?string $catatan = null): Device
    {
        if (!in_array($status, ['available', 'maintenance', 'damaged', 'lost'], true)) {
            throw new \InvalidArgumentException('Status ini hanya bisa diubah lewat serah terima.');
        }

        return DB::transaction(function () use ($d, $status, $oleh, $catatan) {
            $d = $this->kunci($d);
            $dari = $d->status;
            if ($dari === $status) {
                throw new DomainException("Alat {$d->code} sudah berstatus {$d->statusLabel()}.");
            }

            if (in_array($dari, Device::DI_PELANGGAN, true)) {
                if (!in_array($status, ['damaged', 'lost'], true)) {
                    throw new DomainException("Alat {$d->code} masih di pelanggan. Terima kembali dulu sebelum diubah ke {$this->label($status)}.");
                }
                $a = $d->currentAssignment()->lockForUpdate()->first();
                if ($a) {
                    $a->forceFill(['status' => $status, 'open_device_id' => null, 'returned_at' => now(), 'closed_by' => $oleh?->id])->save();
                }
                $this->lepasAlatSekolah($d);
                $d->forceFill(['status' => $status, 'company_id' => null, 'current_assignment_id' => null, 'school_device_id' => null,
                    'condition' => $status === 'damaged' ? 'rusak' : $d->condition])->save();
                $this->catat($d, $status, $dari, $status, $oleh, $catatan, null, $a);

                return $d;
            }

            if ($status === 'available' && $d->condition === 'rusak') {
                throw new DomainException("Kondisi alat {$d->code} tercatat rusak. Ubah kondisinya dulu setelah diperbaiki.");
            }
            $d->forceFill(['status' => $status, 'condition' => $status === 'damaged' ? 'rusak' : $d->condition])->save();
            $this->catat($d, $status === 'lost' ? 'lost' : ($status === 'damaged' ? 'damaged' : 'status'), $dari, $status, $oleh, $catatan);

            return $d;
        });
    }

    /**
     * Langganan berakhir (lewat masa toleransi) dan tidak diperpanjang -> semua alat pelanggan itu harus ditarik.
     *
     * @return int jumlah alat yang ditandai
     */
    public function tandaiPenarikanLanggananBerakhir(?int $hanyaCompany = null): int
    {
        $ids = DB::table('hardware_assignments as a')
            ->join('company_subscriptions as s', 's.company_id', '=', 'a.company_id')
            ->whereIn('a.status', ['assigned', 'active'])
            ->where('s.status', 'expired')
            ->whereNull('s.deleted_at')
            ->when($hanyaCompany, fn ($q) => $q->where('a.company_id', $hanyaCompany))
            ->pluck('a.hardware_device_id');
        $n = 0;
        foreach ($ids as $id) {
            $this->mintaKembali(Device::findOrFail($id), 'langganan_berakhir', null, 'Otomatis: langganan berakhir dan tidak diperpanjang.');
            $n++;
        }

        return $n;
    }

    /**
     * Pelanggan membayar lagi -> penarikan otomatis karena langganan berakhir dibatalkan (alat belum diambil).
     *
     * @return int jumlah alat yang aktif kembali
     */
    public function batalkanPenarikanOtomatis(int $companyId): int
    {
        $ids = Assignment::where('company_id', $companyId)->where('status', 'return_requested')
            ->where('return_reason', 'langganan_berakhir')->pluck('hardware_device_id');
        foreach ($ids as $id) {
            $this->batalTarik(Device::findOrFail($id), null, 'Otomatis: langganan diperpanjang.');
        }

        return $ids->count();
    }

    // =================================================================

    private function kunci(Device $d): Device
    {
        return Device::whereKey($d->id)->lockForUpdate()->firstOrFail();
    }

    /** @return array{0: Device, 1: Assignment} */
    private function denganPenyerahan(Device $d, array $statusBoleh): array
    {
        $d = $this->kunci($d);
        $a = $d->current_assignment_id ? Assignment::whereKey($d->current_assignment_id)->lockForUpdate()->first() : null;
        if (!$a || !in_array($a->status, $statusBoleh, true)) {
            throw new DomainException("Alat {$d->code} berstatus {$d->statusLabel()}; aksi ini tidak bisa dilakukan.");
        }

        return [$d, $a];
    }

    private function alatSekolah(int $id, Company $c, Device $d): int
    {
        $s = DB::table('school_devices')->where('id', $id)->first(['id', 'company_id']);
        if (!$s || (int) $s->company_id !== (int) $c->id) {
            throw new DomainException('Alat sekolah yang dipilih bukan milik pelanggan ini.');
        }
        if (Device::where('school_device_id', $id)->where('id', '!=', $d->id)->exists()) {
            throw new DomainException('Alat sekolah itu sudah ditautkan ke aset lain.');
        }

        return $id;
    }

    /** Alat fisik kembali ke gudang -> kunci API alat sekolah yang terpasang ikut dinonaktifkan. */
    private function lepasAlatSekolah(Device $d): void
    {
        if ($d->school_device_id && Schema::hasColumn('school_devices', 'is_active')) {
            DB::table('school_devices')->where('id', $d->school_device_id)->update(['is_active' => false, 'updated_at' => now()]);
        }
    }

    private function label(string $s): string
    {
        return Device::STATUS_LABEL[$s] ?? $s;
    }

    private function catat(Device $d, string $aksi, ?string $dari, ?string $ke, ?User $oleh, ?string $catatan = null, ?array $data = null, ?Assignment $a = null): void
    {
        DeviceLog::create([
            'hardware_device_id'     => $d->id,
            'hardware_assignment_id' => $a?->id ?? $d->current_assignment_id,
            'company_id'             => $a?->company_id ?? $d->company_id,
            'action'                 => $aksi,
            'from_status'            => $dari,
            'to_status'              => $ke,
            'user_id'                => $oleh?->id,
            'notes'                  => $catatan,
            'data'                   => $data,
            'created_at'             => now(),
        ]);
    }
}
