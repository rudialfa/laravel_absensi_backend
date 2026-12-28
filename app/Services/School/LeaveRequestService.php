<?php

namespace App\Services\School;

use App\Events\School\LeaveRequestDecided;
use App\Events\School\LeaveRequestSubmitted;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Perizinan siswa & pegawai.
 *
 * Siswa:
 * - Diajukan oleh wali (akun wali global yang terhubung ke anak itu) atau dicatat pegawai sekolah.
 * - Yang boleh memutuskan: admin, kepsek, atau wali kelas siswa itu.
 *   Kalau pencatatnya sendiri boleh memutuskan, izin langsung disetujui.
 * Pegawai:
 * - Diajukan pegawai sendiri; diputuskan admin/kepsek (tidak boleh menyetujui izin sendiri).
 *
 * Izin disetujui -> absensi tiap hari sekolah dalam rentang diisi izin/sakit/dinas
 * (hari libur dilewati; hari yang sudah ada tap masuknya tidak diubah).
 * Izin yang sudah disetujui lalu dibatalkan -> absensi dikembalikan seperti semula.
 */
class LeaveRequestService
{
    /** Pengajuan oleh wali / pegawai untuk dirinya: paling jauh mundur 7 hari. */
    public const BACKDATE_DAYS = 7;

    /** Dicatat oleh pegawai sekolah untuk siswa: paling jauh mundur 30 hari. */
    public const BACKDATE_DAYS_STAFF = 30;

    public const MAX_FUTURE_DAYS = 60;

    public const MAX_RANGE_DAYS = 30;

    // =================================================================
    // SISWA
    // =================================================================

    public function submitStudentLeave(User $oleh, Student $siswa, string $jenis, string $mulai, string $selesai, string $alasan, ?string $lampiran = null): StudentLeaveRequest
    {
        return SchoolContext::run((int) $siswa->company_id, function () use ($oleh, $siswa, $jenis, $mulai, $selesai, $alasan, $lampiran) {
            if ($siswa->status !== 'aktif') {
                throw new DomainException("Siswa {$siswa->name} tidak aktif.");
            }
            if (!in_array($jenis, StudentLeaveRequest::TYPES, true)) {
                throw new DomainException("Jenis izin '{$jenis}' tidak dikenal (izin / sakit).");
            }
            if (trim($alasan) === '') {
                throw new DomainException('Alasan wajib diisi.');
            }

            $wali = null;
            if ($oleh->role === 'wali' && $oleh->company_id === null) {
                $wali = Guardian::where('user_id', $oleh->id)
                    ->whereHas('students', fn ($q) => $q->where('students.id', $siswa->id))
                    ->first();
                if (!$wali) {
                    throw new DomainException('Siswa ini bukan anak dari akun wali ini.');
                }
                $mundur = self::BACKDATE_DAYS;
            } elseif ($this->pegawaiSekolah($oleh, (int) $siswa->company_id)) {
                $mundur = self::BACKDATE_DAYS_STAFF;
            } else {
                throw new DomainException('Akun ini tidak berhak mengajukan izin untuk siswa ini.');
            }

            [$tglMulai, $tglSelesai] = $this->cekTanggal($siswa->unit, $mulai, $selesai, $mundur);

            $bentrok = StudentLeaveRequest::where('student_id', $siswa->id)
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where('start_date', '<=', $tglSelesai)
                ->where('end_date', '>=', $tglMulai)
                ->exists();
            if ($bentrok) {
                throw new DomainException('Tanggal ini bertabrakan dengan izin lain yang masih menunggu / sudah disetujui.');
            }

            $izin = new StudentLeaveRequest();
            $izin->forceFill([
                'company_id'      => $siswa->company_id,
                'student_id'      => $siswa->id,
                'school_unit_id'  => $siswa->school_unit_id,
                'type'            => $jenis,
                'start_date'      => $tglMulai,
                'end_date'        => $tglSelesai,
                'reason'          => trim($alasan),
                'attachment_path' => $lampiran,
                'status'          => 'menunggu',
                'submitted_by'    => $oleh->id,
                'submitted_as'    => $wali ? 'wali' : $oleh->role,
                'guardian_id'     => $wali?->id,
            ])->save();

            if ($this->bolehPutuskanSiswa($oleh, $siswa)) {
                return $this->decideStudentLeave($oleh, $izin, true, 'Dicatat langsung');
            }

            event(new LeaveRequestSubmitted('siswa', $izin->id));

            return $izin;
        });
    }

    public function decideStudentLeave(User $oleh, StudentLeaveRequest $izin, bool $setuju, ?string $catatan = null): StudentLeaveRequest
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $setuju, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $setuju, $catatan) {
                $izin = StudentLeaveRequest::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $siswa = Student::withTrashed()->findOrFail($izin->student_id);

                if (!$this->bolehPutuskanSiswa($oleh, $siswa)) {
                    throw new DomainException('Akun ini tidak berhak memutuskan izin siswa ini.');
                }
                if ($izin->status !== 'menunggu') {
                    throw new DomainException("Izin ini sudah diputuskan ({$izin->status}).");
                }

                $izin->forceFill([
                    'status'        => $setuju ? 'disetujui' : 'ditolak',
                    'decided_by'    => $oleh->id,
                    'decided_at'    => now(),
                    'decision_note' => $catatan ? mb_substr($catatan, 0, 255) : null,
                ])->save();

                if ($setuju) {
                    $this->terapkanSiswa($izin, $siswa);
                }

                event(new LeaveRequestDecided('siswa', $izin->id, $izin->status));

                return $izin;
            });
        });
    }

    /**
     * Batalkan izin.
     * - Masih menunggu: boleh oleh pengaju atau penyetuju.
     * - Sudah disetujui: hanya penyetuju; absensinya dikembalikan.
     */
    public function cancelStudentLeave(User $oleh, StudentLeaveRequest $izin, ?string $catatan = null): StudentLeaveRequest
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $catatan) {
                $izin = StudentLeaveRequest::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $siswa = Student::withTrashed()->findOrFail($izin->student_id);
                $penyetuju = $this->bolehPutuskanSiswa($oleh, $siswa);

                if ($izin->status === 'menunggu') {
                    if (!$penyetuju && (int) $izin->submitted_by !== (int) $oleh->id) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin ini.');
                    }
                } elseif ($izin->status === 'disetujui') {
                    if (!$penyetuju) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin yang sudah disetujui.');
                    }
                    $this->kembalikanSiswa($izin);
                } else {
                    throw new DomainException("Izin berstatus {$izin->status} tidak bisa dibatalkan.");
                }

                $izin->forceFill([
                    'status'        => 'dibatalkan',
                    'cancelled_by'  => $oleh->id,
                    'cancelled_at'  => now(),
                    'decision_note' => $catatan ? mb_substr($catatan, 0, 255) : $izin->decision_note,
                ])->save();

                event(new LeaveRequestDecided('siswa', $izin->id, 'dibatalkan'));

                return $izin;
            });
        });
    }

    /** Admin, kepsek, atau wali kelas (kelas siswa saat ini) di lembaga yang sama. */
    public function bolehPutuskanSiswa(User $u, Student $siswa): bool
    {
        if (!$u->is_active || $u->company_id === null || (int) $u->company_id !== (int) $siswa->company_id) {
            return false;
        }
        if (in_array($u->role, ['admin', 'kepsek'], true)) {
            return true;
        }
        if ($u->role === 'guru' && $siswa->current_class_id) {
            $waliKelas = SchoolClass::forSchool((int) $siswa->company_id)->whereKey($siswa->current_class_id)->value('homeroom_user_id');

            return (int) $waliKelas === (int) $u->id;
        }

        return false;
    }

    // =================================================================
    // PEGAWAI
    // =================================================================

    public function submitStaffLeave(User $pegawai, string $jenis, string $mulai, string $selesai, string $alasan, ?string $lampiran = null): StaffLeaveRequest
    {
        if ($pegawai->company_id === null || !$this->pegawaiSekolah($pegawai, (int) $pegawai->company_id)) {
            throw new DomainException('Hanya pegawai sekolah yang bisa mengajukan izin pegawai.');
        }

        return SchoolContext::run((int) $pegawai->company_id, function () use ($pegawai, $jenis, $mulai, $selesai, $alasan, $lampiran) {
            if (!in_array($jenis, StaffLeaveRequest::TYPES, true)) {
                throw new DomainException("Jenis izin '{$jenis}' tidak dikenal (izin / sakit / dinas).");
            }
            if (trim($alasan) === '') {
                throw new DomainException('Alasan wajib diisi.');
            }

            $unit = $this->unitPegawai($pegawai);
            [$tglMulai, $tglSelesai] = $this->cekTanggal($unit, $mulai, $selesai, self::BACKDATE_DAYS);

            $bentrok = StaffLeaveRequest::where('user_id', $pegawai->id)
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where('start_date', '<=', $tglSelesai)
                ->where('end_date', '>=', $tglMulai)
                ->exists();
            if ($bentrok) {
                throw new DomainException('Tanggal ini bertabrakan dengan izin lain yang masih menunggu / sudah disetujui.');
            }

            $izin = new StaffLeaveRequest();
            $izin->forceFill([
                'company_id'      => $pegawai->company_id,
                'user_id'         => $pegawai->id,
                'school_unit_id'  => $unit?->id,
                'type'            => $jenis,
                'start_date'      => $tglMulai,
                'end_date'        => $tglSelesai,
                'reason'          => trim($alasan),
                'attachment_path' => $lampiran,
                'status'          => 'menunggu',
            ])->save();

            event(new LeaveRequestSubmitted('pegawai', $izin->id));

            return $izin;
        });
    }

    public function decideStaffLeave(User $oleh, StaffLeaveRequest $izin, bool $setuju, ?string $catatan = null): StaffLeaveRequest
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $setuju, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $setuju, $catatan) {
                $izin = StaffLeaveRequest::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $pegawai = User::findOrFail($izin->user_id);

                if ((int) $oleh->id === (int) $pegawai->id) {
                    throw new DomainException('Tidak boleh memutuskan izin sendiri.');
                }
                if (!$this->bolehPutuskanPegawai($oleh, $pegawai)) {
                    throw new DomainException('Akun ini tidak berhak memutuskan izin pegawai.');
                }
                if ($izin->status !== 'menunggu') {
                    throw new DomainException("Izin ini sudah diputuskan ({$izin->status}).");
                }

                $izin->forceFill([
                    'status'        => $setuju ? 'disetujui' : 'ditolak',
                    'decided_by'    => $oleh->id,
                    'decided_at'    => now(),
                    'decision_note' => $catatan ? mb_substr($catatan, 0, 255) : null,
                ])->save();

                if ($setuju) {
                    $this->terapkanPegawai($izin, $pegawai);
                }

                event(new LeaveRequestDecided('pegawai', $izin->id, $izin->status));

                return $izin;
            });
        });
    }

    public function cancelStaffLeave(User $oleh, StaffLeaveRequest $izin, ?string $catatan = null): StaffLeaveRequest
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $catatan) {
                $izin = StaffLeaveRequest::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $pegawai = User::findOrFail($izin->user_id);
                $penyetuju = (int) $oleh->id !== (int) $pegawai->id && $this->bolehPutuskanPegawai($oleh, $pegawai);

                if ($izin->status === 'menunggu') {
                    if (!$penyetuju && (int) $oleh->id !== (int) $pegawai->id) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin ini.');
                    }
                } elseif ($izin->status === 'disetujui') {
                    if (!$penyetuju) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin yang sudah disetujui.');
                    }
                    $this->kembalikanPegawai($izin);
                } else {
                    throw new DomainException("Izin berstatus {$izin->status} tidak bisa dibatalkan.");
                }

                $izin->forceFill([
                    'status'        => 'dibatalkan',
                    'cancelled_by'  => $oleh->id,
                    'cancelled_at'  => now(),
                    'decision_note' => $catatan ? mb_substr($catatan, 0, 255) : $izin->decision_note,
                ])->save();

                event(new LeaveRequestDecided('pegawai', $izin->id, 'dibatalkan'));

                return $izin;
            });
        });
    }

    /** Admin atau kepsek di lembaga yang sama. */
    public function bolehPutuskanPegawai(User $u, User $pegawai): bool
    {
        return $u->is_active
            && $u->company_id !== null
            && (int) $u->company_id === (int) $pegawai->company_id
            && in_array($u->role, ['admin', 'kepsek'], true);
    }

    // =================================================================
    // Terapkan / kembalikan absensi
    // =================================================================

    private function terapkanSiswa(StudentLeaveRequest $izin, Student $siswa): void
    {
        $unit = $siswa->unit;

        foreach ($this->hariSekolah($unit, $izin) as $tgl) {
            $absen = StudentAttendance::where('student_id', $siswa->id)->where('date', $tgl)->first();

            if ($absen && $absen->check_in_at !== null) {
                continue; // siswa sudah datang hari itu: tidak diubah
            }

            if ($absen) {
                $absen->forceFill([
                    'status_before_leave' => $absen->leave_request_id ? $absen->status_before_leave : $absen->status,
                    'status'              => $izin->type,
                    'leave_request_id'    => $izin->id,
                    'late_minutes'        => 0,
                ])->save();
            } else {
                $absen = new StudentAttendance();
                $absen->forceFill([
                    'company_id'       => $siswa->company_id,
                    'school_unit_id'   => $siswa->school_unit_id,
                    'student_id'       => $siswa->id,
                    'school_class_id'  => $siswa->current_class_id,
                    'date'             => $tgl,
                    'status'           => $izin->type,
                    'late_minutes'     => 0,
                    'source'           => 'izin',
                    'leave_request_id' => $izin->id,
                ])->save();
            }
        }
    }

    private function kembalikanSiswa(StudentLeaveRequest $izin): void
    {
        foreach (StudentAttendance::where('leave_request_id', $izin->id)->get() as $absen) {
            $this->kembalikanBaris($absen);
        }
    }

    private function terapkanPegawai(StaffLeaveRequest $izin, User $pegawai): void
    {
        $unit = $izin->school_unit_id ? SchoolUnit::find($izin->school_unit_id) : $this->unitPegawai($pegawai);

        foreach ($this->hariSekolah($unit, $izin) as $tgl) {
            $absen = StaffAttendance::where('user_id', $pegawai->id)->where('date', $tgl)->first();

            if ($absen && $absen->check_in_at !== null) {
                continue;
            }

            if ($absen) {
                $absen->forceFill([
                    'status_before_leave' => $absen->leave_request_id ? $absen->status_before_leave : $absen->status,
                    'status'              => $izin->type,
                    'leave_request_id'    => $izin->id,
                    'late_minutes'        => 0,
                ])->save();
            } else {
                $absen = new StaffAttendance();
                $absen->forceFill([
                    'company_id'       => $pegawai->company_id,
                    'school_unit_id'   => $unit?->id,
                    'user_id'          => $pegawai->id,
                    'date'             => $tgl,
                    'status'           => $izin->type,
                    'late_minutes'     => 0,
                    'source'           => 'izin',
                    'leave_request_id' => $izin->id,
                ])->save();
            }
        }
    }

    private function kembalikanPegawai(StaffLeaveRequest $izin): void
    {
        foreach (StaffAttendance::where('leave_request_id', $izin->id)->get() as $absen) {
            $this->kembalikanBaris($absen);
        }
    }

    /** Kembalikan satu baris absensi ke keadaan sebelum diisi izin. */
    private function kembalikanBaris(StudentAttendance|StaffAttendance $absen): void
    {
        if ($absen->check_in_at !== null) {
            // Sempat tap masuk selama izin: jadikan hadir/terlambat sesuai menit terlambatnya.
            $absen->forceFill([
                'status'              => $absen->late_minutes > 0 ? 'terlambat' : 'hadir',
                'leave_request_id'    => null,
                'status_before_leave' => null,
            ])->save();

            return;
        }

        if ($absen->status_before_leave === null) {
            $absen->delete(); // baris ini dibuat oleh izin

            return;
        }

        $absen->forceFill([
            'status'              => $absen->status_before_leave,
            'leave_request_id'    => null,
            'status_before_leave' => null,
        ])->save();
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** @return array{0: string, 1: string} */
    private function cekTanggal(?SchoolUnit $unit, string $mulai, string $selesai, int $mundur): array
    {
        try {
            $a = Carbon::parse($mulai)->toDateString();
            $b = Carbon::parse($selesai)->toDateString();
        } catch (\Throwable) {
            throw new DomainException('Format tanggal tidak valid.');
        }

        if ($b < $a) {
            throw new DomainException('Tanggal selesai harus sama atau sesudah tanggal mulai.');
        }
        if ((int) Carbon::parse($a)->diffInDays(Carbon::parse($b), true) + 1 > self::MAX_RANGE_DAYS) {
            throw new DomainException('Rentang izin maksimal ' . self::MAX_RANGE_DAYS . ' hari.');
        }

        $hariIni = now()->setTimezone($unit?->timezone ?: config('app.timezone'))->startOfDay();
        if ($a < $hariIni->copy()->subDays($mundur)->toDateString()) {
            throw new DomainException("Pengajuan mundur maksimal {$mundur} hari.");
        }
        if ($b > $hariIni->copy()->addDays(self::MAX_FUTURE_DAYS)->toDateString()) {
            throw new DomainException('Pengajuan paling jauh ' . self::MAX_FUTURE_DAYS . ' hari ke depan.');
        }

        return [$a, $b];
    }

    /** Tanggal hari sekolah / hari kerja (bukan libur) dalam rentang izin, sesuai jam per hari, per kelas, dan jadwal pegawai (S7a). @return string[] */
    private function hariSekolah(?SchoolUnit $unit, StudentLeaveRequest|StaffLeaveRequest $izin): array
    {
        $dari = Carbon::parse($izin->start_date)->toDateString();
        $sampai = Carbon::parse($izin->end_date)->toDateString();

        if (!$unit) {
            $hasil = [];
            foreach (CarbonPeriod::create($dari, $sampai) as $hari) {
                if (!SchoolHoliday::isHoliday((int) $izin->company_id, null, $hari->toDateString())) {
                    $hasil[] = $hari->toDateString();
                }
            }

            return $hasil;
        }

        $jam = app(SchoolHoursService::class);
        if ($izin instanceof StaffLeaveRequest) {
            $pegawai = User::find($izin->user_id);

            return $pegawai ? $jam->workDays($unit, $pegawai, $dari, $sampai) : [];
        }

        $siswa = Student::withTrashed()->with('currentClass')->find($izin->student_id);

        return $jam->schoolDays($unit, $siswa?->currentClass, $dari, $sampai);
    }

    private function pegawaiSekolah(User $u, int $companyId): bool
    {
        return $u->is_active
            && (int) $u->company_id === $companyId
            && in_array($u->role, SchoolStaff::ROLES, true);
    }

    private function unitPegawai(User $pegawai): ?SchoolUnit
    {
        return SchoolStaff::forSchool((int) $pegawai->company_id)->where('user_id', $pegawai->id)->first()?->unit
            ?? SchoolUnit::forSchool((int) $pegawai->company_id)->orderBy('id')->first();
    }
}
