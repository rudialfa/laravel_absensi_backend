<?php

namespace App\Http\Controllers\Web\Tenant;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Web\ApiBridge;
use App\Support\Web\TenantHome;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * C4: daftar lembaga baru lewat web (perusahaan, sekolah, pondok / TPQ).
 * Disimpan oleh API yang SAMA dengan aplikasi HP (AuthController@registerOrganization), lalu admin langsung masuk
 * dan diarahkan ke halaman Langganan (mulai masa coba / pilih paket & bayar) sebelum dashboard.
 */
class DaftarController extends Controller
{
    public const JENIS = ['company' => 'Perusahaan / kantor', 'school' => 'Sekolah', 'pesantren' => 'Pondok pesantren / TPQ'];

    public function create(Request $request)
    {
        if ($request->user()) {
            return redirect(TenantHome::rumah($request->user()));
        }

        return view('pages.tenant.daftar', ['jenis' => self::JENIS, 'pilih' => array_key_exists((string) $request->query('jenis'), self::JENIS) ? $request->query('jenis') : 'company']);
    }

    public function store(Request $request)
    {
        // jebakan robot: isian tersembunyi harus kosong
        if (filled($request->input('situs_web'))) {
            return redirect()->route('daftar')->with('success', 'Terima kasih.');
        }

        $request->validate([
            'type' => 'required|in:company,school,pesantren',
            'org_name' => 'required|string|max:150',
            'org_email' => 'required|email|max:150',
            'address' => 'required|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_km' => 'required|numeric|between:0.01,50',
            'time_in' => 'required|date_format:H:i',
            'time_out' => 'required|date_format:H:i',
            'admin_name' => 'required|string|max:100',
            'admin_email' => 'required|email|max:150',
            'password' => 'required|string|min:8|confirmed',
            'setuju' => 'accepted',
        ], [
            'latitude.required' => 'Tentukan lokasi lembaga di peta (atau tekan "Pakai lokasi saya").',
            'longitude.required' => 'Tentukan lokasi lembaga di peta (atau tekan "Pakai lokasi saya").',
            'setuju.accepted' => 'Setujui syarat & kebijakan privasi untuk mendaftar.',
            'password.confirmed' => 'Ulangi password tidak sama.',
        ]);
        $request->merge(['is_boarding' => $request->input('type') === 'school' && $request->boolean('is_boarding')]);

        $hasil = ApiBridge::json(fn () => app()->call([app(AuthController::class), 'registerOrganization']));
        $admin = $hasil['ok'] ? User::find((int) ($hasil['body']['admin']['id'] ?? 0)) : null;
        if (! $admin) {
            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->with('error', ApiBridge::pesan($hasil, 'Pendaftaran gagal. Silakan coba lagi.'));
        }

        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route('langganan.index')
            ->with('success', 'Lembaga ' . $admin->company?->name . ' berhasil didaftarkan. Mulai masa coba atau pilih paket untuk mulai memakai aplikasi.');
    }
}
