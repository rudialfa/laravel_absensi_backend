<?php

namespace App\Http\Controllers\Web\Wali;

use App\Http\Controllers\Controller;
use App\Models\School\Guardian;
use App\Models\User;
use App\Services\School\GuardianActivationService;
use App\Support\School\AuditContext;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * C11: masuk & aktivasi wali murid lewat web — aturan sama dengan API wali (WaliAuthController):
 *   masuk     nomor HP + password (akun wali global)
 *   aktivasi  nomor HP + kode dari sekolah + password baru (atau password akun lama bila nomor sudah punya akun)
 * Web memakai sesi browser, jadi TIDAK membuat token aplikasi.
 */
class WaliMasukController extends Controller
{
    private const PESAN = [
        'phone.required'     => 'Nomor HP wajib diisi.',
        'password.required'  => 'Password wajib diisi.',
        'code.required'      => 'Kode aktivasi dari sekolah wajib diisi.',
        'password.min'       => 'Password baru minimal 8 karakter.',
        'password.confirmed' => 'Ulangi password tidak sama.',
    ];

    public function form(Request $request)
    {
        if ($this->sudahWali($request)) {
            return redirect()->route('wali.web.home');
        }

        return view('pages.wali.masuk');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone'    => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:100'],
        ], self::PESAN);

        try {
            $hp = Guardian::normalizePhone($data['phone']);
        } catch (InvalidArgumentException) {
            $hp = null;
        }
        $u = $hp ? $this->akunWali($hp) : null;

        if (! $u || ! Hash::check($data['password'], $u->password)) {
            return redirect()->route('wali.web.login.form')->withInput($request->only('phone'))->with('error', 'Nomor HP atau password salah.');
        }
        if (! $u->is_active) {
            return redirect()->route('wali.web.login.form')->withInput($request->only('phone'))->with('error', 'Akun wali ini dinonaktifkan. Hubungi sekolah.');
        }

        return $this->masukkan($request, $u, 'Selamat datang, ' . $u->name . '.');
    }

    public function aktivasiForm(Request $request)
    {
        if ($this->sudahWali($request)) {
            return redirect()->route('wali.web.home');
        }

        return view('pages.wali.aktivasi');
    }

    public function aktivasi(Request $request, GuardianActivationService $aktivasi)
    {
        $data = $request->validate([
            'phone'    => ['required', 'string', 'max:20'],
            'code'     => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:100'],
        ], self::PESAN);
        $kembali = fn (string $pesan) => redirect()->route('wali.web.activate.form')->withInput($request->only('phone', 'code'))->with('error', $pesan);

        try {
            $hp = Guardian::normalizePhone($data['phone']);
        } catch (InvalidArgumentException $e) {
            return $kembali($e->getMessage());
        }

        $ada = $this->akunWali($hp);
        if ($ada) {
            // Nomor ini sudah punya akun (mis. anak lain di sekolah lain): password lama wajib, tidak diganti.
            if (! Hash::check($data['password'], $ada->password)) {
                return $kembali('Nomor HP ini sudah punya akun wali. Masukkan password akun yang sudah ada.');
            }
        } else {
            $request->validate(['password' => ['min:8', 'confirmed']], self::PESAN);
        }

        try {
            $u = AuditContext::run('web', null, fn () => $aktivasi->activate($hp, $data['code'], $ada ? null : $data['password']));
        } catch (DomainException $e) {
            return $kembali($e->getMessage());
        }

        if (! $u->is_active) {
            return $kembali('Akun wali ini dinonaktifkan. Hubungi sekolah.');
        }

        return $this->masukkan($request, $u, 'Aktivasi berhasil. Data anak dari sekolah sudah tersambung ke akun Anda.');
    }

    public function keluar(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('wali.web.login.form')->with('success', 'Anda sudah keluar.');
    }

    // =================================================================

    private function masukkan(Request $request, User $u, string $pesan)
    {
        Auth::guard('web')->login($u, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('wali.web.home'))->with('success', $pesan);
    }

    private function sudahWali(Request $request): bool
    {
        $u = $request->user();

        return $u && $u->role === 'wali' && $u->company_id === null && $u->is_active;
    }

    private function akunWali(string $hp): ?User
    {
        return User::where('role', 'wali')->whereNull('company_id')->where('phone', $hp)->first();
    }
}
