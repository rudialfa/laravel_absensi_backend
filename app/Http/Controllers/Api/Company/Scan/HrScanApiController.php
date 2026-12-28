<?php

namespace App\Http\Controllers\Api\Company\Scan;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Services\CompanyScan\ScanService;
use App\Services\CompanyScan\StatusAlat;
use App\Support\LampuAlat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C19: kondisi alat scan untuk aplikasi HR.
 *   GET /api/company/hr/scan                         pengaturan ringkas, ringkasan hari ini, daftar stasiun + kondisi
 *   PUT /api/company/hr/scan/stations/{id}           { lamp_mode?: mati|redup|terang, is_active?: bool }
 * Pengaturan lain (aktifkan absen scan, mode QR, kios baru) tetap di web HR > Absen Scan.
 */
class HrScanApiController extends Controller
{
    public function __construct(private ScanService $scan) {}

    public function index(Request $request): JsonResponse
    {
        $cid = (int) $request->user()->company_id;
        $s = ScanSetting::untuk($cid);
        $hari = now()->toDateString();

        return response()->json([
            'status' => true,
            'message' => 'Kondisi alat scan',
            'data' => [
                'settings' => [
                    'enabled' => (bool) $s->enabled,
                    'qr_mode' => $s->qr_mode ?: 'kartu_dan_aplikasi',
                    'qr_mode_label' => ScanSetting::QR_MODES[$s->qr_mode ?: 'kartu_dan_aplikasi'] ?? '',
                    'alert_enabled' => $s->alert_enabled !== false,
                    'phone_mode' => $s->phone_mode,
                ],
                'today' => [
                    'date' => $hari,
                    'masuk' => Attendance::where('company_id', $cid)->whereDate('date', $hari)->where('in_method', 'qr')->count(),
                    'pulang' => Attendance::where('company_id', $cid)->whereDate('date', $hari)->where('out_method', 'qr')->count(),
                    'ditolak' => ScanLog::where('company_id', $cid)->where('result', 'ditolak')
                        ->whereBetween('scanned_at', [now()->startOfDay(), now()->endOfDay()])->count(),
                ],
                'lamp_modes' => LampuAlat::MODES,
                'stations' => ScanStation::with('company')->where('company_id', $cid)->orderBy('name')->get()->map(fn ($st) => $this->stasiun($st))->values(),
            ],
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $st = ScanStation::with('company')->where('company_id', (int) $request->user()->company_id)->find($id);
        if (! $st) {
            return response()->json(['status' => false, 'message' => 'Stasiun tidak ditemukan.'], 404);
        }
        $d = $request->validate([
            'lamp_mode' => ['nullable', 'string', 'in:' . implode(',', array_keys(LampuAlat::MODES))],
            'is_active' => ['nullable', 'boolean'],
        ], ['lamp_mode.in' => 'Pilihan lampu: mati, redup, atau terang.']);

        $isi = [];
        if (array_key_exists('lamp_mode', $d) && $d['lamp_mode'] !== null) {
            if ($st->kind !== 'device') {
                return response()->json(['status' => false, 'message' => 'Kios web tidak punya lampu.', 'errors' => ['lamp_mode' => ['Kios web tidak punya lampu.']]], 422);
            }
            $isi['lamp_mode'] = LampuAlat::rapikan($d['lamp_mode'], $st->lamp_mode);
        }
        if (array_key_exists('is_active', $d) && $d['is_active'] !== null) {
            $isi['is_active'] = (bool) $d['is_active'];
        }
        if ($isi) {
            $st->forceFill($isi)->save();
        }

        return response()->json(['status' => true, 'message' => 'Stasiun ' . $st->name . ' disimpan.', 'data' => $this->stasiun($st->fresh('company'))]);
    }

    private function stasiun(ScanStation $st): array
    {
        $alasan = $this->scan->alasanTutup($st);

        return [
            'id' => $st->id,
            'name' => $st->name,
            'kind' => $st->kind,
            'kind_label' => $st->kind === 'kiosk' ? 'Kios web' : 'Alat scan QR',
            'is_active' => (bool) $st->is_active,
            'online' => StatusAlat::online($st),
            'last_seen_at' => $st->last_seen_at?->toIso8601String(),
            'last_seen_human' => $st->last_seen_at ? $st->last_seen_at->diffForHumans() : 'belum pernah',
            'accepting' => $alasan === null,
            'message' => $alasan ? (ScanService::ALASAN[$alasan] ?? $alasan) : 'Siap menerima scan.',
            'battery_pct' => $st->battery_pct,
            'charging' => $st->charging,
            'firmware_version' => $st->firmware_version,
            'firmware_build' => $st->firmware_build,
            'pending_scans' => $st->pending_scans,
            'rssi' => $st->rssi,
            'lamp_mode' => $st->lamp_mode ?: 'mati',
            'ota_status' => $st->ota_status,
            'ota_at' => $st->ota_at?->toIso8601String(),
            'alert_offline' => $st->alert_offline_at !== null,
            'alert_battery' => $st->alert_battery_at !== null,
            'setup_pending' => \App\Services\CompanyScan\KlaimAlat::menunggu($st), // C20
            'claimed_at' => $st->claimed_at?->toIso8601String(),
        ];
    }
}
