<?php

namespace App\Http\Controllers\Web\Pondok;

use App\Http\Controllers\Api\Ustadz\PesantrenSettingController;
use App\Http\Controllers\Api\Ustadz\PesantrenUstadzAttendanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Hr\Concerns\PakaiApi;
use App\Support\CompanySettings;
use Illuminate\Http\Request;

/**
 * W9b: pengaturan pondok (web ustadz): profil (lewat API ustadz yang sama), lokasi & radius absen + jam masuk / pulang
 * (lewat API absensi ustadz yang sama), dan hari kerja (dipakai laporan absensi: hari di luar hari kerja = libur).
 */
class PondokSettingController extends Controller
{
    use PakaiApi;

    public function index(Request $request)
    {
        $c = $request->user()->company->fresh();

        return view('pages.pondok.settings.index', ['c' => $c, 'hari' => CompanySettings::workDays($c), 'zona' => ['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura']]);
    }

    public function update(Request $request)
    {
        return $this->selesai($this->api($request, PesantrenSettingController::class, 'update', [], [
            'name' => $this->pilihan($request, 'name'), 'email' => $this->pilihan($request, 'email'), 'address' => $this->pilihan($request, 'address'),
            'city' => $this->pilihan($request, 'city'), 'timezone' => $this->pilihan($request, 'timezone'),
        ]), route('pondok.web.settings.index'), 'Profil pondok disimpan.');
    }

    public function attendance(Request $request)
    {
        $isi = ['latitude' => $this->pilihan($request, 'latitude'), 'longitude' => $this->pilihan($request, 'longitude'),
            'radius_km' => $this->pilihan($request, 'radius_km'), 'time_in' => $this->pilihan($request, 'time_in'), 'time_out' => $this->pilihan($request, 'time_out')];
        foreach (['time_in', 'time_out'] as $k) {
            if ($isi[$k] !== null) {
                $isi[$k] = substr($isi[$k], 0, 5);
            }
        }

        return $this->selesai($this->api($request, PesantrenUstadzAttendanceController::class, 'updateSettings', [], $isi),
            route('pondok.web.settings.index'), 'Lokasi & jam absen disimpan.');
    }

    public function workDays(Request $request)
    {
        $hari = array_values(array_intersect(array_map('intval', (array) $request->input('hari', [])), array_keys(CompanySettings::DAY_LABELS)));
        if (! $hari) {
            return back()->with('error', 'Pilih minimal satu hari kerja.');
        }
        CompanySettings::save($request->user()->company, $hari, null);

        return redirect()->route('pondok.web.settings.index')->with('success', 'Hari kerja disimpan: ' . CompanySettings::workDaysLabel($request->user()->company->fresh()) . '.');
    }
}
