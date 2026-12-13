<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PilihLembaga;
use App\Models\School\ClassSchedule;
use App\Models\School\LessonSession;
use App\Models\School\SchoolClass;
use App\Models\School\Semester;
use App\Models\User;
use App\Services\School\LessonService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Lihat jadwal pelajaran.
 *
 *   php artisan school:schedule --class=7A                    (jadwal mingguan kelas, semester aktif)
 *   php artisan school:schedule --teacher=guru@sekolah.sch.id (jadwal mingguan guru)
 *   php artisan school:schedule --class=7A --date=2027-01-11  (jadwal hari itu + status jurnal)
 *   php artisan school:schedule                               (ringkasan jumlah jam per kelas)
 */
class SchoolSchedule extends Command
{
    use PilihLembaga;

    protected $signature = 'school:schedule
        {--company= : ID / nama lembaga}
        {--class= : ID atau nama kelas (tahun ajaran semester yang dipilih)}
        {--teacher= : Email atau ID akun guru}
        {--date= : Tanggal Y-m-d: tampilkan jadwal hari itu beserta status pertemuannya}
        {--semester= : ID semester (bawaan: semester aktif)}';

    protected $description = 'Sekolah: lihat jadwal pelajaran per kelas / guru (mingguan atau per tanggal)';

    public function handle(LessonService $pelajaran): int
    {
        $cid = $this->lembaga();
        if (!$cid) {
            return self::FAILURE;
        }

        $tanggal = $this->option('date') ? Carbon::parse($this->option('date'))->toDateString() : null;
        $semester = $this->option('semester')
            ? Semester::forSchool($cid)->find((int) $this->option('semester'))
            : ($tanggal ? $pelajaran->semesterPada($cid, $tanggal) : Semester::forSchool($cid)->where('is_active', true)->first());
        if (!$semester) {
            $this->error($tanggal ? "Tanggal {$tanggal} tidak masuk semester mana pun." : 'Belum ada semester aktif. Pakai --semester=ID.');

            return self::FAILURE;
        }

        $kelas = null;
        if ($this->option('class')) {
            $k = (string) $this->option('class');
            $kelas = SchoolClass::forSchool($cid)->where('academic_year_id', $semester->academic_year_id)
                ->where(fn ($q) => $q->where('name', $k)->orWhere('id', ctype_digit($k) ? (int) $k : 0))->get();
            if ($kelas->count() !== 1) {
                $this->error($kelas->isEmpty() ? "Kelas \"{$k}\" tidak ada di tahun ajaran semester ini." : "Ada beberapa kelas \"{$k}\"; pakai ID kelas.");

                return self::FAILURE;
            }
            $kelas = $kelas->first();
        }
        $guru = null;
        if ($this->option('teacher')) {
            $g = (string) $this->option('teacher');
            $guru = User::query()->where('company_id', $cid)->where(fn ($q) => $q->where('email', $g)->orWhere('id', ctype_digit($g) ? (int) $g : 0))->first();
            if (!$guru) {
                $this->error("Guru \"{$g}\" tidak ditemukan.");

                return self::FAILURE;
            }
        }

        $q = ClassSchedule::forSchool($cid)->with(['schoolClass:id,name', 'subject:id,name,code', 'teacher:id,name'])
            ->where('semester_id', $semester->id)->where('is_active', true)
            ->when($kelas, fn ($w) => $w->where('school_class_id', $kelas->id))
            ->when($guru, fn ($w) => $w->where('teacher_user_id', $guru->id))
            ->when($tanggal, fn ($w) => $w->where('day_of_week', Carbon::parse($tanggal)->dayOfWeekIso))
            ->orderBy('day_of_week')->orderBy('start_time');

        if (!$kelas && !$guru) {
            $baris = $q->get()->groupBy('school_class_id')->map(fn ($g) => [
                $g->first()->schoolClass?->name,
                $g->count(),
                $g->pluck('subject_id')->unique()->count(),
                $g->pluck('teacher_user_id')->unique()->count(),
                round($g->sum(fn ($j) => (strtotime($j->end_time) - strtotime($j->start_time)) / 60) / 60, 1),
            ])->sortBy(0)->values()->all();
            $this->info("Ringkasan jadwal {$semester->name} (pakai --class atau --teacher untuk rincian)");
            $this->table(['Kelas', 'Slot', 'Mapel', 'Guru', 'Jam/minggu'], $baris);

            return self::SUCCESS;
        }

        $jadwal = $q->get();
        if ($tanggal) {
            $sesi = LessonSession::forSchool($cid)->whereIn('class_schedule_id', $jadwal->pluck('id'))->whereDate('date', $tanggal)->get()->keyBy('class_schedule_id');
            $kelasLibur = $jadwal->pluck('schoolClass')->unique('id')->filter(fn ($k) => !$pelajaran->hariSekolah(SchoolClass::forSchool($cid)->find($k->id), $tanggal))->pluck('id')->all();
            $this->info('Jadwal ' . ($kelas ? "kelas {$kelas->name}" : $guru->name) . ' tanggal ' . $tanggal . ' (' . ClassSchedule::HARI[Carbon::parse($tanggal)->dayOfWeekIso] . ')');
            $this->table(['Jam', 'Kelas', 'Mapel', 'Guru', 'Ruang', 'Pertemuan', 'Materi'], $jadwal->map(fn (ClassSchedule $j) => [
                substr($j->start_time, 0, 5) . '-' . substr($j->end_time, 0, 5),
                $j->schoolClass?->name,
                $j->subject?->name,
                $j->teacher?->name,
                $j->room ?? '-',
                in_array($j->school_class_id, $kelasLibur, true) ? 'libur' : ($sesi->get($j->id)?->status ?? 'belum diisi'),
                mb_substr((string) $sesi->get($j->id)?->topic, 0, 40),
            ])->all());

            return self::SUCCESS;
        }

        $this->info('Jadwal mingguan ' . ($kelas ? "kelas {$kelas->name}" : $guru->name) . " - {$semester->name}");
        $this->table(['Hari', 'Jam', 'Jam ke', 'Kelas', 'Mapel', 'Guru', 'Ruang', 'ID'], $jadwal->map(fn (ClassSchedule $j) => [
            ClassSchedule::HARI[$j->day_of_week],
            substr($j->start_time, 0, 5) . '-' . substr($j->end_time, 0, 5),
            $j->period_start ? $j->period_start . ($j->period_end !== $j->period_start ? '-' . $j->period_end : '') : '-',
            $j->schoolClass?->name,
            $j->subject?->name,
            $j->teacher?->name,
            $j->room ?? '-',
            $j->id,
        ])->all());

        return self::SUCCESS;
    }
}
