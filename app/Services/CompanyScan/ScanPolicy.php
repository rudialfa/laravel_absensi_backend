<?php

namespace App\Services\CompanyScan;

use App\Models\Company;
use App\Models\CompanyScan\ScanSetting;
use Illuminate\Http\JsonResponse;

/**
 * H3: aturan absen lewat HP untuk perusahaan yang memakai absen scan.
 * Berlaku hanya bila HR sudah MENGAKTIFKAN absen scan; perusahaan lain tidak berubah sama sekali.
 */
class ScanPolicy
{
    /** null = boleh; JsonResponse 422 = absen HP ditolak (wajib scan kartu). */
    public static function tolakAbsenHp(?Company $company, $dinasLuar): ?JsonResponse
    {
        if (! $company || $dinasLuar) {
            return null;
        }
        $s = ScanSetting::where('company_id', $company->id)->first();
        if (! $s || ! $s->enabled || $s->phone_mode !== 'dinas_luar') {
            return null;
        }

        return response()->json([
            'status'  => false,
            'code'    => 'scan_required',
            'message' => 'Absen di kantor memakai scan kartu nama di stasiun scan.',
            'hint'    => 'Absen lewat HP hanya untuk dinas luar yang sudah disetujui HR.',
        ], 422);
    }
}
