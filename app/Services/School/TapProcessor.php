<?php

namespace App\Services\School;

use App\Events\School\AttendanceRecorded;
use App\Models\School\DeviceTap;
use App\Models\School\RfidCard;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * Logika satu tap kartu di perangkat mode GERBANG (absensi harian masuk/pulang).
 * Tap di perangkat mode KEGIATAN diteruskan ke ActivityService::handleTap() (tahap S5a).
 * Tap di perangkat mode ASRAMA diteruskan ke BoardingService::handleTap() (tahap S5b).
 * Jam masuk/pulang/terlambat & hari sekolah mengikuti SchoolHoursService (per hari/kelas/shift, jadwal pegawai - tahap S7a).
 * Dipakai untuk tap online (jam = sekarang) maupun tap dari antrean offline ESP32
 * (jam = saat kartu ditempel).
 *
 * Aturan (jam lokal unit, lihat pengaturan di school_units):
 * - Siswa: hari libur / bukan hari sekolah -> LIBUR; sebelum gate_open_at -> TERLALU_PAGI.
 * - Tap sebelum check_out_earliest = MASUK; sesudahnya = PULANG.
 * - Masuk sesudah late_after (pegawai: staff_late_after) = terlambat.
 * - Tap ulang dalam tap_cooldown_seconds diabaikan (TAP_GANDA).
 * - Tap offline yang sama tidak pernah tercatat dua kali (device_id + queue_id + seq).
 * - Tap masuk offline yang lebih awal menggantikan jam masuk yang lebih lambat.
 * - Tap pulang yang tiba sebelum tap masuknya disimpan (BELUM_MASUK) lalu diterapkan
 *   otomatis begitu tap masuknya tiba.
 *
 * Hasil: ['http' => kode HTTP, 'body' => ['success', 'code', 'message', ...]].
 */
class TapProcessor
{
    public const MAX_OFFLINE_DAYS = 7;

    public const MAX_FUTURE_SECONDS = 300;

    /** Kode yang berarti tap ini "berhasil dicatat" (dipakai untuk jeda tap ganda). */
    public const KODE_TERCATAT = ['OK_MASUK', 'OK_PULANG', 'SUDAH_MASUK', 'SUDAH_PULANG', 'MASUK_DIPERBARUI', 'PULANG_DIPERBARUI', 'BELUM_MASUK', 'PULANG_TERTUNDA_DITERAPKAN'];

    public function __construct(private RfidCardService $kartu, private ActivityService $kegiatan, private BoardingService $asrama, private SchoolHoursService $jamSekolah)
    {
    }

    public function process(SchoolDevice $alat, string $uid, ?CarbonInterface $jamTap = null, bool $offline = false, ?int $queueId = null, ?int $seq = null): array
    {
        return SchoolContext::run((int) $alat->company_id, function () use ($alat, $uid, $jamTap, $offline, $queueId, $seq) {
            $t = ($jamTap ? Carbon::instance($jamTap) : now())->copy()->setTimezone(config('app.timezone'));

            // 1) Klaim nomor tap ini. Gagal di UNIQUE = tap offline ini sudah pernah diproses.
            $log = new DeviceTap();
            try {
                $log->forceFill([
                    'company_id'  => $alat->company_id,
                    'device_id'   => $alat->id,
                    'queue_id'    => $queueId,
                    'seq'         => $seq,
                    'uid'         => substr(strtoupper(trim($uid)), 0, 32),
                    'tapped_at'   => $t,
                    'is_offline'  => $offline,
                    'result_code' => 'PROCESSING',
                ])->save();
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) == 1062 && $queueId !== null && $seq !== null) {
                    $asli = DeviceTap::where('device_id', $alat->id)->where('queue_id', $queueId)->where('seq', $seq)->value('result_code');

                    return $this->hasil(200, ['success' => true, 'code' => 'DUPLICATE', 'original' => $asli, 'message' => 'Tap ini sudah tercatat']);
                }
                throw $e;
            }

            // 2) Proses. Kalau error tak terduga, klaim dilepas supaya perangkat bisa mengirim ulang.
            try {
                $hasil = $this->tangani($alat, $uid, $t, $offline, $log);
            } catch (Throwable $e) {
                $log->delete();
                throw $e;
            }

            $log->forceFill([
                'result_code' => $hasil['body']['code'],
                'message'     => isset($hasil['body']['message']) ? mb_substr($hasil['body']['message'], 0, 255) : null,
            ])->save();

            return $hasil;
        });
    }

    private function tangani(SchoolDevice $alat, string $uid, Carbon $t, bool $offline, DeviceTap $log): array
    {
        if (!$alat->is_active) {
            return $this->gagal(403, 'DEVICE_INACTIVE', 'Perangkat dinonaktifkan');
        }

        try {
            $uid = RfidCard::normalizeUid($uid);
        } catch (\InvalidArgumentException) {
            return $this->gagal(422, 'INVALID_UID', 'UID kartu tidak valid');
        }
        $log->uid = $uid;

        if ($offline) {
            if ($t->gt(now()->addSeconds(self::MAX_FUTURE_SECONDS))) {
                return $this->gagal(422, 'TIME_INVALID', 'Jam tap lebih maju dari jam server');
            }
            if ($t->lt(now()->subDays(self::MAX_OFFLINE_DAYS))) {
                return $this->gagal(422, 'TOO_OLD', 'Tap offline terlalu lama tersimpan');
            }
        }

        $kartu = $this->kartu->findActive((int) $alat->company_id, $uid);
        $orang = $kartu?->cardable;
        if (!$orang) {
            return $this->gagal(404, 'CARD_NOT_FOUND', 'Kartu tidak terdaftar');
        }
        $log->cardable_type = $kartu->cardable_type;
        $log->cardable_id   = $kartu->cardable_id;

        if ($alat->mode === 'kegiatan') {
            return $this->kegiatan->handleTap($alat, $orang, $t, $offline, $log);
        }

        if ($alat->mode === 'asrama') {
            return $this->asrama->handleTap($alat, $orang, $t, $offline, $log);
        }

        if ($alat->mode !== 'gerbang') {
            return $this->gagal(422, 'MODE_BELUM_DIDUKUNG', "Mode {$alat->mode} tidak dikenal", ['name' => $orang->name]);
        }

        if ($orang instanceof Student) {
            if ($orang->status !== 'aktif') {
                return $this->gagal(403, 'STUDENT_INACTIVE', 'Siswa tidak aktif', ['name' => $orang->name]);
            }

            return $this->catat('siswa', $orang, $orang->unit, $alat, $t, $offline, $log);
        }

        if ($orang instanceof User) {
            $staf = SchoolStaff::where('user_id', $orang->id)->first();
            if (!$orang->is_active || ($staf && !$staf->is_active)) {
                return $this->gagal(403, 'STAFF_INACTIVE', 'Pegawai tidak aktif', ['name' => $orang->name]);
            }
            $unit = $staf?->unit ?? $alat->unit ?? SchoolUnit::orderBy('id')->first();
            if (!$unit) {
                return $this->gagal(422, 'NO_UNIT', 'Lembaga belum punya unit sekolah');
            }

            return $this->catat('pegawai', $orang, $unit, $alat, $t, $offline, $log);
        }

        return $this->gagal(404, 'CARD_NOT_FOUND', 'Kartu tidak terdaftar');
    }

    /** Alur masuk/pulang yang sama untuk siswa dan pegawai. */
    private function catat(string $jenis, Model $orang, SchoolUnit $unit, SchoolDevice $alat, Carbon $t, bool $offline, DeviceTap $log): array
    {
        $siswa   = $jenis === 'siswa';
        $lokal   = $t->copy()->setTimezone($unit->timezone ?: config('app.timezone'));
        $tanggal = $lokal->toDateString();
        $jam     = $lokal->format('H:i:s');
        $dasar   = ['name' => $orang->name, 'kind' => $jenis, 'date' => $tanggal, 'time' => $lokal->format('H:i')];
        $aturan  = $siswa ? $this->jamSekolah->siswa($unit, $orang->currentClass, $tanggal) : $this->jamSekolah->pegawai($unit, $orang, $tanggal);

        if ($siswa) {
            if (!$aturan->hariSekolah) {
                return $this->gagal(200, 'LIBUR', 'Hari ini libur', $dasar);
            }
            if ($jam < $aturan->gateOpen) {
                return $this->gagal(200, 'TERLALU_PAGI', 'Belum waktunya absen', $dasar);
            }
        }

        // Jeda tap ganda
        $jeda = (int) $unit->tap_cooldown_seconds;
        if ($jeda > 0) {
            $baruSaja = DeviceTap::query()
                ->where('cardable_type', $log->cardable_type)
                ->where('cardable_id', $log->cardable_id)
                ->where('id', '!=', $log->id)
                ->whereIn('result_code', self::KODE_TERCATAT)
                ->whereBetween('tapped_at', [$t->copy()->subSeconds($jeda), $t->copy()->addSeconds($jeda)])
                ->exists();
            if ($baruSaja) {
                return $this->hasil(200, $dasar + ['success' => true, 'code' => 'TAP_GANDA', 'message' => 'Tap sudah tercatat']);
            }
        }

        $model    = $siswa ? StudentAttendance::class : StaffAttendance::class;
        $fk       = $siswa ? 'student_id' : 'user_id';
        $jamMasuk = $aturan->checkIn;
        $batas    = $aturan->lateAfter;
        $pulang   = $jam >= $aturan->checkOutEarliest;

        $absen = $model::where($fk, $orang->id)->where('date', $tanggal)->first();

        // ---- Belum ada jam masuk ----
        if (!$absen || $absen->check_in_at === null) {
            if ($pulang) {
                return $this->hasil(200, $dasar + ['success' => false, 'code' => 'BELUM_MASUK', 'message' => 'Belum absen masuk']);
            }

            [$status, $telat] = $this->statusMasuk($lokal, $tanggal, $jamMasuk, $batas, $unit);

            if ($absen) {
                // Baris dari izin/sakit (manual) atau alpa (otomatis): isi jam masuknya.
                $absen->forceFill([
                    'status'             => in_array($absen->status, ['izin', 'sakit', 'dinas'], true) ? $absen->status : $status,
                    'late_minutes'       => $telat,
                    'check_in_at'        => $t,
                    'check_in_device_id' => $alat->id,
                    'check_in_offline'   => $offline,
                    'source'             => 'rfid',
                ])->save();
            } else {
                $absen = new $model();
                $absen->forceFill([
                    'company_id'         => $unit->company_id,
                    'school_unit_id'     => $unit->id,
                    $fk                  => $orang->id,
                    'date'               => $tanggal,
                    'status'             => $status,
                    'late_minutes'       => $telat,
                    'check_in_at'        => $t,
                    'check_in_device_id' => $alat->id,
                    'check_in_offline'   => $offline,
                    'source'             => 'rfid',
                ] + ($siswa ? ['school_class_id' => $orang->current_class_id] : []));

                try {
                    $absen->save();
                } catch (QueryException $e) {
                    if (($e->errorInfo[1] ?? null) != 1062) {
                        throw $e;
                    }
                    // Dua tap bersamaan: yang lain sudah membuat baris hari ini.
                    $absen = $model::where($fk, $orang->id)->where('date', $tanggal)->first();
                    if ($offline && $absen && $absen->check_in_at && $t->lt($absen->check_in_at)) {
                        $this->majukanMasuk($absen, $t, $alat, $lokal, $tanggal, $jamMasuk, $batas, $unit);
                    }

                    return $this->hasil(200, $dasar + ['success' => true, 'code' => 'SUDAH_MASUK', 'message' => 'Sudah absen masuk']);
                }
            }

            event(new AttendanceRecorded($jenis, $absen->id, 'masuk', $offline));
            $this->terapkanPulangTertunda($absen, $log, $lokal, $jenis);

            return $this->hasil(200, $dasar + ['success' => true, 'code' => 'OK_MASUK', 'status' => $absen->status, 'late_minutes' => $absen->late_minutes, 'message' => 'Absen masuk tercatat']);
        }

        // ---- Sudah masuk, tap di jam masuk ----
        if (!$pulang) {
            if ($offline && $t->lt($absen->check_in_at)) {
                $this->majukanMasuk($absen, $t, $alat, $lokal, $tanggal, $jamMasuk, $batas, $unit);

                return $this->hasil(200, $dasar + ['success' => true, 'code' => 'MASUK_DIPERBARUI', 'status' => $absen->status, 'message' => 'Jam masuk diperbarui']);
            }

            return $this->hasil(200, $dasar + ['success' => true, 'code' => 'SUDAH_MASUK', 'status' => $absen->status, 'message' => 'Sudah absen masuk']);
        }

        // ---- Tap pulang ----
        if ($absen->check_out_at === null) {
            $absen->forceFill(['check_out_at' => $t, 'check_out_device_id' => $alat->id, 'check_out_offline' => $offline])->save();
            event(new AttendanceRecorded($jenis, $absen->id, 'pulang', $offline));

            return $this->hasil(200, $dasar + ['success' => true, 'code' => 'OK_PULANG', 'status' => $absen->status, 'message' => 'Absen pulang tercatat']);
        }

        if ($offline && $t->lt($absen->check_out_at) && $t->gt($absen->check_in_at)) {
            // Tap pulang PERTAMA yang berlaku.
            $absen->forceFill(['check_out_at' => $t, 'check_out_device_id' => $alat->id, 'check_out_offline' => true])->save();

            return $this->hasil(200, $dasar + ['success' => true, 'code' => 'PULANG_DIPERBARUI', 'message' => 'Jam pulang diperbarui']);
        }

        return $this->hasil(200, $dasar + ['success' => true, 'code' => 'SUDAH_PULANG', 'message' => 'Sudah absen pulang']);
    }

    /** @return array{0: string, 1: int} [status, menit terlambat] */
    private function statusMasuk(Carbon $lokal, string $tanggal, string $jamMasuk, string $batas, SchoolUnit $unit): array
    {
        if ($lokal->format('H:i:s') <= $batas) {
            return ['hadir', 0];
        }

        $mulai = Carbon::parse("{$tanggal} {$jamMasuk}", $lokal->getTimezone());

        return ['terlambat', (int) min(65535, max(0, $mulai->diffInMinutes($lokal, false)))];
    }

    private function majukanMasuk(Model $absen, Carbon $t, SchoolDevice $alat, Carbon $lokal, string $tanggal, string $jamMasuk, string $batas, SchoolUnit $unit): void
    {
        [$status, $telat] = $this->statusMasuk($lokal, $tanggal, $jamMasuk, $batas, $unit);

        $absen->forceFill([
            'check_in_at'        => $t,
            'check_in_device_id' => $alat->id,
            'check_in_offline'   => true,
            'status'             => in_array($absen->status, ['izin', 'sakit', 'dinas'], true) ? $absen->status : $status,
            'late_minutes'       => $telat,
        ])->save();
    }

    /** Tap pulang yang tiba lebih dulu (BELUM_MASUK) diterapkan begitu tap masuknya tercatat. */
    private function terapkanPulangTertunda(Model $absen, DeviceTap $log, Carbon $lokal, string $jenis): void
    {
        if ($absen->check_out_at !== null) {
            return;
        }

        $akhirHari = $lokal->copy()->endOfDay()->setTimezone(config('app.timezone'));

        $tertunda = DeviceTap::query()
            ->where('cardable_type', $log->cardable_type)
            ->where('cardable_id', $log->cardable_id)
            ->where('result_code', 'BELUM_MASUK')
            ->where('tapped_at', '>', $absen->check_in_at)
            ->where('tapped_at', '<=', $akhirHari)
            ->orderBy('tapped_at')
            ->first();

        if (!$tertunda) {
            return;
        }

        $absen->forceFill([
            'check_out_at'        => $tertunda->tapped_at,
            'check_out_device_id' => $tertunda->device_id,
            'check_out_offline'   => $tertunda->is_offline,
        ])->save();

        $tertunda->forceFill(['result_code' => 'PULANG_TERTUNDA_DITERAPKAN'])->save();

        event(new AttendanceRecorded($jenis, $absen->id, 'pulang', true));
    }

    private function gagal(int $http, string $kode, string $pesan, array $tambahan = []): array
    {
        return $this->hasil($http, $tambahan + ['success' => false, 'code' => $kode, 'message' => $pesan]);
    }

    private function hasil(int $http, array $body): array
    {
        return ['http' => $http, 'body' => $body];
    }
}
