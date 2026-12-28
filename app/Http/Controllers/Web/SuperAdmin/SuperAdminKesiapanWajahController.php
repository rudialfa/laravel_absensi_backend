<?php

namespace App\Http\Controllers\Web\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\CatatAplikasiWajah;
use App\Models\Company;
use App\Models\User;
use Carbon\Carbon;

/**
 * C19b: superadmin > Kesiapan wajah. Siapa saja HR (perusahaan) dan ustadz (pondok/TPQ) yang masih memakai aplikasi lama.
 * FACE_LEGACY_EMBEDDING boleh dimatikan bila 14 hari terakhir tidak ada lagi pemakaian aplikasi lama.
 */
class SuperAdminKesiapanWajahController extends Controller
{
    public const HARI = 14;

    public function index()
    {
        $batas = now()->subDays(self::HARI);
        $petugas = User::query()->whereIn('role', CatatAplikasiWajah::PERAN)->whereNotNull('company_id')
            ->get(['id', 'name', 'role', 'company_id', 'is_active', 'face_app_new_at', 'face_app_old_at']);
        $lembaga = Company::whereIn('id', $petugas->pluck('company_id')->unique())->get(['id', 'name', 'type', 'is_active'])->keyBy('id');

        $baris = $petugas->map(function ($u) use ($batas, $lembaga) {
            $baru = $u->face_app_new_at ? Carbon::parse($u->face_app_new_at) : null;
            $lama = $u->face_app_old_at ? Carbon::parse($u->face_app_old_at) : null;
            $status = $lama && $lama->gte($batas) ? 'lama' : ($baru ? 'baru' : 'belum');

            return (object) ['user' => $u, 'lembaga' => $lembaga->get($u->company_id), 'baru' => $baru, 'lama' => $lama, 'status' => $status];
        })->filter(fn ($b) => $b->lembaga)->sortBy(fn ($b) => [['lama' => 0, 'belum' => 1, 'baru' => 2][$b->status], $b->lembaga->name, $b->user->name])->values();

        $hitung = ['lama' => $baris->where('status', 'lama')->count(), 'baru' => $baris->where('status', 'baru')->count(), 'belum' => $baris->where('status', 'belum')->count()];

        return view('pages.c19.kesiapan-wajah', [
            'baris' => $baris,
            'hitung' => $hitung,
            'hari' => self::HARI,
            'legacy' => (bool) config('face.legacy_embedding', true),
            'siap' => $hitung['lama'] === 0 && $hitung['baru'] > 0,
        ]);
    }
}
