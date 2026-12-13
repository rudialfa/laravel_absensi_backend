<?php

namespace App\Services\School;

use App\Models\School\Firmware;
use App\Models\School\SchoolDevice;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Firmware ESP32 untuk update jarak jauh (OTA), digabung dari versi praktek (tahap 6i).
 * Partisi ESP32 memakai slot aplikasi 0x1E0000 (1920 KB), jadi file .bin maksimal 1920 KB.
 */
class FirmwareService
{
    public const MAX_KB = 1920;

    /** Byte pertama file image aplikasi ESP32 selalu 0xE9. */
    private const MAGIC = "\xE9";

    private const FOLDER = 'firmwares';

    /** Simpan file .bin baru (belum aktif). $sumber = path file sementara hasil upload. */
    public function store(string $sumber, int $build, string $versi, string $channel = 'stable', ?string $catatan = null, ?int $olehUserId = null): Firmware
    {
        if (!is_file($sumber)) {
            throw new DomainException('File firmware tidak ditemukan.');
        }

        $ukuran = filesize($sumber);
        if ($ukuran <= 0 || $ukuran > self::MAX_KB * 1024) {
            throw new DomainException('Ukuran file .bin maksimal ' . self::MAX_KB . ' KB (sekarang ' . ceil($ukuran / 1024) . ' KB).');
        }

        $f = fopen($sumber, 'rb');
        $awal = fread($f, 1);
        fclose($f);
        if ($awal !== self::MAGIC) {
            throw new DomainException('File bukan firmware ESP32 yang valid (byte awal bukan 0xE9).');
        }

        $channel = strtolower(trim($channel)) ?: 'stable';
        if (!preg_match('/^[a-z0-9_-]{1,20}$/', $channel)) {
            throw new DomainException('Nama channel hanya huruf kecil, angka, - dan _.');
        }
        if (Firmware::where('channel', $channel)->where('build', $build)->exists()) {
            throw new DomainException("Build {$build} di channel {$channel} sudah ada.");
        }

        $relatif = self::FOLDER . "/{$channel}-{$build}-" . bin2hex(random_bytes(4)) . '.bin';
        File::ensureDirectoryExists(storage_path('app/' . self::FOLDER));
        File::copy($sumber, storage_path('app/' . $relatif));

        return Firmware::create([
            'build'       => $build,
            'version'     => mb_substr($versi, 0, 30),
            'channel'     => $channel,
            'is_active'   => false,
            'file_path'   => $relatif,
            'size'        => $ukuran,
            'md5'         => md5_file($sumber),
            'sha256'      => hash_file('sha256', $sumber),
            'notes'       => $catatan,
            'uploaded_by' => $olehUserId,
        ]);
    }

    /** Jadikan firmware ini satu-satunya yang aktif di channel-nya. */
    public function activate(Firmware $fw): void
    {
        DB::transaction(function () use ($fw) {
            Firmware::where('channel', $fw->channel)->whereKeyNot($fw->id)->update(['is_active' => false]);
            $fw->forceFill(['is_active' => true])->save();
        });
    }

    /** Firmware yang harus dipasang perangkat ini, atau null kalau sudah sesuai. */
    public function targetFor(SchoolDevice $alat): ?Firmware
    {
        $aktif = Firmware::where('channel', $alat->ota_channel ?: 'stable')->where('is_active', true)->first();

        if (!$aktif || $alat->firmware_build === null || (int) $aktif->build === (int) $alat->firmware_build) {
            return null;
        }

        return $aktif;
    }

    /** Catat hasil update yang dilaporkan perangkat (started / success / failed / skipped). */
    public function report(SchoolDevice $alat, string $status, ?string $pesan = null, ?int $build = null): void
    {
        if (!in_array($status, ['started', 'success', 'failed', 'skipped'], true)) {
            throw new \InvalidArgumentException("Status OTA '{$status}' tidak dikenal.");
        }

        $data = ['ota_status' => $status, 'ota_message' => $pesan ? mb_substr($pesan, 0, 255) : null, 'ota_at' => now()];
        if ($status === 'success' && $build !== null) {
            $data['firmware_build'] = $build;
        }

        $alat->forceFill($data)->saveQuietly();
    }

    /** Hapus firmware (file + baris). Firmware yang sedang aktif tidak boleh dihapus. */
    public function delete(Firmware $fw): void
    {
        if ($fw->is_active) {
            throw new DomainException('Firmware yang sedang aktif tidak boleh dihapus.');
        }
        File::delete($fw->fullPath());
        $fw->delete();
    }
}
