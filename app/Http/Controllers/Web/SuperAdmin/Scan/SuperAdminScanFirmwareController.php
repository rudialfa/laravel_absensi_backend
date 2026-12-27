<?php

namespace App\Http\Controllers\Web\SuperAdmin\Scan;

use App\Http\Controllers\Api\Company\Scan\ScanFirmwareController;
use App\Http\Controllers\Controller;
use App\Models\School\Firmware;
use App\Services\School\FirmwareService;
use DomainException;
use Illuminate\Http\Request;

/** C17: superadmin mengunggah / mengaktifkan / menghapus firmware alat scan QR (channel qr-cam). */
class SuperAdminScanFirmwareController extends Controller
{
    public function __construct(private FirmwareService $firmware) {}

    public function store(Request $request)
    {
        $d = $request->validate([
            'file' => ['required', 'file', 'max:' . FirmwareService::MAX_KB],
            'build' => ['required', 'integer', 'min:1', 'max:999999999'],
            'version' => ['required', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['file' => 'file .bin', 'build' => 'build', 'version' => 'versi', 'notes' => 'catatan']);

        try {
            $fw = $this->firmware->store($request->file('file')->getRealPath(), (int) $d['build'], trim($d['version']),
                ScanFirmwareController::CHANNEL, $d['notes'] ?? null, $request->user()->id);
            if ($request->boolean('activate')) {
                $this->firmware->activate($fw);
            }
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Firmware build {$fw->build} diunggah" . ($request->boolean('activate')
            ? ' dan AKTIF. Alat QR memperbarui diri saat sepi (cek tiap 1 jam).'
            : '. Belum aktif; tekan Aktifkan bila siap.'));
    }

    public function activate(int $id)
    {
        $fw = Firmware::where('channel', ScanFirmwareController::CHANNEL)->findOrFail($id);
        $this->firmware->activate($fw);

        return back()->with('success', "Firmware build {$fw->build} sekarang aktif untuk alat QR.");
    }

    public function destroy(int $id)
    {
        $fw = Firmware::where('channel', ScanFirmwareController::CHANNEL)->findOrFail($id);
        try {
            $this->firmware->delete($fw);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Firmware build {$fw->build} dihapus.");
    }
}
