<?php

namespace App\Http\Controllers\Web\Akun;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Controller;
use App\Support\Web\ApiBridge;
use Illuminate\Http\Request;

/** C6: profil & password akun di web — disimpan oleh API yang sama dengan aplikasi HP (AuthController). */
class AkunProfilController extends Controller
{
    public function show(Request $request)
    {
        return view('pages.akun.profil', ['u' => $request->user()->fresh('company')]);
    }

    public function update(Request $request)
    {
        $u = $request->user();
        $d = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $u->id,
            'phone' => 'nullable|string|max:20',
            'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], ['image.max' => 'Foto maksimal 2 MB.', 'image.mimes' => 'Foto harus JPG atau PNG.'], ['name' => 'nama', 'phone' => 'nomor HP', 'image' => 'foto']);
        $request->replace(array_filter($d, fn ($v, $k) => $k !== 'image', ARRAY_FILTER_USE_BOTH));

        $h = ApiBridge::json(fn () => app()->call([app(AuthController::class), 'update']));

        return back()->with($h['ok'] ? 'success' : 'error', $h['ok'] ? 'Profil disimpan.' : ApiBridge::pesan($h, 'Profil gagal disimpan.'));
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ], ['new_password.confirmed' => 'Ulangi password baru tidak sama.', 'new_password.min' => 'Password baru minimal 6 karakter.'],
            ['current_password' => 'password lama', 'new_password' => 'password baru']);

        $h = ApiBridge::json(fn () => app()->call([app(AuthController::class), 'changePassword']));

        return back()->with($h['ok'] ? 'success' : 'error', $h['ok'] ? 'Password diganti.' : ApiBridge::pesan($h, 'Password gagal diganti.'));
    }
}
