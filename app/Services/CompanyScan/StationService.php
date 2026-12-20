<?php

namespace App\Services\CompanyScan;

use App\Models\Company;
use App\Models\CompanyScan\ScanStation;
use App\Models\Hardware\Device;
use DomainException;
use Illuminate\Support\Str;

/**
 * H3: membuat stasiun scan & kuncinya. Kunci asli hanya dikembalikan sekali (saat dibuat / diganti);
 * yang disimpan hanya sha256-nya.
 */
class StationService
{
    /** @return array{0: ScanStation, 1: string} stasiun dan kunci asli */
    public function buat(Company $company, string $nama, string $jenis = 'kiosk', ?Device $alat = null, ?int $oleh = null): array
    {
        if ($company->type !== 'company') {
            throw new DomainException('Absen scan hanya untuk perusahaan (company).');
        }
        if (! array_key_exists($jenis, ScanStation::KINDS)) {
            throw new DomainException('Jenis stasiun tidak dikenal.');
        }
        if ($jenis === 'device') {
            if (! $alat) {
                throw new DomainException('Pilih alat scanner dari inventaris.');
            }
            $this->periksaAlat($alat, $company);
        }

        $kunci = self::kunciBaru();
        $st = ScanStation::create([
            'company_id' => $company->id, 'name' => trim($nama), 'kind' => $jenis,
            'hardware_device_id' => $jenis === 'device' ? $alat->id : null,
            'key_hash' => hash('sha256', $kunci), 'key_hint' => substr($kunci, 0, 8),
            'is_active' => true, 'created_by' => $oleh,
        ]);

        return [$st, $kunci];
    }

    /** Kunci lama langsung tidak berlaku. */
    public function gantiKunci(ScanStation $st): string
    {
        $kunci = self::kunciBaru();
        $st->forceFill(['key_hash' => hash('sha256', $kunci), 'key_hint' => substr($kunci, 0, 8)])->save();

        return $kunci;
    }

    public function cari(?string $kunci): ?ScanStation
    {
        $kunci = trim((string) $kunci);
        if (strlen($kunci) < 20 || strlen($kunci) > 80) {
            return null;
        }

        return ScanStation::where('key_hash', hash('sha256', $kunci))->first();
    }

    /** Alat harus scanner barcode yang sedang dipegang perusahaan itu dan belum dipakai stasiun lain. */
    public function periksaAlat(Device $alat, Company $company, ?int $kecualiStasiun = null): void
    {
        $alat->loadMissing('type');
        if (($alat->type->code ?? null) !== 'barcode_scanner') {
            throw new DomainException("Alat {$alat->code} bukan scanner barcode.");
        }
        if ((int) $alat->company_id !== (int) $company->id || ! in_array($alat->status, Device::DI_PELANGGAN, true)) {
            throw new DomainException("Alat {$alat->code} tidak sedang dipegang {$company->name}. Serahkan dulu lewat menu Hardware.");
        }
        $dipakai = ScanStation::where('hardware_device_id', $alat->id)->when($kecualiStasiun, fn ($q) => $q->whereKeyNot($kecualiStasiun))->exists();
        if ($dipakai) {
            throw new DomainException("Alat {$alat->code} sudah dipakai stasiun lain.");
        }
    }

    private static function kunciBaru(): string
    {
        return 'scn_' . Str::random(40);
    }
}
