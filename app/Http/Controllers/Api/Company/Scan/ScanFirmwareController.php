<?php

namespace App\Http\Controllers\Api\Company\Scan;

use App\Http\Controllers\Controller;
use App\Models\CompanyScan\ScanStation;
use App\Models\School\Firmware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C17: update firmware jarak jauh (OTA) untuk alat scan QR (ESP32-CAM). Header X-Station-Key (sama dengan scan).
 *   GET  /api/company/scan/v1/firmware               { update, build, version, size, md5, url }
 *   GET  /api/company/scan/v1/firmware/{id}/unduh    file .bin (hanya firmware yang aktif di channel alat)
 *   POST /api/company/scan/v1/firmware/laporan       { status: started|success|failed|skipped, build?, message? }
 * Kios web tidak pernah mendapat update.
 */
class ScanFirmwareController extends Controller
{
    public const CHANNEL = 'qr-cam';

    public const STATUS = ['started', 'success', 'failed', 'skipped'];

    public function cek(Request $request): JsonResponse
    {
        $st = $this->stasiun($request);
        $fw = $st->kind === 'device' ? $this->aktif($st) : null;
        $perlu = $fw !== null && $st->firmware_build !== null && (int) $fw->build !== (int) $st->firmware_build;

        return response()->json([
            'ok' => true,
            'update' => $perlu,
            'current_build' => $st->firmware_build,
            'server_ts' => now()->getTimestamp(),
        ] + ($perlu ? [
            'build' => (int) $fw->build,
            'version' => $fw->version,
            'size' => (int) $fw->size,
            'md5' => $fw->md5,
            'url' => '/api/company/scan/v1/firmware/' . $fw->id . '/unduh',
        ] : []));
    }

    public function unduh(Request $request, int $id)
    {
        $st = $this->stasiun($request);
        $fw = $st->kind === 'device' ? $this->aktif($st) : null;
        if (! $fw || (int) $fw->id !== $id || ! is_file($fw->fullPath())) {
            return response()->json(['ok' => false, 'code' => 'firmware_tidak_ada', 'message' => 'Firmware tidak tersedia untuk alat ini.'], 404);
        }

        return response()->download($fw->fullPath(), 'absen-qr-' . $fw->build . '.bin', ['Content-Type' => 'application/octet-stream']);
    }

    public function laporan(Request $request): JsonResponse
    {
        $d = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', self::STATUS)],
            'build' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'message' => ['nullable', 'string', 'max:255'],
        ]);
        $st = $this->stasiun($request);

        $isi = ['ota_status' => $d['status'], 'ota_message' => isset($d['message']) ? mb_substr($d['message'], 0, 255) : null, 'ota_at' => now()];
        if ($d['status'] === 'success' && isset($d['build'])) {
            $isi['firmware_build'] = (int) $d['build'];
        }
        $st->forceFill($isi)->saveQuietly();

        return response()->json(['ok' => true]);
    }

    private function aktif(ScanStation $st): ?Firmware
    {
        return Firmware::where('channel', $st->ota_channel ?: self::CHANNEL)->where('is_active', true)->first();
    }

    private function stasiun(Request $request): ScanStation
    {
        return $request->attributes->get('scan_station');
    }
}
