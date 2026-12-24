<?php

namespace App\Http\Controllers\Web\Karyawan;

use App\Http\Controllers\Api\Employee\EmployeeAttendanceController;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Support\Web\AbsenWeb;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/**
 * C7: absen masuk / pulang karyawan lewat web — selfie dari kamera + lokasi GPS browser.
 * Hanya bila HR menyalakan absen web untuk karyawan ini. Disimpan oleh API absen yang SAMA dengan aplikasi HP
 * (radius kantor, dinas luar, shift, izin, telat, pulang cepat, wajib scan kartu bila HR mengaktifkannya); tercatat cara "web".
 */
class KaryawanAbsenController extends Controller
{
    public const CARA = 'web';

    private function api(string $metode): array
    {
        return ApiBridge::json(fn () => app()->call([app(EmployeeAttendanceController::class), $metode]));
    }

    public function show(Request $request)
    {
        if (! AbsenWeb::boleh($request->user())) {
            return redirect()->route('karyawan.home')->with('error', 'Absen lewat web belum dinyalakan HR untuk akun Anda. Silakan absen lewat aplikasi HP.');
        }
        $status = $this->api('isCheckedIn')['body'] ?? [];

        return view('pages.karyawan.absen', ['status' => $status, 'company' => $request->user()->company]);
    }

    public function store(Request $request)
    {
        if (! AbsenWeb::boleh($request->user())) {
            return redirect()->route('karyawan.home')->with('error', 'Absen lewat web belum dinyalakan HR untuk akun Anda.');
        }
        $d = $request->validate([
            'aksi' => 'required|in:masuk,pulang',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'photo' => 'required|string|min:100|max:8000000|starts_with:data:image/',
            'note' => 'nullable|string|max:500',
        ], [
            'latitude.required' => 'Lokasi belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'longitude.required' => 'Lokasi belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.',
            'photo.required' => 'Ambil foto selfie dulu.',
            'photo.min' => 'Ambil foto selfie dulu.',
            'photo.starts_with' => 'Foto tidak valid. Ambil ulang foto selfie.',
        ]);
        $request->replace(['latitude' => $d['latitude'], 'longitude' => $d['longitude'], 'photo' => $d['photo'], 'note' => $d['note'] ?? null]);

        $h = $this->api($d['aksi'] === 'masuk' ? 'checkIn' : 'checkOut');
        if (! $h['ok']) {
            $pesan = ApiBridge::pesan($h, 'Absen gagal.');
            if (! empty($h['body']['hint'])) {
                $pesan .= ' ' . $h['body']['hint'];
            }

            return redirect()->route('karyawan.absen')->with('error', $pesan);
        }

        $id = (int) ($h['body']['data']['id'] ?? 0);
        if ($id) { // catat bahwa absen ini lewat web (aplikasi HP = kosong, scan kartu = qr, ditandai HR = hr_web)
            Attendance::whereKey($id)->update([$d['aksi'] === 'masuk' ? 'in_method' : 'out_method' => self::CARA]);
        }

        return redirect()->route('karyawan.home')->with('success', ApiBridge::pesan($h, 'Absen tercatat.'));
    }
}
