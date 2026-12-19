<?php

namespace App\Services\School;

use App\Models\School\ClassSchedule;
use App\Models\School\Dormitory;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * S4d: aturan akses aplikasi guru / pegawai sekolah. Dipanggil di dalam SchoolContext (middleware school.api).
 *
 *   pimpinan (admin, kepsek) : semua siswa, semua asrama, semua kegiatan
 *   wali kelas               : siswa kelas perwaliannya
 *   guru pengampu            : siswa kelas yang ia ajar di semester berjalan
 *   musyrif                  : semua santri asrama;  pengasuh asrama: santri asramanya
 *   pembina kegiatan         : kegiatan yang ia bina
 */
class StaffAppService
{
    public const PIMPINAN = ['admin', 'kepsek'];

    public function pimpinan(User $u): bool
    {
        return in_array($u->role, self::PIMPINAN, true);
    }

    public function unit(User $u): ?SchoolUnit
    {
        return SchoolStaff::where('user_id', $u->id)->first()?->unit ?? SchoolUnit::orderBy('id')->first();
    }

    public function hariIni(User $u): string
    {
        return now()->setTimezone($this->unit($u)?->timezone ?: config('app.timezone'))->toDateString();
    }

    /** @return Collection<int, SchoolClass> */
    public function kelasPerwalian(User $u): Collection
    {
        return SchoolClass::where('homeroom_user_id', $u->id)->where('is_active', true)->orderBy('name')->get();
    }

    /** ID kelas yang diajar guru ini di semester yang berlaku hari ini. @return array<int, int> */
    public function kelasDiajar(User $u): array
    {
        $hariIni = $this->hariIni($u);

        return ClassSchedule::query()
            ->join('semesters as sm', 'sm.id', '=', 'school_class_schedules.semester_id')
            ->where('school_class_schedules.teacher_user_id', $u->id)
            ->where('school_class_schedules.is_active', true)
            ->where('sm.start_date', '<=', $hariIni)->where('sm.end_date', '>=', $hariIni)
            ->distinct()->pluck('school_class_schedules.school_class_id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return Collection<int, Dormitory> */
    public function asramaAsuhan(User $u): Collection
    {
        $q = Dormitory::where('is_active', true)->orderBy('name');
        if (!$this->pimpinan($u) && $u->role !== 'musyrif') {
            $q->where('supervisor_user_id', $u->id);
        }

        return $q->get();
    }

    /** @return Collection<int, SchoolActivity> */
    public function kegiatanBinaan(User $u): Collection
    {
        $q = SchoolActivity::where('is_active', true)->orderBy('name');
        if (!$this->pimpinan($u)) {
            $q->where('supervisor_user_id', $u->id);
        }

        return $q->get();
    }

    /** ID asrama tempat santri tinggal sekarang (null bila bukan penghuni). */
    public function asramaSiswa(Student $s): ?int
    {
        $id = DB::table('dorm_residents')->where('student_id', $s->id)->whereNull('end_date')->value('dormitory_id');

        return $id ? (int) $id : null;
    }

    public function bolehLihatSiswa(User $u, Student $s): bool
    {
        if ((int) $s->company_id !== (int) $u->company_id) {
            return false;
        }
        if ($this->pimpinan($u)) {
            return true;
        }
        $kelas = $s->current_class_id ? (int) $s->current_class_id : null;
        if ($kelas && $this->kelasPerwalian($u)->contains('id', $kelas)) {
            return true;
        }
        if ($kelas && in_array($kelas, $this->kelasDiajar($u), true)) {
            return true;
        }
        $asrama = $this->asramaSiswa($s);

        return $asrama !== null && $this->asramaAsuhan($u)->contains('id', $asrama);
    }

    public function pastikanBolehLihatSiswa(User $u, Student $s): void
    {
        if (!$this->bolehLihatSiswa($u, $s)) {
            throw new DomainException("Anda tidak mengajar / mendampingi {$s->name}, jadi tidak bisa membuka data siswa ini.");
        }
    }

    public function tanggal(?string $tanggal, User $u, bool $bolehMasaDepan = false): string
    {
        if ($tanggal === null || $tanggal === '') {
            return $this->hariIni($u);
        }
        try {
            $t = Carbon::createFromFormat('Y-m-d', $tanggal)->toDateString();
        } catch (\Throwable) {
            throw new \InvalidArgumentException('Format tanggal harus YYYY-MM-DD.');
        }
        if (!$bolehMasaDepan && $t > $this->hariIni($u)) {
            throw new DomainException('Tanggal tidak boleh di masa depan.');
        }

        return $t;
    }
}
