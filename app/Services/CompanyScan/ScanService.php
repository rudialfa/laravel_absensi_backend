<?php

namespace App\Services\CompanyScan;

use App\Models\Attendance;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\CompanySubscription;
use App\Models\Hardware\Device;
use App\Models\Shift;
use App\Models\User;
use App\Modules\NameCard\Services\QrCardService;
use App\Services\AttendancePhotoService;
use App\Services\AttendanceRuleService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * H3: proses satu scan QR kartu nama di stasiun (kios web atau alat).
 *
 * Masuk / pulang otomatis:
 *   - scan pertama hari itu                         -> absen MASUK (telat dihitung dengan aturan yang sama seperti absen HP)
 *   - scan berikutnya setelah jeda minimal (60 mnt) -> absen PULANG
 *   - scan sesudah pulang                           -> jam pulang diperbarui
 *   - scan terlalu cepat / dobel                    -> "ulang", data tidak berubah
 * Shift malam: bila hari ini belum absen dan kemarin masih terbuka dengan shift lewat tengah malam, scan = pulang untuk kemarin.
 * Absen ditulis ke baris attendances yang sama dengan absen HP (unik per karyawan per tanggal).
 */
class ScanService
{
    public const ALASAN = [
        'stasiun_nonaktif' => 'Stasiun scan ini dinonaktifkan.',
        'perusahaan_nonaktif' => 'Perusahaan sedang dinonaktifkan.',
        'alat_ditarik' => 'Alat ini sudah tidak terdaftar di perusahaan Anda.',
        'scan_mati' => 'Absen scan belum diaktifkan HR.',
        'langganan' => 'Langganan aplikasi perusahaan sudah berakhir.',
        'waktu_tidak_wajar' => 'Waktu scan tidak wajar. Periksa jam alat.',
        'kartu_tidak_dikenal' => 'Kartu tidak dikenal atau sudah diganti.',
        'qr_kedaluwarsa' => 'QR aplikasi sudah kedaluwarsa. Buka ulang kartu nama di aplikasi.', // C17
        'kartu_cetak_dimatikan' => 'Kartu cetak tidak berlaku untuk absen. Pakai QR di aplikasi.', // C17
        'karyawan_nonaktif' => 'Akun karyawan tidak aktif.',
        'baru_masuk' => 'Sudah absen masuk.',
        'sudah_pulang' => 'Sudah absen pulang.',
    ];

    public function __construct(
        private AttendanceRuleService $rules,
        private AttendancePhotoService $photos,
        private QrCardService $cards,
    ) {}

    /** Kenapa stasiun tidak menerima scan sekarang (null = siap). */
    public function alasanTutup(ScanStation $st): ?string
    {
        $c = $st->company;
        if (! $st->is_active) {
            return 'stasiun_nonaktif';
        }
        if (! $c || $c->type !== 'company' || ! $c->is_active) {
            return 'perusahaan_nonaktif';
        }
        if ($st->hardware_device_id) {
            $alat = Device::find($st->hardware_device_id);
            if (! $alat || (int) $alat->company_id !== (int) $c->id || ! in_array($alat->status, Device::DI_PELANGGAN, true)) {
                return 'alat_ditarik';
            }
        }
        if (! ScanSetting::untuk((int) $c->id)->enabled) {
            return 'scan_mati';
        }
        $sub = CompanySubscription::where('company_id', $c->id)->first();
        if (! $sub || ! $sub->syncStatus()->isActive()) {
            return 'langganan';
        }

        return null;
    }

    /**
     * @param  string|null  $foto  base64 dari webcam kios (opsional)
     * @param  string|null  $ref   nomor unik dari alat; scan dengan nomor yang sama dikirim ulang -> hasil lama dikembalikan
     */
    public function proses(ScanStation $st, string $qr, ?Carbon $waktu = null, ?string $foto = null, ?string $ref = null): array
    {
        $ref = $ref !== null && trim($ref) !== '' ? trim($ref) : null;
        if ($ref && ($lama = ScanLog::where('station_id', $st->id)->where('client_ref', $ref)->first())) {
            return $this->hasil($lama, true);
        }

        $sekarang = Carbon::now();
        $at = $waktu ? $waktu->copy()->setTimezone(config('app.timezone')) : $sekarang->copy();

        if ($alasan = $this->alasanTutup($st)) {
            return $this->hasil($this->catat($st, null, 'ditolak', $alasan, $at, $ref));
        }
        if ($at->gt($sekarang->copy()->addMinutes(5)) || $at->lt($sekarang->copy()->subHours(48))) {
            return $this->hasil($this->catat($st, null, 'ditolak', 'waktu_tidak_wajar', $at, $ref));
        }

        [$kartu, $tolak] = app(\App\Services\CompanyScan\QrDinamis::class)->periksa($qr, (int) $st->company_id, $at); // C17: QR dinamis aplikasi + kartu cetak
        if (! $kartu || $tolak) {
            return $this->hasil($this->catat($st, $kartu ? User::find($kartu->employee_id) : null, 'ditolak', $tolak ?? 'kartu_tidak_dikenal', $at, $ref));
        }
        $user = User::find($kartu->employee_id);
        if (! $user || ! $user->is_active || (int) $user->company_id !== (int) $st->company_id
            || ! in_array($user->role, config('namecard.employee_roles', ['employee', 'hr']), true)) {
            return $this->hasil($this->catat($st, $user, 'ditolak', 'karyawan_nonaktif', $at, $ref));
        }

        $setelan = ScanSetting::untuk((int) $st->company_id);
        $pathFoto = null;
        if ($foto && $st->kind === 'kiosk' && $setelan->kiosk_photo) {
            try {
                $pathFoto = $this->photos->storeBase64($foto, 'photo');
            } catch (ValidationException) {
                $pathFoto = null; // foto rusak tidak menggagalkan absen
            }
        }

        try {
            $log = DB::transaction(fn () => $this->absen($st, $user, $at, $setelan, $pathFoto, $ref));
        } catch (QueryException $e) {
            // Dua scan bersamaan untuk karyawan yang sama: yang kedua dianggap scan ulang.
            $this->photos->delete($pathFoto);
            if ($ref && ($lama = ScanLog::where('station_id', $st->id)->where('client_ref', $ref)->first())) {
                return $this->hasil($lama, true);
            }
            return $this->hasil($this->catat($st, $user, 'ulang', 'baru_masuk', $at, null));
        } catch (Throwable $e) {
            $this->photos->delete($pathFoto);
            throw $e;
        }

        if (! in_array($log->result, ['masuk', 'pulang'], true)) {
            $this->photos->delete($pathFoto);
        }

        return $this->hasil($log);
    }

    private function absen(ScanStation $st, User $user, Carbon $at, ScanSetting $setelan, ?string $foto, ?string $ref): ScanLog
    {
        $company = $st->company;
        $tanggal = $at->toDateString();

        $hariIni = Attendance::where('user_id', $user->id)->whereDate('date', $tanggal)->lockForUpdate()->first();
        $kemarin = null;
        if (! $hariIni || ! $hariIni->time_in) {
            $k = Attendance::where('user_id', $user->id)->whereDate('date', $at->copy()->subDay()->toDateString())
                ->whereNotNull('time_in')->whereNull('time_out')->lockForUpdate()->first();
            if ($k && $k->scheduled_in && $k->scheduled_out && $k->scheduled_out < $k->scheduled_in) {
                $kemarin = $k; // shift malam yang belum pulang
            }
        }

        // ---------- MASUK ----------
        if (! $kemarin && (! $hariIni || ! $hariIni->time_in)) {
            $izin = $this->rules->approvedPermissionsOn($user->id, (int) $company->id, $tanggal);
            $shift = $this->rules->resolveShift($user, $tanggal);
            $jadwalMasuk = $this->rules->scheduledIn($shift, $company, $tanggal);
            $jadwalPulang = $this->rules->scheduledOut($shift, $company, $tanggal);
            $telat = $this->rules->calcLate($shift, $company, $at, $tanggal, $izin);

            $att = $hariIni ?? new Attendance(['company_id' => $company->id, 'user_id' => $user->id, 'date' => $tanggal]);
            $catatan = trim(implode(' | ', array_filter([$att->note, $this->rules->buildNote($telat['permission']), "Scan kartu: {$st->name}"])));
            $att->forceFill([
                'company_id' => $company->id,
                'marked_by' => null,
                'shift_id' => $shift?->id,
                'scheduled_in' => $jadwalMasuk?->format('H:i:s'),
                'scheduled_out' => $jadwalPulang?->format('H:i:s'),
                'time_in' => $at->format('H:i:s'),
                'latlon_in' => null,
                'photo_in' => $foto,
                'distance_in_m' => null,
                'is_outside_radius_in' => false,
                'status' => $telat['late_minutes'] > 0 ? 'late' : 'on_time',
                'late_minutes' => $telat['late_minutes'],
                'face_verified' => false,
                'permission_id' => $telat['permission']?->id ?? $att->permission_id,
                'note' => $catatan !== '' ? $catatan : null,
                'in_method' => 'qr',
                'in_station_id' => $st->id,
            ])->save();

            return $this->catat($st, $user, 'masuk', null, $at, $ref, $att, $foto);
        }

        // ---------- PULANG ----------
        $att = $kemarin ?? $hariIni;
        $tglKerja = $att->date->toDateString();
        $jamMasuk = Carbon::parse($tglKerja . ' ' . $att->time_in, config('app.timezone'));
        if ($kemarin === null && $jamMasuk->gt($at)) {
            return $this->catat($st, $user, 'ulang', 'baru_masuk', $at, $ref, $att);
        }

        if (! $att->time_out) {
            if ((int) $jamMasuk->diffInMinutes($at, true) < $setelan->min_out_minutes) {
                return $this->catat($st, $user, 'ulang', 'baru_masuk', $at, $ref, $att);
            }
        } else {
            $jamPulang = Carbon::parse($tglKerja . ' ' . $att->time_out, config('app.timezone'));
            if ($jamPulang->lt($jamMasuk)) {
                $jamPulang->addDay(); // pulang lewat tengah malam
            }
            if ($at->lte($jamPulang->copy()->addMinute())) {
                return $this->catat($st, $user, 'ulang', 'sudah_pulang', $at, $ref, $att);
            }
        }

        $izin = $this->rules->approvedPermissionsOn($user->id, (int) $company->id, $tglKerja);
        $shift = $att->shift_id ? Shift::find($att->shift_id) : null;
        $awal = $this->rules->calcEarlyLeave($shift, $company, $at, $tglKerja, $izin);

        $isi = [
            'time_out' => $at->format('H:i:s'),
            'latlon_out' => null,
            'distance_out_m' => null,
            'is_outside_radius_out' => false,
            'early_leave_minutes' => $awal['early_leave_minutes'],
            'out_method' => 'qr',
            'out_station_id' => $st->id,
        ];
        if ($foto) {
            $isi['photo_out'] = $foto;
        }
        if (! $att->permission_id && $awal['permission']) {
            $isi['permission_id'] = $awal['permission']->id;
            $isi['note'] = trim(($att->note ? $att->note . ' | ' : '') . $this->rules->buildNote($awal['permission']));
        }
        $att->forceFill($isi)->save();

        return $this->catat($st, $user, 'pulang', null, $at, $ref, $att, $foto);
    }

    private function catat(ScanStation $st, ?User $user, string $hasil, ?string $alasan, Carbon $at, ?string $ref, ?Attendance $att = null, ?string $foto = null): ScanLog
    {
        return ScanLog::create([
            'company_id' => $st->company_id, 'station_id' => $st->id, 'user_id' => $user?->id, 'attendance_id' => $att?->id,
            'result' => $hasil, 'reason' => $alasan, 'client_ref' => $ref, 'photo' => $foto, 'scanned_at' => $at,
        ]);
    }

    /** Jawaban untuk kios / alat. */
    public function hasil(ScanLog $log, bool $dobel = false): array
    {
        $log->loadMissing('user');
        $att = $log->attendance_id ? Attendance::find($log->attendance_id) : null;
        $jam = $log->scanned_at->copy()->setTimezone(config('app.timezone'))->format('H:i');
        $nama = $log->user?->name;

        $pesan = match ($log->result) {
            'masuk' => "Absen masuk {$jam}" . ($att && $att->late_minutes > 0 ? " (terlambat {$att->late_minutes} menit)" : ' (tepat waktu)'),
            'pulang' => "Absen pulang {$jam}" . ($att && $att->early_leave_minutes > 0 ? " (pulang {$att->early_leave_minutes} menit lebih awal)" : ''),
            'ulang' => $log->reason === 'sudah_pulang'
                ? 'Sudah absen pulang pukul ' . substr((string) $att?->time_out, 0, 5) . '.'
                : 'Sudah absen masuk pukul ' . substr((string) $att?->time_in, 0, 5) . '. Scan lagi saat pulang.',
            default => self::ALASAN[$log->reason] ?? 'Scan ditolak.',
        };

        return [
            'ok' => in_array($log->result, ['masuk', 'pulang', 'ulang'], true),
            'result' => $log->result,
            'reason' => $log->reason,
            'message' => $pesan,
            'duplicate' => $dobel,
            'scanned_at' => $log->scanned_at->toIso8601String(),
            'employee' => $log->user ? [
                'name' => $nama,
                'position' => $log->user->position,
                'department' => $log->user->department,
            ] : null,
            'attendance' => $att ? [
                'date' => $att->date?->toDateString(),
                'time_in' => $att->time_in,
                'time_out' => $att->time_out,
                'status' => $att->status,
                'late_minutes' => (int) $att->late_minutes,
                'early_leave_minutes' => (int) $att->early_leave_minutes,
            ] : null,
            'log_id' => $log->id,
        ];
    }
}
