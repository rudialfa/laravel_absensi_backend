<?php

namespace App\Services\School;

use App\Events\School\BoardingLeaveDecided;
use App\Events\School\BoardingLeaveOverdue;
use App\Events\School\BoardingLeaveSubmitted;
use App\Events\School\DormMovementRecorded;
use App\Models\School\BoardingLeave;
use App\Models\School\DeviceTap;
use App\Models\School\DormMovement;
use App\Models\School\DormResident;
use App\Models\School\Guardian;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolStaff;
use App\Models\School\Student;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Perizinan & keluar-masuk asrama (pondok).
 *
 * Izin keluar / pulang:
 * - Diajukan wali (akun wali global yang terhubung ke anak itu) atau dicatat pegawai sekolah.
 * - Yang boleh memutuskan: admin, kepsek, musyrif, atau pengasuh (supervisor) asrama santri itu.
 *   Kalau pencatatnya sendiri boleh memutuskan, izin langsung disetujui.
 *
 * Tap kartu di perangkat mode ASRAMA (dipanggil dari TapProcessor):
 * - Arah otomatis: kalau catatan terakhir "keluar" maka tap ini "masuk", selain itu "keluar".
 * - Keluar dengan izin yang sudah disetujui (mulai 60 menit sebelum jam berangkat) -> KELUAR.
 *   Keluar tanpa izin TETAP dicatat, diberi tanda tanpa_izin -> KELUAR_TANPA_IZIN.
 * - Masuk: kalau sedang memakai izin, izin selesai; lewat batas kembali -> KEMBALI_TERLAMBAT.
 *   Tanpa izin: masuk sesudah jam malam asrama -> KEMBALI_TERLAMBAT.
 * - Tap ulang dalam tap_cooldown_seconds unit diabaikan (TAP_GANDA).
 *
 * Santri yang belum kembali sesudah batas izinnya: school:boarding-overdue (tiap 10 menit)
 * mengirim peristiwa BoardingLeaveOverdue satu kali per izin.
 */
class BoardingService
{
    /** Tap keluar boleh dipakai sejak sekian menit sebelum jam berangkat izin. */
    public const BERANGKAT_LEBIH_AWAL_MENIT = 60;

    public const MAX_HARI = 30;

    public const MAX_MAJU_HARI = 60;

    /** Wali boleh mengajukan untuk keberangkatan paling lama 1 hari ke belakang, pegawai 7 hari. */
    public const MUNDUR_HARI_WALI = 1;

    public const MUNDUR_HARI_PEGAWAI = 7;

    /** Masuk sebelum jam ini dihitung terlambat dari jam malam KEMARIN. */
    public const BATAS_DINI_HARI = '04:00:00';

    // =================================================================
    // IZIN KELUAR / PULANG
    // =================================================================

    public function submit(User $oleh, Student $siswa, string $jenis, string $berangkat, string $kembali, string $alasan, ?string $penjemput = null): BoardingLeave
    {
        return SchoolContext::run((int) $siswa->company_id, function () use ($oleh, $siswa, $jenis, $berangkat, $kembali, $alasan, $penjemput) {
            if ($siswa->status !== 'aktif') {
                throw new DomainException("Santri {$siswa->name} tidak aktif.");
            }
            if (!in_array($jenis, BoardingLeave::TYPES, true)) {
                throw new DomainException("Jenis izin '{$jenis}' tidak dikenal (keluar / pulang).");
            }
            if (trim($alasan) === '') {
                throw new DomainException('Alasan wajib diisi.');
            }

            $tinggal = $this->tinggalAktif($siswa);
            if (!$tinggal) {
                throw new DomainException("Santri {$siswa->name} bukan penghuni asrama.");
            }

            $wali = null;
            if ($oleh->role === 'wali' && $oleh->company_id === null) {
                $wali = Guardian::where('user_id', $oleh->id)
                    ->whereHas('students', fn ($q) => $q->where('students.id', $siswa->id))
                    ->first();
                if (!$wali) {
                    throw new DomainException('Santri ini bukan anak dari akun wali ini.');
                }
                $mundur = self::MUNDUR_HARI_WALI;
            } elseif ($this->pegawaiSekolah($oleh, (int) $siswa->company_id)) {
                $mundur = self::MUNDUR_HARI_PEGAWAI;
            } else {
                throw new DomainException('Akun ini tidak berhak mengajukan izin untuk santri ini.');
            }

            $tz = $this->zona($siswa);
            try {
                $tBerangkat = Carbon::parse($berangkat, $tz)->setTimezone(config('app.timezone'));
                $tKembali   = Carbon::parse($kembali, $tz)->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                throw new DomainException('Format waktu tidak valid (contoh: 2026-12-18 14:00).');
            }

            if ($tKembali->lte($tBerangkat)) {
                throw new DomainException('Waktu kembali harus sesudah waktu berangkat.');
            }
            if ((int) $tBerangkat->diffInMinutes($tKembali, true) > self::MAX_HARI * 24 * 60) {
                throw new DomainException('Lama izin paling lama ' . self::MAX_HARI . ' hari.');
            }
            if ($tBerangkat->lt(now()->subDays($mundur))) {
                throw new DomainException("Waktu berangkat paling jauh {$mundur} hari ke belakang.");
            }
            if ($tBerangkat->gt(now()->addDays(self::MAX_MAJU_HARI))) {
                throw new DomainException('Waktu berangkat paling jauh ' . self::MAX_MAJU_HARI . ' hari ke depan.');
            }

            $bentrok = BoardingLeave::where('student_id', $siswa->id)
                ->whereIn('status', BoardingLeave::STATUS_BERJALAN)
                ->where('depart_at', '<', $tKembali)
                ->where('return_due_at', '>', $tBerangkat)
                ->exists();
            if ($bentrok) {
                throw new DomainException('Waktu ini bertabrakan dengan izin asrama lain yang masih menunggu / disetujui / sedang berjalan.');
            }

            $izin = new BoardingLeave();
            $izin->forceFill([
                'company_id'    => $siswa->company_id,
                'student_id'    => $siswa->id,
                'dormitory_id'  => $tinggal->dormitory_id,
                'type'          => $jenis,
                'reason'        => trim($alasan),
                'depart_at'     => $tBerangkat,
                'return_due_at' => $tKembali,
                'pickup_name'   => $penjemput !== null && trim($penjemput) !== '' ? mb_substr(trim($penjemput), 0, 100) : null,
                'status'        => 'menunggu',
                'submitted_by'  => $oleh->id,
                'submitted_as'  => $wali ? 'wali' : $oleh->role,
                'guardian_id'   => $wali?->id,
            ])->save();

            if ($this->bolehPutuskan($oleh, $siswa)) {
                return $this->decide($oleh, $izin, true, 'Dicatat langsung');
            }

            event(new BoardingLeaveSubmitted($izin->id));

            return $izin;
        });
    }

    public function decide(User $oleh, BoardingLeave $izin, bool $setuju, ?string $catatan = null): BoardingLeave
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $setuju, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $setuju, $catatan) {
                $izin = BoardingLeave::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $siswa = Student::withTrashed()->findOrFail($izin->student_id);

                if (!$this->bolehPutuskan($oleh, $siswa)) {
                    throw new DomainException('Akun ini tidak berhak memutuskan izin asrama santri ini.');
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

                event(new BoardingLeaveDecided($izin->id, $izin->status));

                return $izin;
            });
        });
    }

    public function cancel(User $oleh, BoardingLeave $izin, ?string $catatan = null): BoardingLeave
    {
        return SchoolContext::run((int) $izin->company_id, function () use ($oleh, $izin, $catatan) {
            return DB::transaction(function () use ($oleh, $izin, $catatan) {
                $izin = BoardingLeave::whereKey($izin->id)->lockForUpdate()->firstOrFail();
                $siswa = Student::withTrashed()->findOrFail($izin->student_id);
                $penyetuju = $this->bolehPutuskan($oleh, $siswa);

                if ($izin->status === 'menunggu') {
                    if (!$penyetuju && (int) $izin->submitted_by !== (int) $oleh->id) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin ini.');
                    }
                } elseif ($izin->status === 'disetujui') {
                    if (!$penyetuju) {
                        throw new DomainException('Akun ini tidak berhak membatalkan izin yang sudah disetujui.');
                    }
                } else {
                    throw new DomainException("Izin berstatus {$izin->status} tidak bisa dibatalkan.");
                }

                $izin->forceFill([
                    'status'        => 'dibatalkan',
                    'cancelled_by'  => $oleh->id,
                    'cancelled_at'  => now(),
                    'decision_note' => $catatan ? mb_substr($catatan, 0, 255) : $izin->decision_note,
                ])->save();

                event(new BoardingLeaveDecided($izin->id, 'dibatalkan'));

                return $izin;
            });
        });
    }

    /** Admin, kepsek, musyrif, atau pengasuh asrama tempat santri tinggal (lembaga yang sama). */
    public function bolehPutuskan(User $u, Student $siswa): bool
    {
        if (!$u->is_active || $u->company_id === null || (int) $u->company_id !== (int) $siswa->company_id) {
            return false;
        }
        if (in_array($u->role, ['admin', 'kepsek', 'musyrif'], true)) {
            return true;
        }

        $tinggal = $this->tinggalAktif($siswa);

        return $tinggal && (int) $tinggal->dormitory?->supervisor_user_id === (int) $u->id;
    }

    // =================================================================
    // KELUAR / MASUK ASRAMA
    // =================================================================

    /** Tap kartu di perangkat mode asrama - dipanggil TapProcessor. @return array{http: int, body: array} */
    public function handleTap(SchoolDevice $alat, Model $orang, Carbon $t, bool $offline, DeviceTap $log): array
    {
        if (!$orang instanceof Student) {
            return $this->hasil(200, ['success' => false, 'code' => 'BUKAN_PENGHUNI', 'name' => $orang->name, 'message' => 'Kartu pegawai tidak dicatat di perangkat asrama']);
        }
        if ($orang->status !== 'aktif') {
            return $this->hasil(403, ['success' => false, 'code' => 'STUDENT_INACTIVE', 'name' => $orang->name, 'message' => 'Santri tidak aktif']);
        }

        $tinggal = $this->tinggalAktif($orang);
        if (!$tinggal) {
            return $this->hasil(200, ['success' => false, 'code' => 'BUKAN_PENGHUNI', 'name' => $orang->name, 'message' => 'Bukan penghuni asrama']);
        }

        $r = DB::transaction(fn () => $this->catat($orang, $tinggal, null, $t, $alat, $offline, 'rfid', null, null));

        return $this->hasil(200, $this->badan($orang, $tinggal, $r));
    }

    /**
     * Pegawai (musyrif/admin/...) mencatat keluar/masuk secara manual, misalnya santri lupa kartu.
     * $jam = jam lokal (kosong = sekarang).
     *
     * @return array{code: string, message: string, movement: ?DormMovement, leave: ?BoardingLeave}
     */
    public function recordManual(User $oleh, Student $siswa, string $arah, ?string $jam = null, ?string $catatan = null): array
    {
        return SchoolContext::run((int) $siswa->company_id, function () use ($oleh, $siswa, $arah, $jam, $catatan) {
            if (!$this->pegawaiSekolah($oleh, (int) $siswa->company_id)) {
                throw new DomainException('Akun ini tidak berhak mencatat keluar/masuk asrama.');
            }
            if (!in_array($arah, DormMovement::DIRECTIONS, true)) {
                throw new DomainException("Arah '{$arah}' tidak dikenal (keluar / masuk).");
            }
            $tinggal = $this->tinggalAktif($siswa);
            if (!$tinggal) {
                throw new DomainException("Santri {$siswa->name} bukan penghuni asrama.");
            }

            $t = ($jam ? Carbon::parse($jam, $this->zona($siswa)) : now()->copy())->setTimezone(config('app.timezone'));
            if ($t->gt(now()->addMinutes(5))) {
                throw new DomainException('Jam tidak boleh lebih maju dari sekarang.');
            }

            return DB::transaction(fn () => $this->catat($siswa, $tinggal, $arah, $t, null, false, 'manual', $oleh, $catatan));
        });
    }

    /**
     * Inti pencatatan keluar/masuk. $arah null = ditentukan otomatis dari catatan sebelumnya.
     *
     * @return array{code: string, message: string, movement: ?DormMovement, leave: ?BoardingLeave}
     */
    private function catat(Student $siswa, DormResident $tinggal, ?string $arah, Carbon $t, ?SchoolDevice $alat, bool $offline, string $sumber, ?User $oleh, ?string $catatan): array
    {
        // Kunci baris siswa supaya dua tap bersamaan tidak sama-sama dianggap "keluar".
        Student::whereKey($siswa->id)->lockForUpdate()->first();

        if ($sumber === 'rfid') {
            $jeda = (int) ($siswa->unit?->tap_cooldown_seconds ?? 60);
            if ($jeda > 0) {
                $baruSaja = DormMovement::where('student_id', $siswa->id)
                    ->whereBetween('moved_at', [$t->copy()->subSeconds($jeda), $t->copy()->addSeconds($jeda)])
                    ->exists();
                if ($baruSaja) {
                    return ['code' => 'TAP_GANDA', 'message' => 'Tap sudah tercatat', 'movement' => null, 'leave' => null];
                }
            }
        }

        $sebelum = DormMovement::where('student_id', $siswa->id)
            ->where('moved_at', '<=', $t)
            ->orderByDesc('moved_at')->orderByDesc('id')
            ->first();
        $diLuar = $sebelum?->direction === 'keluar';

        if ($arah === null) {
            $arah = $diLuar ? 'masuk' : 'keluar';
        } elseif ($arah === 'keluar' && $diLuar) {
            throw new DomainException("Santri {$siswa->name} sudah tercatat keluar asrama.");
        } elseif ($arah === 'masuk' && !$diLuar) {
            throw new DomainException("Santri {$siswa->name} sudah tercatat di dalam asrama.");
        }

        $flag = null;
        $telat = 0;

        if ($arah === 'keluar') {
            $izin = BoardingLeave::where('student_id', $siswa->id)
                ->where('status', 'disetujui')
                ->where('depart_at', '<=', $t->copy()->addMinutes(self::BERANGKAT_LEBIH_AWAL_MENIT))
                ->where('return_due_at', '>=', $t)
                ->orderBy('depart_at')
                ->lockForUpdate()
                ->first();

            if ($izin) {
                $izin->forceFill(['status' => 'keluar', 'out_at' => $t])->save();
                $kode = 'KELUAR';
                $pesan = 'Keluar asrama (izin ' . $izin->type . ', kembali paling lambat ' . $izin->return_due_at->copy()->setTimezone($this->zona($siswa))->format('d/m H:i') . ')';
            } else {
                $flag = 'tanpa_izin';
                $kode = 'KELUAR_TANPA_IZIN';
                $pesan = 'Keluar asrama TANPA IZIN';
            }
        } else {
            $izin = BoardingLeave::where('student_id', $siswa->id)
                ->where('status', 'keluar')
                ->where('out_at', '<=', $t)
                ->orderByDesc('out_at')
                ->lockForUpdate()
                ->first();

            if ($izin) {
                $telat = $t->gt($izin->return_due_at) ? (int) min(65535, (int) $izin->return_due_at->diffInMinutes($t, true)) : 0;
                $izin->forceFill(['status' => 'selesai', 'in_at' => $t, 'late_minutes' => $telat])->save();
            } else {
                $telat = $this->telatJamMalam($siswa, $tinggal, $t);
            }

            if ($telat > 0) {
                $flag = 'terlambat';
                $kode = 'KEMBALI_TERLAMBAT';
                $pesan = "Kembali ke asrama, terlambat {$telat} menit";
            } else {
                $kode = 'KEMBALI';
                $pesan = 'Kembali ke asrama';
            }
        }

        $gerak = new DormMovement();
        $gerak->forceFill([
            'company_id'        => $siswa->company_id,
            'student_id'        => $siswa->id,
            'dormitory_id'      => $tinggal->dormitory_id,
            'direction'         => $arah,
            'moved_at'          => $t,
            'device_id'         => $alat?->id,
            'is_offline'        => $offline,
            'source'            => $sumber,
            'boarding_leave_id' => $izin?->id,
            'flag'              => $flag,
            'late_minutes'      => $telat,
            'notes'             => $catatan ? mb_substr($catatan, 0, 255) : null,
            'recorded_by'       => $oleh?->id,
        ])->save();

        event(new DormMovementRecorded($gerak->id, $offline));

        return ['code' => $kode, 'message' => $pesan, 'movement' => $gerak, 'leave' => $izin];
    }

    /** Menit terlambat terhadap jam malam asrama (0 kalau tidak terlambat / asrama tanpa jam malam). */
    private function telatJamMalam(Student $siswa, DormResident $tinggal, Carbon $t): int
    {
        $jamMalam = $tinggal->dormitory?->curfew_time;
        if (!$jamMalam) {
            return 0;
        }

        $lokal = $t->copy()->setTimezone($this->zona($siswa));
        $hari = $lokal->format('H:i:s') < self::BATAS_DINI_HARI ? $lokal->copy()->subDay() : $lokal->copy();
        $batas = Carbon::parse($hari->toDateString() . ' ' . $jamMalam, $lokal->getTimezone());

        return $lokal->gt($batas) ? (int) min(65535, (int) $batas->diffInMinutes($lokal, true)) : 0;
    }

    // =================================================================
    // PEMANTAUAN
    // =================================================================

    /**
     * Izin yang sudah lewat batas kembali tetapi santrinya belum tap masuk:
     * kirim BoardingLeaveOverdue (satu kali per izin). Aman dijalankan berulang.
     */
    public function markOverdue(?CarbonInterface $sekarang = null, ?int $companyId = null): int
    {
        $sekarang = ($sekarang ? Carbon::instance($sekarang) : now()->copy())->setTimezone(config('app.timezone'));
        $jumlah = 0;

        BoardingLeave::query()
            ->withoutGlobalScope('school')
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->where('status', 'keluar')
            ->whereNull('overdue_notified_at')
            ->where('return_due_at', '<', $sekarang)
            ->orderBy('id')
            ->each(function (BoardingLeave $izin) use ($sekarang, &$jumlah) {
                $kena = BoardingLeave::withoutGlobalScope('school')
                    ->whereKey($izin->id)
                    ->whereNull('overdue_notified_at')
                    ->update(['overdue_notified_at' => $sekarang, 'updated_at' => now()]);
                if ($kena) {
                    $jumlah++;
                    event(new BoardingLeaveOverdue($izin->id));
                }
            });

        return $jumlah;
    }

    /**
     * Santri yang SAAT INI tercatat di luar asrama (catatan terakhirnya "keluar").
     *
     * @return EloquentCollection<int, DormMovement> catatan keluar terakhir tiap santri (dengan student & leave)
     */
    public function outsideNow(int $companyId, ?int $dormitoryId = null): EloquentCollection
    {
        $ids = DB::table('dorm_movements as m')
            ->where('m.company_id', $companyId)
            ->where('m.direction', 'keluar')
            ->when($dormitoryId, fn ($q) => $q->where('m.dormitory_id', $dormitoryId))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('dorm_movements as n')
                ->whereColumn('n.student_id', 'm.student_id')
                ->where(fn ($w) => $w->whereColumn('n.moved_at', '>', 'm.moved_at')
                    ->orWhere(fn ($x) => $x->whereColumn('n.moved_at', 'm.moved_at')->whereColumn('n.id', '>', 'm.id'))))
            ->pluck('m.id');

        return DormMovement::forSchool($companyId)
            ->whereIn('id', $ids)
            ->with(['student', 'leave'])
            ->orderBy('moved_at')
            ->get();
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function tinggalAktif(Student $siswa): ?DormResident
    {
        return DormResident::forSchool((int) $siswa->company_id)
            ->where('student_id', $siswa->id)
            ->whereNull('end_date')
            ->with('dormitory')
            ->first();
    }

    private function pegawaiSekolah(User $u, int $companyId): bool
    {
        return $u->is_active
            && (int) $u->company_id === $companyId
            && in_array($u->role, SchoolStaff::ROLES, true);
    }

    private function zona(Student $siswa): string
    {
        return $siswa->unit?->timezone ?: config('app.timezone');
    }

    private function badan(Student $siswa, DormResident $tinggal, array $r): array
    {
        $g = $r['movement'];
        $lokal = ($g?->moved_at ?? now())->copy()->setTimezone($this->zona($siswa));

        return array_filter([
            'success'      => true,
            'code'         => $r['code'],
            'name'         => $siswa->name,
            'kind'         => 'siswa',
            'date'         => $lokal->toDateString(),
            'time'         => $lokal->format('H:i'),
            'direction'    => $g?->direction,
            'flag'         => $g?->flag,
            'late_minutes' => $g?->late_minutes,
            'dormitory'    => $tinggal->dormitory?->name,
            'leave_id'     => $r['leave']?->id,
            'message'      => $r['message'],
        ], fn ($v) => $v !== null);
    }

    private function hasil(int $http, array $body): array
    {
        return ['http' => $http, 'body' => $body];
    }
}
