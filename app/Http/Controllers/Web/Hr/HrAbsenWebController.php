<?php

namespace App\Http\Controllers\Web\Hr;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Web\AbsenWeb;
use Illuminate\Http\Request;

/** C7: HR menyalakan absen lewat web (selfie + GPS) — mati / semua karyawan / karyawan tertentu. */
class HrAbsenWebController extends Controller
{
    public function edit(Request $request)
    {
        $c = $request->user()->company;

        return view('pages.hr.c7.webabsen', [
            'mode' => AbsenWeb::mode($c), 'terpilih' => AbsenWeb::terpilih($c), 'pilihan' => AbsenWeb::MODE,
            'karyawan' => User::where('company_id', $c->id)->where('role', 'employee')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'department', 'position']),
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'mode' => 'required|in:' . implode(',', array_keys(AbsenWeb::MODE)),
            'karyawan' => 'nullable|array',
            'karyawan.*' => 'integer',
        ]);
        $ids = array_map('intval', (array) ($d['karyawan'] ?? []));
        if ($d['mode'] === 'selected' && ! $ids) {
            return back()->with('error', 'Pilih minimal satu karyawan, atau pilih "Semua karyawan".');
        }
        AbsenWeb::simpan($request->user()->company, $d['mode'], $ids, $request->user()->id);

        return back()->with('success', 'Pengaturan absen web disimpan: ' . AbsenWeb::MODE[$d['mode']] . ($d['mode'] === 'selected' ? ' (' . count($ids) . ' karyawan)' : '') . '.');
    }
}
