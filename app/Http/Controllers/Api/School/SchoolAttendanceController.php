<?php

namespace App\Http\Controllers\Api\School;

use App\Http\Controllers\Api\School\Concerns\ResponsSekolah;
use App\Http\Controllers\Controller;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\ReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Absensi harian manual (tahap S4a-3). Jam tap kartu tidak dihapus saat status dikoreksi.
 *
 *   GET attendance/daily              absensi siswa satu tanggal (?date, class_id, unit_id) - termasuk yang belum tercatat
 *   PUT students/{id}/attendance      isi / koreksi status siswa: {"date","status","notes"}
 *   GET attendance/staff              absensi pegawai satu tanggal
 *   PUT staff/{userId}/attendance     isi / koreksi status pegawai
 */
class SchoolAttendanceController extends Controller
{
    use ResponsSekolah;

    public function __construct(private AttendanceService $absen, private ReportService $laporan)
    {
    }

    public function daily(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date'     => 'sometimes|date_format:Y-m-d',
            'class_id' => 'sometimes|nullable|integer',
            'unit_id'  => 'sometimes|nullable|integer',
        ]);
        $tgl = $data['date'] ?? $this->hariIni();
        $baris = $this->laporan->dailyReport($this->lembagaId(), $tgl, $data['class_id'] ?? null, $data['unit_id'] ?? null);
        $ringkas = array_count_values(array_column($baris, 'status'));

        return $this->ok([
            'date'      => $tgl,
            'ringkasan' => $ringkas,
            'siswa'     => array_map(fn ($r) => ['student_id' => $r['_id']] + array_diff_key($r, ['_id' => 1]), $baris),
        ]);
    }

    public function setStudent(Request $request, int $studentId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'date'   => 'required|date_format:Y-m-d',
            'status' => ['required', Rule::in(StudentAttendance::STATUS)],
            'notes'  => 'sometimes|nullable|string|max:255',
        ]);
        $this->bukanMasaDepan($data['date']);
        $siswa = Student::findOrFail($studentId);
        if ($siswa->status !== 'aktif') {
            return $this->gagal("Siswa {$siswa->name} berstatus {$siswa->status}.");
        }
        $a = $this->absen->setStudentStatus($siswa, $data['date'], $data['status'], $data['notes'] ?? null, $request->user());

        return $this->ok([
            'student_id' => $siswa->id,
            'date'       => Carbon::parse($a->date)->toDateString(),
            'status'     => $a->status,
            'source'     => $a->source,
            'notes'      => $a->notes,
        ], "Absensi {$siswa->name} tanggal {$data['date']}: {$a->status}.");
    }

    public function staff(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => 'sometimes|date_format:Y-m-d']);
        $tgl = $data['date'] ?? $this->hariIni();
        $catat = StaffAttendance::where('date', $tgl)->get()->keyBy('user_id');
        $pegawai = User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $catat->keys()))
            ->orderBy('name')->get(['id', 'name', 'role']);

        $baris = $pegawai->map(function (User $u) use ($catat) {
            $c = $catat->get($u->id);

            return [
                'user_id'      => $u->id,
                'name'         => $u->name,
                'role'         => $u->role,
                'status'       => $c?->status ?? 'belum_tercatat',
                'check_in_at'  => $c?->check_in_at,
                'check_out_at' => $c?->check_out_at,
                'late_minutes' => (int) ($c?->late_minutes ?? 0),
                'notes'        => $c?->notes,
            ];
        })->values();

        return $this->ok(['date' => $tgl, 'ringkasan' => $baris->countBy('status'), 'pegawai' => $baris]);
    }

    public function setStaff(Request $request, int $userId): JsonResponse
    {
        $this->hanyaAdmin($request);
        $data = $request->validate([
            'date'   => 'required|date_format:Y-m-d',
            'status' => ['required', Rule::in(StaffAttendance::STATUS)],
            'notes'  => 'sometimes|nullable|string|max:255',
        ]);
        $this->bukanMasaDepan($data['date']);
        $u = User::where('company_id', $this->lembagaId())->whereIn('role', SchoolStaff::ROLES)->findOrFail($userId);
        $unitId = SchoolStaff::where('user_id', $u->id)->value('school_unit_id');
        $unit = $unitId ? SchoolUnit::find($unitId) : SchoolUnit::orderBy('id')->first();
        $a = $this->absen->setStaffStatus($u, $unit, $data['date'], $data['status'], $data['notes'] ?? null, $request->user());

        return $this->ok([
            'user_id' => $u->id,
            'date'    => Carbon::parse($a->date)->toDateString(),
            'status'  => $a->status,
            'source'  => $a->source,
            'notes'   => $a->notes,
        ], "Absensi {$u->name} tanggal {$data['date']}: {$a->status}.");
    }

    private function hariIni(): string
    {
        $tz = SchoolUnit::orderBy('id')->value('timezone') ?: config('app.timezone');

        return now($tz)->toDateString();
    }

    private function bukanMasaDepan(string $tgl): void
    {
        if ($tgl > $this->hariIni()) {
            throw new \DomainException('Absensi tidak boleh diisi untuk tanggal yang akan datang. Untuk izin ke depan, pakai pengajuan izin.');
        }
    }
}
