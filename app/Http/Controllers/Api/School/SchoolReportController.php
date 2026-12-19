<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\AuditLog;
use App\Models\School\SchoolStaff;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\AuditService;
use App\Services\School\ReportService;
use App\Support\School\SpreadsheetWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Laporan absensi & riwayat perubahan data (tahap S4a-3).
 * Semua laporan menerima ?from=Y-m-d&to=Y-m-d (maks. 366 hari); tambahkan ?format=xlsx untuk mengunduh Excel.
 *
 *   GET reports/students     rekap per siswa (class_id, unit_id)
 *   GET reports/classes      rekap per kelas (academic_year_id, unit_id)
 *   GET reports/staff        rekap pegawai
 *   GET reports/activities   rekap kegiatan (activity_id)
 *   GET reports/dormitories  rekap asrama (dormitory_id)
 *   GET students/{id}/history    riwayat perubahan data siswa (biodata, absensi, izin, kartu, ...)
 *   GET staff/{userId}/history   riwayat perubahan data pegawai
 */
class SchoolReportController extends Controller
{
    use ResponsSekolah;

    private const JUDUL = [
        'students'    => 'rekap_siswa',
        'classes'     => 'rekap_kelas',
        'staff'       => 'rekap_pegawai',
        'activities'  => 'rekap_kegiatan',
        'dormitories' => 'rekap_asrama',
    ];

    public function __construct(private ReportService $laporan, private AuditService $audit)
    {
    }

    public function students(Request $request)
    {
        $d = $this->rentang($request, ['class_id' => 'sometimes|nullable|integer', 'unit_id' => 'sometimes|nullable|integer']);

        return $this->kirim($request, 'students', $d, $this->laporan->studentRecap($this->lembagaId(), $d['from'], $d['to'], $d['class_id'] ?? null, $d['unit_id'] ?? null));
    }

    public function classes(Request $request)
    {
        $d = $this->rentang($request, ['academic_year_id' => 'sometimes|nullable|integer', 'unit_id' => 'sometimes|nullable|integer']);

        return $this->kirim($request, 'classes', $d, $this->laporan->classRecap($this->lembagaId(), $d['from'], $d['to'], $d['academic_year_id'] ?? null, $d['unit_id'] ?? null));
    }

    public function staff(Request $request)
    {
        $d = $this->rentang($request);

        return $this->kirim($request, 'staff', $d, $this->laporan->staffRecap($this->lembagaId(), $d['from'], $d['to']));
    }

    public function activities(Request $request)
    {
        $d = $this->rentang($request, ['activity_id' => 'sometimes|nullable|integer']);

        return $this->kirim($request, 'activities', $d, $this->laporan->activityRecap($this->lembagaId(), $d['from'], $d['to'], $d['activity_id'] ?? null));
    }

    public function dormitories(Request $request)
    {
        $d = $this->rentang($request, ['dormitory_id' => 'sometimes|nullable|integer']);

        return $this->kirim($request, 'dormitories', $d, $this->laporan->dormRecap($this->lembagaId(), $d['from'], $d['to'], $d['dormitory_id'] ?? null));
    }

    public function studentHistory(int $id)
    {
        $siswa = Student::withTrashed()->findOrFail($id);

        return $this->ok($this->riwayat($this->audit->riwayatOrang($siswa, $this->lembagaId())));
    }

    public function staffHistory(int $userId)
    {
        $u = User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->findOrFail($userId);

        return $this->ok($this->riwayat($this->audit->riwayatOrang($u, $this->lembagaId())));
    }

    // ============================================================
    // PEMBANTU
    // ============================================================

    private function rentang(Request $request, array $tambahan = []): array
    {
        return $request->validate([
            'from'   => 'required|date_format:Y-m-d',
            'to'     => 'required|date_format:Y-m-d',
            'format' => 'sometimes|in:json,xlsx',
        ] + $tambahan);
    }

    /** Kolom berawalan "_" adalah id internal: di JSON diganti "id", di Excel dibuang. */
    private function kirim(Request $request, string $jenis, array $d, array $baris)
    {
        if (($d['format'] ?? 'json') === 'xlsx') {
            $bersih = array_map(fn ($r) => array_filter($r, fn ($k) => !str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY), $baris);
            if (!$bersih) {
                $bersih = [['keterangan' => 'Tidak ada data pada rentang ini']];
            }
            $folder = storage_path('app/tmp_laporan');
            if (!is_dir($folder)) {
                mkdir($folder, 0775, true);
            }
            $nama = self::JUDUL[$jenis] . "_{$d['from']}_{$d['to']}.xlsx";
            $path = SpreadsheetWriter::write($folder . DIRECTORY_SEPARATOR . Str::random(10) . '_' . $nama, $bersih, Str::limit(self::JUDUL[$jenis], 30, ''));

            return response()->download($path, $nama)->deleteFileAfterSend(true);
        }

        return $this->ok([
            'from' => $d['from'],
            'to'   => $d['to'],
            'rows' => array_map(function ($r) {
                $id = $r['_id'] ?? null;
                $r = array_filter($r, fn ($k) => !str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY);

                return $id !== null ? ['id' => $id] + $r : $r;
            }, $baris),
        ]);
    }

    private function riwayat($log): array
    {
        return $log->map(fn (AuditLog $l) => [
            'id'         => $l->id,
            'waktu'      => $l->created_at,
            'peristiwa'  => $l->event,
            'data'       => class_basename((string) $l->auditable_type),
            'perubahan'  => AuditService::ringkas($l),
            'oleh'       => $l->user?->name ?? ($l->source === 'sistem' ? 'sistem' : null),
            'sumber'     => $l->source,
        ])->values()->all();
    }
}
