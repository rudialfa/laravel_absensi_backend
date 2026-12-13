<?php

namespace App\Services\School;

use App\Models\School\SchoolDevice;
use Illuminate\Support\Str;

/** Mendaftarkan perangkat ESP32, membuat/mengganti kunci rahasia, dan memeriksa login perangkat. */
class DeviceService
{
    /** Huruf/angka yang tidak mirip satu sama lain, supaya kode perangkat mudah dibaca. */
    private const ALFABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Daftarkan perangkat baru di lembaga aktif (SchoolContext).
     *
     * @return array{0: SchoolDevice, 1: string} [perangkat, kunci rahasia ASLI - tampilkan SEKALI]
     */
    public function create(array $data): array
    {
        $kunci = $this->kunciBaru();

        $alat = new SchoolDevice();
        $alat->fill($data);
        $alat->forceFill([
            'code'         => $this->kodeBaru(),
            'api_key_hash' => hash('sha256', $kunci),
            'is_active'    => $data['is_active'] ?? true,
        ]);
        if (isset($data['company_id'])) {
            $alat->company_id = $data['company_id'];
        }
        $alat->save();
        $alat->refresh();

        return [$alat, $kunci];
    }

    /** Buat kunci rahasia baru (kunci lama langsung tidak berlaku). Kembalikan kunci asli. */
    public function rotateKey(SchoolDevice $alat): string
    {
        $kunci = $this->kunciBaru();
        $alat->forceFill(['api_key_hash' => hash('sha256', $kunci)])->save();

        return $kunci;
    }

    /** Cek kode + kunci dari ESP32. Mengembalikan perangkat kalau cocok dan aktif. */
    public function authenticate(?string $kode, ?string $kunci): ?SchoolDevice
    {
        if (!$kode || !$kunci) {
            return null;
        }

        $alat = SchoolDevice::query()
            ->withoutGlobalScope('school')
            ->where('code', strtoupper(trim($kode)))
            ->first();

        if (!$alat || !$alat->is_active || !hash_equals($alat->api_key_hash, hash('sha256', $kunci))) {
            return null;
        }

        return $alat;
    }

    /** Catat bahwa perangkat baru saja menghubungi server (+ info yang dilaporkannya). */
    public function touch(SchoolDevice $alat, ?string $ip = null, ?int $build = null, ?string $versi = null, ?int $antrean = null): void
    {
        $data = ['last_seen_at' => now(), 'last_ip' => $ip];
        if ($build !== null) {
            $data['firmware_build'] = $build;
        }
        if ($versi !== null) {
            $data['firmware_version'] = substr($versi, 0, 30);
        }
        if ($antrean !== null) {
            $data['pending_taps'] = max(0, $antrean);
        }

        $alat->forceFill($data)->saveQuietly();
    }

    private function kunciBaru(): string
    {
        return Str::random(40);
    }

    private function kodeBaru(): string
    {
        do {
            $kode = 'SD';
            for ($i = 0; $i < 6; $i++) {
                $kode .= self::ALFABET[random_int(0, strlen(self::ALFABET) - 1)];
            }
        } while (SchoolDevice::query()->withoutGlobalScope('school')->where('code', $kode)->exists());

        return $kode;
    }
}
