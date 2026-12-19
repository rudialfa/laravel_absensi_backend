<?php

namespace App\Listeners\School;

use App\Events\School\BoardingLeaveOverdue;
use App\Events\School\BoardingLeaveSubmitted;
use App\Events\School\LeaveRequestDecided;
use App\Events\School\LeaveRequestSubmitted;
use App\Services\School\GuardianPushService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * S4d: kejadian sekolah -> kotak keluar notifikasi guru / pegawai.
 *
 *   izin siswa baru        -> wali kelas siswa itu (tidak ada wali kelas: admin & kepala sekolah)
 *   izin pegawai baru      -> admin & kepala sekolah
 *   izin pegawai diputuskan-> pegawai yang mengajukan
 *   izin asrama baru       -> pengasuh asrama santri itu (tidak ada: semua musyrif)
 *   santri belum kembali   -> pengasuh asrama santri itu (tidak ada: semua musyrif)
 *
 * Hanya menulis antrean; pengiriman oleh school:push. Gagal menyiapkan notifikasi tidak pernah menggagalkan proses utama.
 */
class StaffNotifyListener
{
    public function __construct(private GuardianPushService $push) {}

    public function izinBaru(LeaveRequestSubmitted $e): void
    {
        $this->aman('izin_baru', function () use ($e) {
            if ($e->kind === 'siswa') {
                $i = DB::table('student_leave_requests as i')->join('students as s', 's.id', '=', 'i.student_id')
                    ->leftJoin('school_classes as k', 'k.id', '=', 's.current_class_id')
                    ->leftJoin('users as p', 'p.id', '=', 'i.submitted_by')
                    ->where('i.id', $e->requestId)
                    ->first(['i.id', 'i.company_id', 'i.student_id', 'i.type', 'i.start_date', 'i.end_date', 'i.status', 'i.submitted_by', 'i.submitted_as',
                        's.name', 'k.name as kelas', 'k.homeroom_user_id', 'p.name as pengaju']);
                if (!$i || $i->status !== 'menunggu') {
                    return;
                }
                $penerima = $i->homeroom_user_id ? [(int) $i->homeroom_user_id] : $this->pimpinan((int) $i->company_id);
                $oleh = $i->submitted_as === 'wali' ? 'Wali murid' : ($i->pengaju ?: 'Pegawai');
                $this->push->antreUntukPegawai((int) $i->company_id, $penerima, (int) $i->student_id, 'izin_siswa_baru', "izin_siswa_baru:{$i->id}", [
                    'title'          => '📝 Pengajuan izin siswa',
                    'body'           => "{$oleh} mengajukan {$i->type} untuk {$i->name}" . ($i->kelas ? " ({$i->kelas})" : '') . ', ' . $this->rentang($i->start_date, $i->end_date) . '. Menunggu persetujuan.',
                    'action'         => 'school_student_leave_review',
                    'data'           => ['student_id' => (int) $i->student_id, 'leave_id' => (int) $i->id],
                    'reference_type' => 'StudentLeaveRequest',
                    'reference_id'   => (int) $i->id,
                ], [(int) $i->submitted_by]);

                return;
            }

            $i = DB::table('staff_leave_requests as i')->join('users as u', 'u.id', '=', 'i.user_id')->where('i.id', $e->requestId)
                ->first(['i.id', 'i.company_id', 'i.user_id', 'i.type', 'i.start_date', 'i.end_date', 'i.status', 'u.name']);
            if (!$i || $i->status !== 'menunggu') {
                return;
            }
            $this->push->antreUntukPegawai((int) $i->company_id, $this->pimpinan((int) $i->company_id), null, 'izin_pegawai_baru', "izin_pegawai_baru:{$i->id}", [
                'title'          => '📝 Pengajuan izin pegawai',
                'body'           => "{$i->name} mengajukan {$i->type}, " . $this->rentang($i->start_date, $i->end_date) . '. Menunggu persetujuan.',
                'action'         => 'school_staff_leave_review',
                'data'           => ['staff_leave_id' => (int) $i->id, 'user_id' => (int) $i->user_id],
                'reference_type' => 'StaffLeaveRequest',
                'reference_id'   => (int) $i->id,
            ], [(int) $i->user_id]);
        });
    }

    public function izinPegawaiDiputuskan(LeaveRequestDecided $e): void
    {
        if ($e->kind !== 'pegawai') {
            return;
        }
        $this->aman('izin_pegawai', function () use ($e) {
            $i = DB::table('staff_leave_requests')->where('id', $e->requestId)
                ->first(['id', 'company_id', 'user_id', 'type', 'start_date', 'end_date', 'status', 'decision_note', 'decided_by', 'cancelled_by']);
            if (!$i || !in_array($i->status, ['disetujui', 'ditolak', 'dibatalkan'], true)) {
                return;
            }
            $pelaku = (int) ($i->status === 'dibatalkan' ? $i->cancelled_by : $i->decided_by);
            if ($pelaku === (int) $i->user_id) {
                return; // dibatalkan sendiri
            }
            $judul = ['disetujui' => '✅ Izin Anda disetujui', 'ditolak' => '❌ Izin Anda ditolak', 'dibatalkan' => '↩️ Izin Anda dibatalkan'][$i->status];
            $this->push->antreUntukPegawai((int) $i->company_id, [(int) $i->user_id], null, 'izin_pegawai', "izin_pegawai:{$i->id}:{$i->status}", [
                'title'          => $judul,
                'body'           => ucfirst($i->type) . ' ' . $this->rentang($i->start_date, $i->end_date) . " {$i->status}."
                    . ($i->decision_note && $i->status !== 'disetujui' ? ' Catatan: ' . $i->decision_note : ''),
                'action'         => 'school_my_leave',
                'data'           => ['staff_leave_id' => (int) $i->id, 'status' => $i->status],
                'reference_type' => 'StaffLeaveRequest',
                'reference_id'   => (int) $i->id,
            ]);
        });
    }

    public function izinAsramaBaru(BoardingLeaveSubmitted $e): void
    {
        $this->aman('izin_asrama_baru', function () use ($e) {
            $i = $this->asrama($e->leaveId);
            if (!$i || $i->status !== 'menunggu') {
                return;
            }
            $oleh = $i->submitted_as === 'wali' ? 'Wali santri' : ($i->pengaju ?: 'Pegawai');
            $this->push->antreUntukPegawai((int) $i->company_id, $this->pengasuh($i), (int) $i->student_id, 'izin_asrama_baru', "izin_asrama_baru:{$i->id}", [
                'title'          => '📝 Pengajuan izin asrama',
                'body'           => "{$oleh} mengajukan izin {$i->type} untuk {$i->name}"
                    . ($i->asrama ? " ({$i->asrama})" : '') . ', ' . $this->jam($i->depart_at) . ' s/d ' . $this->jam($i->return_due_at) . '.',
                'action'         => 'school_boarding_leave_review',
                'data'           => ['student_id' => (int) $i->student_id, 'boarding_leave_id' => (int) $i->id],
                'reference_type' => 'BoardingLeave',
                'reference_id'   => (int) $i->id,
            ], [(int) $i->submitted_by]);
        });
    }

    public function asramaTerlambat(BoardingLeaveOverdue $e): void
    {
        $this->aman('asrama_terlambat_pegawai', function () use ($e) {
            $i = $this->asrama($e->leaveId);
            if (!$i) {
                return;
            }
            $this->push->antreUntukPegawai((int) $i->company_id, $this->pengasuh($i), (int) $i->student_id, 'asrama_terlambat_pegawai', "asrama_terlambat_pegawai:{$i->id}", [
                'title'          => '⏰ Santri belum kembali',
                'body'           => "{$i->name}" . ($i->asrama ? " ({$i->asrama})" : '') . ' belum kembali ke asrama. Batas kembali ' . $this->jam($i->return_due_at) . '.',
                'action'         => 'school_boarding_leave_review',
                'data'           => ['student_id' => (int) $i->student_id, 'boarding_leave_id' => (int) $i->id],
                'reference_type' => 'BoardingLeave',
                'reference_id'   => (int) $i->id,
            ]);
        });
    }

    // =================================================================

    /** Admin & kepala sekolah aktif. @return array<int, int> */
    private function pimpinan(int $companyId): array
    {
        return DB::table('users')->where('company_id', $companyId)->whereIn('role', ['admin', 'kepsek'])->where('is_active', true)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** Pengasuh asrama izin itu; bila tidak ada, semua musyrif aktif. @return array<int, int> */
    private function pengasuh(object $i): array
    {
        if ($i->supervisor_user_id) {
            return [(int) $i->supervisor_user_id];
        }

        return DB::table('users')->where('company_id', $i->company_id)->where('role', 'musyrif')->where('is_active', true)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function asrama(int $id): ?object
    {
        return DB::table('boarding_leaves as i')->join('students as s', 's.id', '=', 'i.student_id')
            ->leftJoin('dormitories as d', 'd.id', '=', 'i.dormitory_id')
            ->leftJoin('users as p', 'p.id', '=', 'i.submitted_by')
            ->where('i.id', $id)
            ->first(['i.id', 'i.company_id', 'i.student_id', 'i.type', 'i.depart_at', 'i.return_due_at', 'i.status', 'i.submitted_by', 'i.submitted_as',
                's.name', 'd.name as asrama', 'd.supervisor_user_id', 'p.name as pengaju']);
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
            Log::error('Notifikasi pegawai sekolah gagal disiapkan', ['jenis' => $nama, 'error' => $e->getMessage()]);
        }
    }
}
