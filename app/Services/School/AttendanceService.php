<?php

namespace App\Services\School;

use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Absensi yang TIDAK berasal dari tap kartu:
 * - setStudentStatus(): guru/admin mengisi izin/sakit/alpa/hadir secara manual.
 * - markAbsent(): menandai siswa yang belum tap sampai jam alpa otomatis sebagai alpa.
 * - markStaffAbsent(): menandai pegawai yang belum tap sampai jam alpa otomatis pegawai sebagai alpa.
 *
 * Hari sekolah / hari kerja dan jamnya mengikuti SchoolHoursService (jam per hari, per kelas/shift,
 * aturan bertanggal, jadwal pribadi pegawai, dan hari libur) - tahap S7a.
 */
class AttendanceService
{
    public function __construct(private SchoolHoursService $jam)
    {
    }

    /** Isi/ubah status absensi siswa secara manual. Jam masuk/pulang dari kartu tidak dihapus. */
    public function setStudentStatus(Student $siswa, CarbonInterface|string $tanggal, string $status, ?string $catatan = null, ?User $oleh = null): StudentAttendance
    {
        if (!in_array($status, StudentAttendance::STATUS, true)) {
            throw new \InvalidArgumentException("Status '{$status}' tidak dikenal.");
        }

        $tgl = $tanggal instanceof CarbonInterface ? $tanggal->toDateString() : Carbon::parse($tanggal)->toDateString();

        $absen = StudentAttendance::forSchool($siswa->company_id)
            ->where('student_id', $siswa->id)
            ->where('date', $tgl)
            ->first() ?? new StudentAttendance();

        $absen->forceFill([
            'company_id'      => $siswa->company_id,
            'school_unit_id'  => $absen->school_unit_id ?? $siswa->school_unit_id,
            'student_id'      => $siswa->id,
            'school_class_id' => $absen->exists ? $absen->school_class_id : $siswa->current_class_id,
            'date'            => $tgl,
            'status'          => $status,
            'late_minutes'    => $status === 'terlambat' ? (int) $absen->late_minutes : 0,
            'source'          => $absen->check_in_at ? 'rfid' : 'manual',
            'notes'           => $catatan,
            'recorded_by'     => $oleh?->id,
        ])->save();

        return $absen;
    }

    /** Isi/ubah status absensi pegawai secara manual (izin, sakit, dinas, alpa, hadir). */
    public function setStaffStatus(User $pegawai, ?SchoolUnit $unit, CarbonInterface|string $tanggal, string $status, ?string $catatan = null, ?User $oleh = null): StaffAttendance
    {
        if (!in_array($status, StaffAttendance::STATUS, true)) {
            throw new \InvalidArgumentException("Status '{$status}' tidak dikenal.");
        }

        $tgl = $tanggal instanceof CarbonInterface ? $tanggal->toDateString() : Carbon::parse($tanggal)->toDateString();

        $absen = StaffAttendance::forSchool($pegawai->company_id)
            ->where('user_id', $pegawai->id)
            ->where('date', $tgl)
            ->first() ?? new StaffAttendance();

        $absen->forceFill([
            'company_id'     => $pegawai->company_id,
            'school_unit_id' => $absen->school_unit_id ?? $unit?->id,
            'user_id'        => $pegawai->id,
            'date'           => $tgl,
            'status'         => $status,
            'late_minutes'   => $status === 'terlambat' ? (int) $absen->late_minutes : 0,
            'source'         => $absen->check_in_at ? 'rfid' : 'manual',
            'notes'          => $catatan,
            'recorded_by'    => $oleh?->id,
        ])->save();

        return $absen;
    }

    /**
     * Tandai alpa untuk siswa aktif yang belum punya absensi.
     *
     * - Tanpa $tanggal: tiap kelas diproses kalau jam lokalnya sudah lewat jam alpa otomatis kelas itu.
     * - Dengan $tanggal: tanggal itu diproses untuk semua kelas (untuk mengejar hari yang terlewat).
     * - Bukan hari sekolah (termasuk aturan jam per hari / per kelas) dan hari libur dilewati.
     * - Aman dijalankan berulang (tidak membuat dobel).
     *
     * @return array{units: int, marked: int}
     */
    public function markAbsent(?CarbonInterface $sekarang = null, ?string $tanggal = null, ?int $companyId = null): array
    {
        $sekarang = $sekarang ? Carbon::instance($sekarang) : now();
        $hasil = ['units' => 0, 'marked' => 0];

        foreach ($this->lembaga($companyId) as $cid) {
            $units = SchoolUnit::forSchool($cid)->where('is_active', true)->get();

            foreach ($units as $unit) {
                $lokal = $sekarang->copy()->setTimezone($unit->timezone ?: config('app.timezone'));
                $tgl   = $tanggal ?? $lokal->toDateString();
                $jamSekarang = $lokal->format('H:i:s');

                $siswa = Student::forSchool($cid)
                    ->where('school_unit_id', $unit->id)
                    ->where('status', 'aktif')
                    ->where(fn ($q) => $q->whereNull('entered_at')->orWhere('entered_at', '<=', $tgl))
                    ->whereNotExists(function ($q) use ($tgl) {
                        $q->select(DB::raw(1))
                            ->from('student_attendances')
                            ->whereColumn('student_attendances.student_id', 'students.id')
                            ->where('student_attendances.date', $tgl);
                    })
                    ->get(['id', 'current_class_id']);

                $kelas = SchoolClass::forSchool($cid)->whereIn('id', $siswa->pluck('current_class_id')->filter()->unique())->get()->keyBy('id');
                $diproses = false;

                foreach ($siswa->groupBy(fn ($s) => (int) $s->current_class_id) as $kelasId => $kelompok) {
                    $aturan = $this->jam->siswa($unit, $kelas->get($kelasId), $tgl);
                    if (!$aturan->hariSekolah) {
                        continue;
                    }
                    if ($tanggal === null && $jamSekarang < $aturan->autoAbsent) {
                        continue;
                    }
                    $diproses = true;

                    $baris = $kelompok->map(fn ($s) => [
                        'company_id'      => $cid,
                        'school_unit_id'  => $unit->id,
                        'student_id'      => $s->id,
                        'school_class_id' => $s->current_class_id,
                        'date'            => $tgl,
                        'status'          => 'alpa',
                        'late_minutes'    => 0,
                        'source'          => 'otomatis',
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ])->all();

                    foreach (array_chunk($baris, 500) as $potong) {
                        $hasil['marked'] += DB::table('student_attendances')->insertOrIgnore($potong);
                    }
                }

                if ($diproses) {
                    $hasil['units']++;
                }
            }
        }

        return $hasil;
    }

    /**
     * Tandai alpa untuk PEGAWAI aktif (punya data kepegawaian aktif) yang belum punya absensi
     * pada hari kerjanya, sesudah jam alpa otomatis pegawai (school_units.staff_auto_absent_at
     * atau aturan jam pegawai). Izin/dinas yang disetujui sudah mengisi absensi, jadi tidak ditimpa.
     *
     * @return array{staff: int, marked: int}
     */
    public function markStaffAbsent(?CarbonInterface $sekarang = null, ?string $tanggal = null, ?int $companyId = null): array
    {
        $sekarang = $sekarang ? Carbon::instance($sekarang) : now();
        $hasil = ['staff' => 0, 'marked' => 0];

        foreach ($this->lembaga($companyId) as $cid) {
            $unitPertama = SchoolUnit::forSchool($cid)->where('is_active', true)->orderBy('id')->first();
            $daftar = SchoolStaff::forSchool($cid)->where('is_active', true)->with(['user', 'unit'])->get();

            foreach ($daftar as $staf) {
                $u = $staf->user;
                $unit = $staf->unit ?? $unitPertama;
                if (!$u || !$u->is_active || !in_array($u->role, SchoolStaff::ROLES, true) || !$unit) {
                    continue;
                }

                $lokal = $sekarang->copy()->setTimezone($unit->timezone ?: config('app.timezone'));
                $tgl = $tanggal ?? $lokal->toDateString();
                if ($staf->joined_at && $staf->joined_at->toDateString() > $tgl) {
                    continue;
                }

                $aturan = $this->jam->pegawai($unit, $u, $tgl);
                if (!$aturan->hariSekolah) {
                    continue;
                }
                if ($tanggal === null && $lokal->format('H:i:s') < $aturan->autoAbsent) {
                    continue;
                }
                $hasil['staff']++;

                $hasil['marked'] += DB::table('staff_attendances')->insertOrIgnore([
                    'company_id'     => $cid,
                    'school_unit_id' => $unit->id,
                    'user_id'        => $u->id,
                    'date'           => $tgl,
                    'status'         => 'alpa',
                    'late_minutes'   => 0,
                    'source'         => 'otomatis',
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }
        }

        return $hasil;
    }

    /** @return array<int, int> */
    private function lembaga(?int $companyId): array
    {
        return DB::table('companies')
            ->where('type', 'school')
            ->where('is_active', true)
            ->when($companyId, fn ($q) => $q->where('id', $companyId))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
