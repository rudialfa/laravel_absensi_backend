<?php

namespace App\Http\Controllers\Api\Company\Scan;

use App\Http\Controllers\Controller;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Services\CompanyScan\ScanService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * H3: API stasiun scan (kios web dan alat ESP32), header X-Station-Key.
 *   GET  /api/company/scan/v1/ping   status stasiun, waktu server, pengaturan
 *   POST /api/company/scan/v1/scan   satu scan { qr, scanned_at?, client_ref?, photo? }
 *   POST /api/company/scan/v1/batch  kiriman antrean offline { scans: [{ qr, scanned_at, client_ref }] } maks 100
 */
class ScanDeviceController extends Controller
{
    public function __construct(private ScanService $scan) {}

    public function ping(Request $request): JsonResponse
    {
        $st = $this->stasiun($request);
        $s = ScanSetting::untuk((int) $st->company_id);
        $alasan = $this->scan->alasanTutup($st);

        return response()->json([
            'ok' => true,
            'station' => ['id' => $st->id, 'name' => $st->name, 'kind' => $st->kind],
            'company' => $st->company?->name,
            'server_time' => now()->toIso8601String(),
            'server_ts' => now()->getTimestamp(), // C17: jam Unix untuk ESP32
            'device' => ['lamp' => $st->lamp_mode ?: 'mati'], // C19: lampu flash alat (mati/redup/terang)
            'timezone' => config('app.timezone'),
            'accepting' => $alasan === null,
            'reason' => $alasan,
            'message' => $alasan ? ScanService::ALASAN[$alasan] : 'Siap menerima scan.',
            'settings' => ['kiosk_photo' => (bool) $s->kiosk_photo && $st->kind === 'kiosk', 'min_out_minutes' => (int) $s->min_out_minutes],
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $d = $request->validate([
            'qr' => ['required', 'string', 'max:64'],
            'scanned_at' => ['nullable', 'date'],
            'client_ref' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'photo' => ['nullable', 'string', 'max:5000000'],
        ]);

        return response()->json($this->scan->proses(
            $this->stasiun($request), $d['qr'],
            ! empty($d['scanned_at']) ? Carbon::parse($d['scanned_at']) : null,
            $d['photo'] ?? null, $d['client_ref'] ?? null,
        ));
    }

    public function batch(Request $request): JsonResponse
    {
        $d = $request->validate([
            'scans' => ['required', 'array', 'min:1', 'max:100'],
            'scans.*.qr' => ['required', 'string', 'max:64'],
            'scans.*.scanned_at' => ['required', 'date'],
            'scans.*.client_ref' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);
        $st = $this->stasiun($request);

        $hasil = collect($d['scans'])->sortBy('scanned_at')->map(fn ($s) => ['client_ref' => $s['client_ref']]
            + $this->scan->proses($st, $s['qr'], Carbon::parse($s['scanned_at']), null, $s['client_ref']))->values();

        return response()->json(['ok' => true, 'count' => $hasil->count(), 'results' => $hasil]);
    }

    private function stasiun(Request $request): ScanStation
    {
        return $request->attributes->get('scan_station');
    }
}
