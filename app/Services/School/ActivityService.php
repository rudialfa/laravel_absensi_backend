<?php

namespace App\Services\School;

use App\Events\School\ActivityAttendanceRecorded;
use App\Models\School\ActivityAttendance;
use App\Models\School\ActivityMember;
use App\Models\School\ActivitySchedule;
use App\Models\School\DeviceTap;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentLeaveRequest;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kegiatan (ekskul, ibadah berjamaah, upacara, kajian, les):
 * - pengelolaan peserta, kelas, dan perangkat
 * - tap kartu di perangkat mode KEGIATAN (dipanggil dari TapProcessor)
 * - alpa otomatis untuk kegiatan wajib setelah sesi selesai
 * - isi status manual (izin / sakit / hadir / alpa) oleh pembina
 */
class ActivityService
{
    // =================================================================
    // Pengelolaan
    // =================================================================

    public function addMember(SchoolActivity $k, Student $siswa, ?string $sejak = null): ActivityMember
    {
        if ($k->participant_scope !== 'anggota') {
            throw new DomainException('Kegiatan ini tidak memakai daftar anggota (cakupan: ' . $k->participant_scope . ').');
        }

        $m = ActivityMember::forSchool((int) $k->company_id)
            ->where('school_activity_id', $k->id)
            ->where('student_id', $siswa->id)
            ->first() ?? new ActivityMember();

        $m->forceFill([
            'company_id'         => $k->company_id,
            'school_activity_id' => $k->id,
            'student_id'         => $siswa->id,
            'joined_at'          => $sejak ?? now()->toDateString(),
            'left_at'            => null,
        ])->save();

        return $m;
    }

    public function removeMember(SchoolActivity $k, Student $siswa, ?string $tanggal = null): void
    {
        ActivityMember::forSchool((int) $k->company_id)
            ->where('school_activity_id', $k->id)
            ->where('student_id', $siswa->id)
            ->whereNull('left_at')
            ->get()
            ->each(fn (ActivityMember $m) => $m->forceFill(['left_at' => $tanggal ?? now()->toDateString()])->save());
    }

    public function attachClass(SchoolActivity $k, SchoolClass $kelas): void
    {
        if ((int) $kelas->company_id !== (int) $k->company_id) {
            throw new DomainException('Kelas bukan milik lembaga kegiatan ini.');
        }
        $k->classes()->syncWithoutDetaching([$kelas->id => ['company_id' => $k->company_id]]);
    }

    public function attachDevice(SchoolActivity $k, SchoolDevice $alat): void
    {
        if ((int) $alat->company_id !== (int) $k->company_id) {
            throw new DomainException('Perangkat bukan milik lembaga kegiatan ini.');
        }
        if ($alat->mode !== 'kegiatan') {
            throw new DomainException('Hanya perangkat mode kegiatan yang bisa dihubungkan ke kegiatan.');
        }
        $k->devices()->syncWithoutDetaching([$alat->id => ['company_id' => $k->company_id]]);
    }

    /** Siswa aktif yang menjadi peserta kegiatan pada tanggal tertentu. */
    public function participants(SchoolActivity $k, string $tanggal): Builder
    {
        $q = Student::forSchool((int) $k->company_id)->where('status', 'aktif');

        return match ($k->participant_scope) {
            'unit' => $k->school_unit_id ? $q->where('school_unit_id', $k->school_unit_id) : $q,
            'kelas' => $q->whereIn('current_class_id', DB::table('activity_classes')->where('school_activity_id', $k->id)->select('school_class_id')),
            default => $q->whereIn('id', DB::table('activity_members')
                ->where('school_activity_id', $k->id)
                ->where(fn ($w) => $w->whereNull('joined_at')->orWhere('joined_at', '<=', $tanggal))
                ->where(fn ($w) => $w->whereNull('left_at')->orWhere('left_at', '>', $tanggal))
                ->select('student_id')),
        };
    }

    /**
     * Sesi kegiatan yang sedang buka di perangkat ini pada jam lokal tertentu.
     * Perangkat yang dihubungkan ke kegiatan tertentu hanya melayani kegiatan itu;
     * perangkat tanpa hubungan melayani semua kegiatan (sesuai unitnya).
     *
     * @return Collection<int, array{activity: SchoolActivity, schedule: ActivitySchedule, start: Carbon, end: Carbon}>
     */
    public function openSessions(SchoolDevice $alat, Carbon $lokal): Collection
    {
        $cid = (int) $alat->company_id;
        $terhubung = DB::table('activity_devices')->where('school_device_id', $alat->id)->pluck('school_activity_id');

        $kegiatan = SchoolActivity::forSchool($cid)
            ->where('is_active', true)
            ->when($terhubung->isNotEmpty(), fn ($q) => $q->whereIn('id', $terhubung))
            ->when($terhubung->isEmpty() && $alat->school_unit_id, fn ($q) => $q->where(fn ($w) => $w->whereNull('school_unit_id')->orWhere('school_unit_id', $alat->school_unit_id)))
            ->with('schedules')
            ->get();

        $tanggal = $lokal->toDateString();
        $hasil = collect();

        foreach ($kegiatan as $k) {
            if ($k->skip_holidays && SchoolHoliday::isHoliday($cid, $k->school_unit_id ?? $alat->school_unit_id, $tanggal)) {
                continue;
            }
            foreach ($k->schedules as $j) {
                if ($j->day_of_week !== null && $j->day_of_week !== $lokal->isoWeekday()) {
                    continue;
                }
                $mulai   = Carbon::parse("{$tanggal} {$j->start_time}", $lokal->getTimezone());
                $selesai = Carbon::parse("{$tanggal} {$j->end_time}", $lokal->getTimezone());
                if ($lokal->gte($mulai->copy()->subMinutes($k->open_before_minutes)) && $lokal->lte($selesai)) {
                    $hasil->push(['activity' => $k, 'schedule' => $j, 'start' => $mulai, 'end' => $selesai]);
                }
            }
        }

        return $hasil->sortBy(fn ($s) => $s['start']->timestamp)->values();
    }

    // =================================================================
    // Tap kartu (perangkat mode kegiatan) - dipanggil TapProcessor
    // =================================================================

    /** @return array{http: int, body: array} */
    public function handleTap(SchoolDevice $alat, Model $orang, Carbon $t, bool $offline, DeviceTap $log): array
    {
        if (!$orang instanceof Student) {
            return $this->hasil(200, ['success' => false, 'code' => 'BUKAN_PESERTA', 'name' => $orang->name, 'message' => 'Kartu pegawai tidak dicatat di perangkat kegiatan']);
        }
        if ($orang->status !== 'aktif') {
            return $this->hasil(403, ['success' => false, 'code' => 'STUDENT_INACTIVE', 'name' => $orang->name, 'message' => 'Siswa tidak aktif']);
        }

        $tz = $orang->unit?->timezone ?: config('app.timezone');
        $lokal = $t->copy()->setTimezone($tz);
        $tanggal = $lokal->toDateString();
        $dasar = ['name' => $orang->name, 'kind' => 'siswa', 'date' => $tanggal, 'time' => $lokal->format('H:i')];

        $sesi = $this->openSessions($alat, $lokal);
        if ($sesi->isEmpty()) {
            return $this->hasil(200, $dasar + ['success' => false, 'code' => 'TIDAK_ADA_KEGIATAN', 'message' => 'Tidak ada kegiatan yang sedang berlangsung']);
        }

        $pilih = $sesi->first(fn ($s) => $this->participants($s['activity'], $tanggal)->whereKey($orang->id)->exists());
        if (!$pilih) {
            return $this->hasil(200, $dasar + ['success' => false, 'code' => 'BUKAN_PESERTA', 'activity' => $sesi->first()['activity']->name, 'message' => 'Bukan peserta kegiatan ini']);
        }

        /** @var SchoolActivity $k */
        $k = $pilih['activity'];
        $j = $pilih['schedule'];
        [$status, $telat] = $this->statusHadir($k, $pilih['start'], $lokal);
        $dasar['activity'] = $k->name;

        $hadir = ActivityAttendance::where('activity_schedule_id', $j->id)->where('date', $tanggal)->where('student_id', $orang->id)->first();

        if ($hadir && $hadir->tapped_at !== null) {
            if ($offline && $t->lt($hadir->tapped_at)) {
                $hadir->forceFill([
                    'tapped_at'    => $t,
                    'device_id'    => $alat->id,
                    'is_offline'   => true,
                    'status'       => in_array($hadir->status, ['izin', 'sakit'], true) ? $hadir->status : $status,
                    'late_minutes' => $telat,
                ])->save();

                return $this->hasil(200, $dasar + ['success' => true, 'code' => 'HADIR_DIPERBARUI', 'status' => $hadir->status, 'message' => 'Jam hadir diperbarui']);
            }

            return $this->hasil(200, $dasar + ['success' => true, 'code' => 'SUDAH_HADIR', 'status' => $hadir->status, 'message' => 'Sudah tercatat hadir']);
        }

        if ($hadir) {
            // Baris izin / alpa yang sudah ada: isi jam tap-nya.
            $hadir->forceFill([
                'tapped_at'    => $t,
                'device_id'    => $alat->id,
                'is_offline'   => $offline,
                'status'       => in_array($hadir->status, ['izin', 'sakit'], true) ? $hadir->status : $status,
                'late_minutes' => $telat,
                'source'       => 'rfid',
            ])->save();
        } else {
            $hadir = new ActivityAttendance();
            $hadir->forceFill([
                'company_id'           => $k->company_id,
                'school_activity_id'   => $k->id,
                'activity_schedule_id' => $j->id,
                'student_id'           => $orang->id,
                'date'                 => $tanggal,
                'status'               => $status,
                'late_minutes'         => $telat,
                'tapped_at'            => $t,
                'device_id'            => $alat->id,
                'is_offline'           => $offline,
                'source'               => 'rfid',
            ]);
            try {
                $hadir->save();
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) != 1062) {
                    throw $e;
                }

                return $this->hasil(200, $dasar + ['success' => true, 'code' => 'SUDAH_HADIR', 'message' => 'Sudah tercatat hadir']);
            }
        }

        event(new ActivityAttendanceRecorded($hadir->id, $offline));

        return $this->hasil(200, $dasar + ['success' => true, 'code' => 'OK_HADIR', 'status' => $hadir->status, 'late_minutes' => $hadir->late_minutes, 'message' => 'Hadir di ' . $k->name]);
    }

    /** @return array{0: string, 1: int} */
    private function statusHadir(SchoolActivity $k, Carbon $mulai, Carbon $lokal): array
    {
        if ($lokal->lte($mulai->copy()->addMinutes($k->late_after_minutes))) {
            return ['hadir', 0];
        }

        return ['terlambat', (int) min(65535, (int) $mulai->diffInMinutes($lokal, true))];
    }

    // =================================================================
    // Alpa otomatis & status manual
    // =================================================================

    /**
     * Untuk kegiatan WAJIB: setelah sesi selesai, peserta yang belum tercatat diberi
     * status izin/sakit (kalau ada izin sekolah yang disetujui) atau alpa.
     * Tanpa $tanggal: sesi hari ini yang sudah selesai. Dengan $tanggal: semua sesi tanggal itu.
     * Aman dijalankan berulang.
     *
     * @return array{sessions: int, marked: int}
     */
    public function markAbsent(?CarbonInterface $sekarang = null, ?string $tanggal = null, ?int $companyId = null): array
    {
        $sekarang = $sekarang ? Carbon::instance($sekarang) : now();
        $hasil = ['sessions' => 0, 'marked' => 0];

        $lembaga = DB::table('companies')->where('type', 'school')->where('is_active', true)
            ->when($companyId, fn ($q) => $q->where('id', $companyId))
            ->pluck('id');

        foreach ($lembaga as $cid) {
            $cid = (int) $cid;
            $tzDefault = SchoolUnit::forSchool($cid)->orderBy('id')->value('timezone') ?: config('app.timezone');

            $kegiatan = SchoolActivity::forSchool($cid)->where('is_active', true)->where('is_mandatory', true)->with(['schedules', 'unit'])->get();

            foreach ($kegiatan as $k) {
                $lokal = $sekarang->copy()->setTimezone($k->unit?->timezone ?: $tzDefault);
                $tgl   = $tanggal ?? $lokal->toDateString();
                $hari  = Carbon::parse($tgl, $lokal->getTimezone());

                if ($k->skip_holidays && SchoolHoliday::isHoliday($cid, $k->school_unit_id, $tgl)) {
                    continue;
                }

                foreach ($k->schedules as $j) {
                    if ($j->day_of_week !== null && $j->day_of_week !== $hari->isoWeekday()) {
                        continue;
                    }
                    if ($tanggal === null && $lokal->lt(Carbon::parse("{$tgl} {$j->end_time}", $lokal->getTimezone()))) {
                        continue; // sesi belum selesai
                    }

                    $hasil['sessions']++;

                    $peserta = $this->participants($k, $tgl)
                        ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('activity_attendances')
                            ->whereColumn('activity_attendances.student_id', 'students.id')
                            ->where('activity_attendances.activity_schedule_id', $j->id)
                            ->where('activity_attendances.date', $tgl))
                        ->pluck('id');

                    if ($peserta->isEmpty()) {
                        continue;
                    }

                    $izin = StudentLeaveRequest::forSchool($cid)
                        ->whereIn('student_id', $peserta)
                        ->where('status', 'disetujui')
                        ->where('start_date', '<=', $tgl)
                        ->where('end_date', '>=', $tgl)
                        ->pluck('type', 'student_id');

                    $baris = $peserta->map(fn ($sid) => [
                        'company_id'           => $cid,
                        'school_activity_id'   => $k->id,
                        'activity_schedule_id' => $j->id,
                        'student_id'           => $sid,
                        'date'                 => $tgl,
                        'status'               => $izin[$sid] ?? 'alpa',
                        'late_minutes'         => 0,
                        'source'               => isset($izin[$sid]) ? 'izin' : 'otomatis',
                        'created_at'           => now(),
                        'updated_at'           => now(),
                    ])->all();

                    foreach (array_chunk($baris, 500) as $potong) {
                        $hasil['marked'] += DB::table('activity_attendances')->insertOrIgnore($potong);
                    }
                }
            }
        }

        return $hasil;
    }

    /** Pembina/admin mengisi status kehadiran secara manual. */
    public function setStatus(ActivitySchedule $j, Student $siswa, string $tanggal, string $status, ?string $catatan = null, ?User $oleh = null): ActivityAttendance
    {
        if (!in_array($status, ActivityAttendance::STATUS, true)) {
            throw new DomainException("Status '{$status}' tidak dikenal.");
        }
        if ((int) $j->company_id !== (int) $siswa->company_id) {
            throw new DomainException('Siswa bukan milik lembaga kegiatan ini.');
        }

        return SchoolContext::run((int) $j->company_id, function () use ($j, $siswa, $tanggal, $status, $catatan, $oleh) {
            $tgl = Carbon::parse($tanggal)->toDateString();
            $a = ActivityAttendance::where('activity_schedule_id', $j->id)->where('date', $tgl)->where('student_id', $siswa->id)->first()
                ?? new ActivityAttendance();

            $a->forceFill([
                'company_id'           => $j->company_id,
                'school_activity_id'   => $j->school_activity_id,
                'activity_schedule_id' => $j->id,
                'student_id'           => $siswa->id,
                'date'                 => $tgl,
                'status'               => $status,
                'late_minutes'         => $status === 'terlambat' ? (int) $a->late_minutes : 0,
                'source'               => $a->tapped_at ? 'rfid' : 'manual',
                'notes'                => $catatan,
                'recorded_by'          => $oleh?->id,
            ])->save();

            return $a;
        });
    }

    private function hasil(int $http, array $body): array
    {
        return ['http' => $http, 'body' => $body];
    }
}
