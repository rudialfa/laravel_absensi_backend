<?php

namespace App\Http\Controllers\Web\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * B1: Identitas Aplikasi - nama, tagline, logo, ikon, favicon, warna.
 * Berlaku untuk semua web (superadmin, HR, sekolah, pondok, website) dan aplikasi HP (lewat /api/public/branding).
 */
class SuperAdminBrandingController extends Controller
{
    public function show()
    {
        return view('pages.superadmin.branding.show', [
            'b'      => Brand::mentah(),
            'name'   => Brand::name(),
            'warna'  => Brand::WARNA,
            'gambar' => Brand::GAMBAR,
            'last'   => AuditLog::with('user:id,name')->whereIn('action', ['update_branding', 'reset_brand_colors'])->latest('id')->first(),
        ]);
    }

    public function update(Request $request)
    {
        $aturan = [
            'app_name'      => 'nullable|string|max:100',
            'brand_tagline' => 'nullable|string|max:160',
            'brand_logo'       => 'nullable|file|mimes:png,jpg,jpeg,webp|max:2048',
            'brand_logo_white' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:2048',
            'brand_icon'       => 'nullable|file|mimes:png|max:2048|dimensions:min_width=512,min_height=512,ratio=1/1',
            'brand_favicon'    => 'nullable|file|mimes:png|max:512|dimensions:min_width=32,min_height=32,ratio=1/1',
            'hapus'            => 'nullable|array',
            'hapus.*'          => [Rule::in(array_keys(Brand::GAMBAR))],
        ];
        foreach (array_keys(Brand::WARNA) as $k) {
            $aturan[$k] = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        }
        $label = ['app_name' => 'nama aplikasi', 'brand_tagline' => 'tagline'];
        foreach (Brand::GAMBAR as $k => $g) {
            $label[$k] = strtolower($g[0]);
        }
        foreach (Brand::WARNA as $k => $w) {
            $label[$k] = strtolower($w[1]);
        }
        $data = $request->validate($aturan, [
            'regex'      => ':Attribute harus berformat #RRGGBB, contoh #1E40AF.',
            'dimensions' => ':Attribute harus persegi dan cukup besar (ikon minimal 512 x 512 px, favicon minimal 32 x 32 px).',
        ], $label);

        $sebelum = Brand::mentah();
        $berubah = Brand::simpan($data);

        foreach ((array) ($data['hapus'] ?? []) as $k) {
            if (! $request->hasFile($k) && Brand::uploaded($k)) {
                Brand::hapusGambar($k);
                $berubah[] = "{$k} (dihapus)";
            }
        }
        foreach (array_keys(Brand::GAMBAR) as $k) {
            if ($request->hasFile($k)) {
                Brand::simpanGambar($k, $request->file($k));
                $berubah[] = $k;
            }
        }

        if (! $berubah) {
            return redirect()->route('superadmin.branding.show')->with('success', 'Tidak ada perubahan.');
        }

        $sesudah = Brand::mentah();
        AuditLog::record('update_branding', null, 'Identitas aplikasi diperbarui: ' . implode(', ', $berubah), [
            'before' => array_intersect_key($sebelum, array_flip(array_map(fn ($k) => explode(' ', $k)[0], $berubah))),
            'after'  => array_intersect_key($sesudah, array_flip(array_map(fn ($k) => explode(' ', $k)[0], $berubah))),
        ]);

        return redirect()->route('superadmin.branding.show')
            ->with('success', 'Identitas aplikasi disimpan. Web langsung berubah; aplikasi HP mengikuti saat dibuka berikutnya.');
    }

    public function resetColors()
    {
        $sebelum = Brand::colors();
        $berubah = Brand::resetWarna();
        if ($berubah) {
            AuditLog::record('reset_brand_colors', null, 'Warna aplikasi dikembalikan ke bawaan', ['before' => $sebelum, 'after' => Brand::colors()]);
        }

        return redirect()->route('superadmin.branding.show')
            ->with('success', $berubah ? 'Semua warna dikembalikan ke bawaan.' : 'Warna sudah memakai bawaan.');
    }
}
