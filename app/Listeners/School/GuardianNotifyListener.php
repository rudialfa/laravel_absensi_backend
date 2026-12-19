<?php

namespace App\Listeners\School;

use App\Events\School\AttendanceRecorded;
use App\Events\School\BoardingLeaveDecided;
use App\Events\School\BoardingLeaveOverdue;
use App\Events\School\LeaveRequestDecided;
use App\Services\School\GuardianPushService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * S4c: kejadian sekolah -> kotak keluar notifikasi wali. Hanya menulis antrean (cepat);
 * pengiriman FCM dilakukan terpisah oleh "php artisan school:push" tiap menit.
 * Semua dibungkus try/catch: gagal menyiapkan notifikasi TIDAK PERNAH menggagalkan tap / persetujuan.
 */
class GuardianNotifyListener
{
    public function __construct(private GuardianPushService $push) {}

    public function absen(AttendanceRecorded $e): void
    {
        if ($e->kind !== 'siswa') {
            return;
        }
        $this->aman('absen', function () use ($e) {
            $a = DB::table('student_attendances as a')
                ->join('students as s', 's.id', '=', 'a.student_id')
                ->join('school_units as u', 'u.id', '=', 'a.school_unit_id')
                ->where('a.id', $e->attendanceId)
                ->first(['a.id', 'a.company_id', 'a.student_id', 'a.date', 'a.status', 'a.late_minutes', 'a.check_in_at', 'a.check_out_at', 's.name',
                    'u.timezone', 'u.notify_guardian_check_in', 'u.notify_guardian_check_out', 'u.notify_guardian_late']);
            // tap offline yang baru tersinkron hari berikutnya tidak perlu dikabarkan lagi
            if (!$a || (string) $a->date !== now()->setTimezone($a->timezone ?: config('app.timezone'))->toDateString()) {
                return;
            }

            if ($e->type === 'masuk') {
                $jam = $a->check_in_at ? substr((string) $a->check_in_at, 11, 5) : '';
                if ($a->status === 'terlambat' && $a->notify_guardian_late) {
                    [$jenis, $judul, $isi] = ['terlambat', '⏰ Terlambat masuk', "{$a->name} tap masuk pukul {$jam}, terlambat {$a->late_minutes} menit."];
                } elseif ($a->notify_guardian_check_in) {
                    [$jenis, $judul, $isi] = ['absen_masuk', '✅ Sudah sampai sekolah', "{$a->name} tap masuk pukul {$jam}" . ($a->status === 'terlambat' ? " (terlambat {$a->late_minutes} menit)." : '.')];
                } else {
                    return;
                }
            } elseif ($e->type === 'pulang' && $a->notify_guardian_check_out) {
                $jam = $a->check_out_at ? substr((string) $a->check_out_at, 11, 5) : '';
                [$jenis, $judul, $isi] = ['absen_pulang', '🏠 Sudah pulang sekolah', "{$a->name} tap pulang pukul {$jam}."];
            } else {
                return;
            }

            $this->push->antreUntukSiswa((int) $a->company_id, (int) $a->student_id, $jenis, "{$jenis}:{$a->id}", [
                'title'          => $judul,
                'body'           => $isi,
                'action'         => 'school_attendance',
                'data'           => ['student_id' => (int) $a->student_id, 'date' => (string) $a->date, 'status' => $a->status],
                'reference_type' => 'StudentAttendance',
                'reference_id'   => (int) $a->id,
            ]);
        });
    }

    public function izin(LeaveRequestDecided $e): void
    {
        if ($e->kind !== 'siswa') {
            return;
        }
        $this->aman('izin', function () use ($e) {
            $i = DB::table('student_leave_requests as i')->join('students as s', 's.id', '=', 'i.student_id')->where('i.id', $e->requestId)
                ->first(['i.id', 'i.company_id', 'i.student_id', 'i.type', 'i.start_date', 'i.end_date', 'i.status', 'i.decision_note', 'i.decided_by', 'i.cancelled_by', 'i.submitted_as', 's.name']);
            if (!$i || !in_array($i->status, ['disetujui', 'ditolak', 'dibatalkan'], true)) {
                return;
            }
            // izin yang langsung disetujui karena dicatat sendiri oleh sekolah tetap dikabarkan; yang membatalkan sendiri tidak
            $kecuali = $i->status === 'dibatalkan' && $i->cancelled_by ? [(int) $i->cancelled_by] : [];
            $judul = ['disetujui' => '✅ Izin disetujui', 'ditolak' => '❌ Izin ditolak', 'dibatalkan' => '↩️ Izin dibatalkan'][$i->status];
            $isi = ucfirst($i->type) . " {$i->name} " . $this->rentang($i->start_date, $i->end_date) . " {$i->status}."
                . ($i->decision_note && $i->status !== 'disetujui' ? ' Catatan: ' . $i->decision_note : '');

            $this->push->antreUntukSiswa((int) $i->company_id, (int) $i->student_id, 'izin', "izin:{$i->id}:{$i->status}", [
                'title'          => $judul,
                'body'           => $isi,
                'action'         => 'school_leave_detail',
                'data'           => ['student_id' => (int) $i->student_id, 'leave_id' => (int) $i->id, 'status' => $i->status],
                'reference_type' => 'StudentLeaveRequest',
                'reference_id'   => (int) $i->id,
            ], $kecuali);
        });
    }

    public function izinAsrama(BoardingLeaveDecided $e): void
    {
        $this->aman('izin_asrama', function () use ($e) {
            $i = $this->asrama($e->leaveId);
            if (!$i || !in_array($i->status, ['disetujui', 'ditolak', 'dibatalkan'], true)) {
                return;
            }
            $kecuali = $i->status === 'dibatalkan' && $i->cancelled_by ? [(int) $i->cancelled_by] : [];
            $jenisIzin = $i->type === 'pulang' ? 'pulang' : 'keluar';
            $judul = ['disetujui' => '✅ Izin asrama disetujui', 'ditolak' => '❌ Izin asrama ditolak', 'dibatalkan' => '↩️ Izin asrama dibatalkan'][$i->status];
            $isi = "Izin {$jenisIzin} {$i->name} (" . $this->jam($i->depart_at) . ' s/d ' . $this->jam($i->return_due_at) . ") {$i->status}."
                . ($i->decision_note && $i->status !== 'disetujui' ? ' Catatan: ' . $i->decision_note : '');

            $this->push->antreUntukSiswa((int) $i->company_id, (int) $i->student_id, 'izin_asrama', "izin_asrama:{$i->id}:{$i->status}", [
                'title'          => $judul,
                'body'           => $isi,
                'action'         => 'school_boarding_leave_detail',
                'data'           => ['student_id' => (int) $i->student_id, 'boarding_leave_id' => (int) $i->id, 'status' => $i->status],
                'reference_type' => 'BoardingLeave',
                'reference_id'   => (int) $i->id,
            ], $kecuali);
        });
    }

    public function asramaTerlambat(BoardingLeaveOverdue $e): void
    {
        $this->aman('asrama_terlambat', function () use ($e) {
            $i = $this->asrama($e->leaveId);
            if (!$i) {
                return;
            }
            $this->push->antreUntukSiswa((int) $i->company_id, (int) $i->student_id, 'asrama_terlambat', "asrama_terlambat:{$i->id}", [
                'title'          => '⏰ Belum kembali ke asrama',
                'body'           => "{$i->name} belum kembali ke asrama. Batas kembali " . $this->jam($i->return_due_at) . '. Mohon segera hubungi pengasuh asrama.',
                'action'         => 'school_boarding_leave_detail',
                'data'           => ['student_id' => (int) $i->student_id, 'boarding_leave_id' => (int) $i->id, 'status' => 'terlambat'],
                'reference_type' => 'BoardingLeave',
                'reference_id'   => (int) $i->id,
            ]);
        });
    }

    // =================================================================

    private function asrama(int $id): ?object
    {
        return DB::table('boarding_leaves as i')->join('students as s', 's.id', '=', 'i.student_id')->where('i.id', $id)
            ->first(['i.id', 'i.company_id', 'i.student_id', 'i.type', 'i.depart_at', 'i.return_due_at', 'i.status', 'i.decision_note', 'i.cancelled_by', 's.name']);
    }

    private function rentang($mulai, $selesai): string
    {
        $m = $this->push->tgl($mulai);
        $s = $this->push->tgl($selesai);

        return $m === $s ? "tanggal {$m}" : "{$m} s/d {$s}";
    }

    private function jam($waktu): string
    {
        return $waktu ? $this->push->tgl($waktu) . ' ' . substr((string) $waktu, 11, 5) : '-';
    }

    private function aman(string $nama, callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::error('Notifikasi wali gagal disiapkan', ['jenis' => $nama, 'error' => $e->getMessage()]);
        }
    }
}
