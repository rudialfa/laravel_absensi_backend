<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\JamKerja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C16: jam kerja per hari (Senin-Minggu) - dipakai aplikasi HR & ustadz.
 *   GET|PUT /api/company/hr/attendances/work-hours      (HR perusahaan)
 *   GET|PUT /api/pesantren/attendances/work-hours        (ustadz pondok / TPQ)
 * Isian PUT: {"days": [{"day": 1..7, "is_work_day": true, "time_in": "08:00", "time_out": "16:00"}, ...]}
 * Jam kosong = memakai jam bawaan (Lokasi & jam absen).
 */
class JamKerjaController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $c = $request->user()->company;
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Lembaga tidak ditemukan.'], 422);
        }

        return response()->json(['status' => true, 'message' => 'Jam kerja per hari', 'data' => JamKerja::daftar($c)]);
    }

    public function update(Request $request): JsonResponse
    {
        $c = $request->user()->company;
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Lembaga tidak ditemukan.'], 422);
        }
        $request->validate([
            'days'               => ['required', 'array', 'min:1', 'max:7'],
            'days.*.day'         => ['required', 'integer', 'between:1,7'],
            'days.*.is_work_day' => ['nullable', 'boolean'],
            'days.*.time_in'     => ['nullable', 'string', 'max:8'],
            'days.*.time_out'    => ['nullable', 'string', 'max:8'],
        ], [
            'days.required' => 'Isi jam kerja per hari.',
            'days.*.day.between' => 'Hari harus angka 1 (Senin) sampai 7 (Minggu).',
        ]);
        try {
            JamKerja::simpan($c, (array) $request->input('days'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'errors' => ['days' => [$e->getMessage()]]], 422);
        }

        return response()->json(['status' => true, 'message' => 'Jam kerja per hari disimpan.', 'data' => JamKerja::daftar($c->fresh())]);
    }
}
