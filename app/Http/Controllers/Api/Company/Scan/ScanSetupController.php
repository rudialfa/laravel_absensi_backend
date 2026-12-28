<?php

namespace App\Http\Controllers\Api\Company\Scan;

use App\Http\Controllers\Controller;
use App\Models\CompanyScan\ScanStation;
use App\Services\CompanyScan\KlaimAlat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C20: setup alat scan QR lewat QR.
 *   POST /api/company/hr/scan/stations/{id}/kode-setup   (HR, aplikasi)  -> kode sekali pakai 15 menit
 *   POST /api/company/scan/v1/klaim {code}               (alat, tanpa kunci) -> kunci stasiun baru
 */
class ScanSetupController extends Controller
{
    public function __construct(private KlaimAlat $klaim) {}

    public function kode(Request $request, int $id): JsonResponse
    {
        $st = ScanStation::where('company_id', (int) $request->user()->company_id)->find($id);
        if (! $st) {
            return response()->json(['status' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
        }
        if ($st->kind !== 'device') {
            return response()->json(['status' => false, 'message' => 'Kios web memakai kunci dari web HR, bukan QR setup.'], 422);
        }
        [$kode, $habis] = $this->klaim->buatKode($st, (int) $request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Kode setup dibuat. Berlaku ' . KlaimAlat::MENIT . ' menit, sekali pakai.',
            'data' => [
                'station_id' => $st->id,
                'station_name' => $st->name,
                'code' => $kode,
                'expires_at' => $habis->toIso8601String(),
                'minutes' => KlaimAlat::MENIT,
                'qr_prefix' => 'AQ1',
            ],
        ]);
    }

    public function tukar(Request $request): JsonResponse
    {
        $hasil = $this->klaim->tukar((string) $request->input('code'), $request->ip());
        if (! $hasil) {
            return response()->json(['ok' => false, 'code' => 'kode_salah', 'message' => 'Kode setup salah, kedaluwarsa, atau sudah dipakai. Buat QR baru di aplikasi HR.'], 422);
        }
        [$st, $kunci] = $hasil;

        return response()->json([
            'ok' => true,
            'key' => $kunci,
            'station' => ['id' => $st->id, 'name' => $st->name],
            'server_ts' => now()->getTimestamp(),
        ]);
    }
}
