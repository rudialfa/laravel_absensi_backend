<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\DeviceTap;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolUnit;
use App\Services\School\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Perangkat RFID (ESP32) sekolah (tahap S4a-2).
 *
 *   GET  devices                    daftar perangkat + status online
 *   GET  devices/{id}               detail + 20 tap terakhir
 *   POST devices                    daftarkan perangkat; KODE + KUNCI RAHASIA ditampilkan SEKALI
 *   PUT  devices/{id}               ubah nama / mode / lokasi / unit / aktif
 *   POST devices/{id}/rotate-key    buat kunci rahasia baru (kunci lama langsung tidak berlaku; ditampilkan SEKALI)
 */
class SchoolDeviceController extends Controller
{
    use ResponsSekolah;

    public function __construct(private DeviceService $perangkat)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $q = SchoolDevice::query()->orderBy('name');
        if ($request->filled('mode')) {
            $q->where('mode', $request->query('mode'));
        }
        if ($request->has('active')) {
            $q->where('is_active', $request->boolean('active'));
        }

        return $this->ok($q->get()->map(fn (SchoolDevice $a) => $this->bentuk($a))->values());
    }

    public function show(int $id): JsonResponse
    {
        $alat = SchoolDevice::findOrFail($id);
        $data = $this->bentuk($alat);
        $data['recent_taps'] = DeviceTap::where('device_id', $alat->id)->orderByDesc('tapped_at')->orderByDesc('id')->limit(20)
            ->get(['id', 'uid', 'tapped_at', 'is_offline', 'result_code', 'message'])
            ->map(fn (DeviceTap $t) => [
                'id'          => $t->id,
                'uid'         => $t->uid,
                'tapped_at'   => $t->tapped_at,
                'is_offline'  => (bool) $t->is_offline,
                'result_code' => $t->result_code,
                'message'     => $t->message,
            ])->values();

        return $this->ok($data);
    }

    public function store(Request $request): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $this->validasi($request, true);
        [$alat, $kunci] = $this->perangkat->create($data);

        $hasil = $this->bentuk($alat);
        $hasil['api_key'] = $kunci;

        return $this->ok($hasil, 'Perangkat didaftarkan. Kunci rahasia hanya ditampilkan sekali; tulis ke ESP32 sekarang.', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $alat = SchoolDevice::findOrFail($id);
        $data = $this->validasi($request, false);
        if (isset($data['mode']) && $data['mode'] !== $alat->mode && $alat->mode === 'kegiatan') {
            // Perangkat yang berpindah dari mode kegiatan dilepas dari semua kegiatan
            \Illuminate\Support\Facades\DB::table('activity_devices')->where('school_device_id', $alat->id)->delete();
        }
        $alat->forceFill($data)->save();

        return $this->ok($this->bentuk($alat->fresh()), 'Perangkat diperbarui.');
    }

    public function rotateKey(Request $request, int $id): JsonResponse
    {
        $this->hanyaAdmin($request);
        $alat = SchoolDevice::findOrFail($id);
        $kunci = $this->perangkat->rotateKey($alat);

        return $this->ok(['id' => $alat->id, 'code' => $alat->code, 'api_key' => $kunci],
            'Kunci rahasia baru dibuat. Kunci lama tidak berlaku lagi; tulis kunci baru ke ESP32. Kunci hanya ditampilkan sekali.');
    }

    private function validasi(Request $request, bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';
        $data = $request->validate([
            'school_unit_id' => 'sometimes|nullable|integer',
            'name'           => "{$wajib}|string|max:100",
            'mode'           => ['sometimes', Rule::in(SchoolDevice::MODES)],
            'location'       => 'sometimes|nullable|string|max:150',
            'is_active'      => 'sometimes|boolean',
        ]);
        if (!empty($data['school_unit_id'])) {
            SchoolUnit::findOrFail($data['school_unit_id']);
        }

        return $data;
    }

    private function bentuk(SchoolDevice $a): array
    {
        return [
            'id'               => $a->id,
            'code'             => $a->code,
            'name'             => $a->name,
            'mode'             => $a->mode,
            'location'         => $a->location,
            'school_unit_id'   => $a->school_unit_id,
            'is_active'        => (bool) $a->is_active,
            'online'           => $a->isOnline(),
            'last_seen_at'     => $a->last_seen_at,
            'pending_taps'     => (int) $a->pending_taps,
            'firmware_version' => $a->firmware_version,
            'firmware_build'   => $a->firmware_build,
            'ota_channel'      => $a->ota_channel,
            'ota_status'       => $a->ota_status,
        ];
    }
}
