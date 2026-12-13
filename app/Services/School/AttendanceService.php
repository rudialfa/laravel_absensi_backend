<?php

namespace App\Services\School;

use App\Models\School\SchoolHoliday;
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
 * - markAbsent(): menandai siswa yang belum tap sampai jam alpa otomatis (per unit) sebagai alpa.
 */
class AttendanceService
{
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
     * - Tanpa $tanggal: tiap unit diproses kalau jam lokalnya sudah lewat auto_absent_at.
     * - Dengan $tanggal: tanggal itu diproses untuk semua unit (untuk mengejar hari yang terlewat).
     * - Hari libur / bukan hari sekolah dilewati. Aman dijalankan berulang (tidak membuat dobel).
     *
     * @return array{units: int, marked: int}
     */
    public function markAbsent(?CarbonInterface $sekarang = null, ?string $tanggal = null, ?int $companyId = null): array
    {
        $sekarang = $sekarang ? Carbon::instance($sekarang) : now();
        $hasil = ['units' => 0, 'marked' => 0];

        $lembaga = DB::table('companies')
            ->where('type', 'school')
            ->where('is_active', true)
            ->when($companyId, fn ($q) => $q->where('id', $companyId))
            ->pluck('id');

        foreach ($lembaga as $cid) {
            $units = SchoolUnit::forSchool((int) $cid)->where('is_active', true)->get();

            foreach ($units as $unit) {
                $lokal = $sekarang->copy()->setTimezone($unit->timezone ?: config('app.timezone'));
                $tgl   = $tanggal ?? $lokal->toDateString();

                if ($tanggal === null && $lokal->format('H:i:s') < $unit->auto_absent_at) {
                    continue;
                }
                if (!$unit->isSchoolDay(Carbon::parse($tgl, $lokal->getTimezone())) || SchoolHoliday::isHoliday((int) $cid, $unit->id, $tgl)) {
                    continue;
                }

                $hasil['units']++;

                $siswa = Student::forSchool((int) $cid)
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

                if ($siswa->isEmpty()) {
                    continue;
                }

                $baris = $siswa->map(fn ($s) => [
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
        }

        return $hasil;
    }
}
