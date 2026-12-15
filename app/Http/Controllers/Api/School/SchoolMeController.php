<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolUnit;
use App\Services\School\SchoolQuota;
use App\Support\School\SchoolGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/school/v1/me - ringkasan konteks sekolah untuk aplikasi (tahap S4a).
 */
class SchoolMeController extends Controller
{
    use ResponsSekolah;

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $id = $this->lembagaId();
        $kuota = app(SchoolQuota::class);

        $tahun = AcademicYear::where('is_active', true)->orderByDesc('id')->first();
        $semester = $tahun ? $tahun->semesters()->where('is_active', true)->first() : null;

        return $this->ok([
            'user' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'role'  => $user->role,
            ],
            'sekolah' => [
                'id'          => $id,
                'name'        => $user->company->name,
                'is_boarding' => (bool) $user->company->is_boarding,
                'timezone'    => $user->company->timezone,
            ],
            'langganan'   => SchoolGate::status($id),
            'kuota_siswa' => [
                'aktif' => $kuota->jumlahSiswaAktif($id),
                'batas' => $kuota->batasSiswa($id),
                'sisa'  => $kuota->sisaSiswa($id),
            ],
            'unit' => SchoolUnit::orderBy('id')->get(['id', 'name', 'jenjang', 'is_boarding', 'is_active']),
            'tahun_ajaran_aktif' => $tahun ? $tahun->only(['id', 'name', 'start_date', 'end_date']) : null,
            'semester_aktif'     => $semester ? $semester->only(['id', 'number', 'name', 'start_date', 'end_date']) : null,
            'boleh_ubah'         => $user->role === 'admin',
        ]);
    }
}
