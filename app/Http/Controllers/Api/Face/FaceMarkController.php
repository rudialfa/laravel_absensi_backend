<?php

namespace App\Http\Controllers\Api\Face;

use App\Http\Controllers\Api\HrCompany\HrCompanyAttendanceController;
use App\Http\Controllers\Api\Ustadz\PesantrenUstadzAttendanceController;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\User;
use App\Support\FaceMatch;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C12a: tandai absen dengan scan wajah — wajah dicocokkan di SERVER (bukan di HP).
 *
 *   POST /api/pesantren/attendances/santri/mark-face          (ustadz -> santri pondoknya)
 *   POST /api/company/hr/attendances/employees/mark-face      (HR -> karyawan perusahaannya)
 *   body: face_embedding (192 angka dipisah koma, hasil kamera), latitude, longitude
 *
 * Server mencari santri / karyawan lembaga yang sama yang paling cocok (yang sudah selesai absen hari ini dilewati),
 * lalu menandai lewat method /mark yang sudah ada (radius, jam, telat, pulang cepat: aturan sama persis).
 * Jawaban sama dengan /mark, ditambah "match" (siapa yang cocok & jaraknya).
 */
class FaceMarkController extends Controller
{
    public function santri(Request $request): JsonResponse
    {
        return $this->tandai($request, 'santri', 'santri_id', 'Santri', fn () => app(PesantrenUstadzAttendanceController::class)->markSantriAttendance($request));
    }

    public function karyawan(Request $request): JsonResponse
    {
        return $this->tandai($request, 'employee', 'employee_id', 'Karyawan', fn () => app(HrCompanyAttendanceController::class)->markEmployeeAttendance($request));
    }

    private function tandai(Request $request, string $peran, string $kolomId, string $sebutan, callable $tandaiLama): JsonResponse
    {
        $request->validate([
            'face_embedding' => ['required'],
            'latitude'       => ['required', 'numeric', 'between:-90,90'],
            'longitude'      => ['required', 'numeric', 'between:-180,180'],
        ], ['face_embedding.required' => 'Data wajah dari kamera wajib dikirim.']);

        $probe = FaceMatch::parse($request->input('face_embedding'));
        if (! $probe) {
            return response()->json(['status' => false, 'success' => false, 'code' => 'DATA_WAJAH_RUSAK',
                'message' => 'Data wajah dari kamera tidak terbaca. Coba arahkan wajah lagi.'], 422);
        }

        $companyId = (int) $request->user()->company_id;
        $hariIni = Carbon::today()->toDateString();
        $absen = Attendance::where('company_id', $companyId)->whereDate('date', $hariIni)->get(['user_id', 'time_in', 'time_out'])->keyBy('user_id');

        $kandidat = User::query()->where('company_id', $companyId)->where('role', $peran)->whereNotNull('face_embedding')
            ->get(['id', 'name', 'face_embedding'])
            ->reject(fn ($u) => ($a = $absen->get($u->id)) && $a->time_in && $a->time_out);

        $hasil = FaceMatch::cari($probe, $kandidat->pluck('face_embedding', 'id'));
        if (! $hasil['cocok']) {
            return response()->json(['status' => false, 'success' => false, 'code' => 'WAJAH_TIDAK_DIKENAL',
                'message' => "Wajah tidak dikenali. Pastikan wajah terlihat jelas dan {$sebutan} sudah daftar wajah (yang sudah absen pulang hari ini tidak dicari lagi).",
                'data' => ['distance' => $hasil['distance']]], 422);
        }

        $orang = $kandidat->firstWhere('id', $hasil['id']);
        $a = $absen->get($orang->id);
        $request->merge([$kolomId => $orang->id, 'action' => $a && $a->time_in ? 'checkout' : 'checkin']);
        $request->attributes->set('face_matched', true);

        $res = $tandaiLama();
        $isi = $res->getData(true);
        $isi['match'] = ['user_id' => (int) $orang->id, 'name' => $orang->name, 'distance' => $hasil['distance'], 'action' => $request->input('action')];

        return response()->json($isi, $res->getStatusCode());
    }
}
