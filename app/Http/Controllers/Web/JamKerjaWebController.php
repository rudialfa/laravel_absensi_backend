<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\JamKerja;
use Illuminate\Http\Request;

/** C16: simpan jam kerja per hari dari web HR (Lokasi & Jam Absen) dan web pondok (Pengaturan). */
class JamKerjaWebController extends Controller
{
    public function simpan(Request $request)
    {
        $c = $request->user()->company;
        $hari = [];
        foreach (range(1, 7) as $n) {
            $hari[] = [
                'day' => $n,
                'is_work_day' => in_array((string) $n, array_map('strval', (array) $request->input('kerja', [])), true),
                'time_in' => (string) $request->input("masuk.{$n}", ''),
                'time_out' => (string) $request->input("pulang.{$n}", ''),
            ];
        }
        try {
            JamKerja::simpan($c, $hari);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Jam kerja per hari disimpan: ' . JamKerja::ringkas($c->fresh()) . '.');
    }
}
