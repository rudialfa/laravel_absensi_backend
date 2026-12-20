<?php

namespace App\Http\Controllers\Web\School;

use App\Http\Controllers\Api\School\SchoolDeviceController as ApiAlat;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\School\Concerns\PakaiApiSekolah;
use App\Http\Controllers\Web\School\Concerns\TanggalSekolah;
use App\Models\School\DeviceTap;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolUnit;
use Illuminate\Http\Request;

/**
 * W5: alat RFID (ESP32) sekolah - daftar & status online, tap terakhir, daftarkan alat baru, ubah, ganti kunci.
 * Kode + kunci rahasia hanya ditampilkan SEKALI (sama seperti API); yang disimpan hanya hash-nya.
 */
class DeviceController extends Controller
{
    use PakaiApiSekolah, TanggalSekolah;

    public const MODE = ['gerbang' => 'Gerbang (absen harian)', 'kegiatan' => 'Kegiatan / ekskul', 'asrama' => 'Asrama'];

    public function index(Request $request)
    {
        return view('pages.school.devices.index', [
            'rows'  => SchoolDevice::with('unit:id,name')->orderBy('name')->get(),
            'units' => SchoolUnit::orderBy('id')->get(['id', 'name']),
            'ubah'  => $this->bolehUbah($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->hanyaAdmin($request);
        $h = $this->api($request, ApiAlat::class, 'store');
        if (! $h['ok']) {
            return back()->withInput()->with('error', $this->pesanApi($h, 'Alat gagal didaftarkan.'));
        }
        $d = $h['body']['data'];

        return redirect()->route('school.web.devices.show', $d['id'])
            ->with('kunci_alat', ['code' => $d['code'], 'api_key' => $d['api_key']])
            ->with('success', 'Alat didaftarkan. Kode & kunci rahasia hanya tampil sekali.');
    }

    public function show(Request $request, int $id)
    {
        $alat = SchoolDevice::with('unit:id,name')->findOrFail($id);
        $taps = DeviceTap::where('device_id', $alat->id)->with('cardable')->orderByDesc('tapped_at')->orderByDesc('id')->limit(50)->get();

        return view('pages.school.devices.show', [
            'a' => $alat, 'taps' => $taps, 'units' => SchoolUnit::orderBy('id')->get(['id', 'name']), 'tz' => $this->zonaSekolah(),
            'kunci' => session('kunci_alat'), 'ubah' => $this->bolehUbah($request),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $request->merge(['is_active' => $request->boolean('is_active')]);

        return $this->selesai($this->api($request, ApiAlat::class, 'update', ['id' => $id]), route('school.web.devices.show', $id), 'Alat diperbarui.');
    }

    public function rotate(Request $request, int $id)
    {
        $this->hanyaAdmin($request);
        $h = $this->api($request, ApiAlat::class, 'rotateKey', ['id' => $id]);
        if (! $h['ok']) {
            return back()->with('error', $this->pesanApi($h, 'Kunci gagal dibuat.'));
        }
        $d = $h['body']['data'];

        return redirect()->route('school.web.devices.show', $id)
            ->with('kunci_alat', ['code' => $d['code'], 'api_key' => $d['api_key']])
            ->with('success', 'Kunci rahasia baru dibuat; kunci lama tidak berlaku lagi.');
    }
}
