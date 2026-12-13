<?php

namespace App\Services\School;

use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffSchedule;
use App\Models\User;
use App\Support\School\JamBerlaku;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Menentukan jam sekolah (siswa) / jam kerja (pegawai) yang berlaku pada satu tanggal.
 *
 * SISWA - urutan penggabungan (yang belakangan menimpa yang sebelumnya, per kolom):
 *   1. jam bawaan unit (school_units)
 *   2. aturan target UNIT -> SHIFT -> TINGKAT -> KELAS (target yang lebih khusus selalu menang).
 *      Di dalam target yang sama: aturan mingguan dulu, lalu aturan bertanggal (Ramadan, ujian);
 *      aturan "semua hari" sebelum aturan hari tertentu.
 *      Contoh: aturan Ramadan untuk unit tidak menimpa jam shift siang; aturan kelas 1 tetap berlaku saat Ramadan.
 *   3. hari libur sekolah (school_holidays) selalu menang: tanggal itu libur.
 *
 * PEGAWAI:
 *   1. jam pegawai bawaan unit (staff_*; hari kerja = staff_work_days atau school_days)
 *   2. aturan mingguan unit untuk pegawai/semua
 *   3. jadwal pribadi pegawai (staff_schedules): kalau ada, HANYA hari di jadwal itu yang hari kerja
 *   4. aturan bertanggal unit untuk pegawai/semua
 *   5. hari libur sekolah.
 */
class SchoolHoursService
{
    private const URUTAN_TARGET = ['unit' => 0, 'shift' => 1, 'tingkat' => 2, 'kelas' => 3];

    /** Jam sekolah siswa di kelas tertentu (kelas boleh kosong = aturan unit saja). */
    public function siswa(SchoolUnit $unit, ?SchoolClass $kelas, string $tanggal): JamBerlaku
    {
        return $this->hitungSiswa($unit, $kelas, $tanggal, $this->aturan($unit), $this->libur($unit, $tanggal, $tanggal));
    }

    /** Jam kerja pegawai. */
    public function pegawai(SchoolUnit $unit, User $pegawai, string $tanggal): JamBerlaku
    {
        $jadwal = StaffSchedule::forSchool((int) $unit->company_id)->where('user_id', $pegawai->id)->get()->keyBy('day_of_week');

        return $this->hitungPegawai($unit, $jadwal, $tanggal, $this->aturan($unit), $this->libur($unit, $tanggal, $tanggal));
    }

    /** Daftar tanggal hari sekolah (untuk laporan & izin). @return array<int, string> */
    public function schoolDays(SchoolUnit $unit, ?SchoolClass $kelas, string $dari, string $sampai): array
    {
        $aturan = $this->aturan($unit);
        $libur = $this->libur($unit, $dari, $sampai);
        $hasil = [];
        foreach (CarbonPeriod::create($dari, $sampai) as $d) {
            $tgl = $d->toDateString();
            if ($this->hitungSiswa($unit, $kelas, $tgl, $aturan, $libur)->hariSekolah) {
                $hasil[] = $tgl;
            }
        }

        return $hasil;
    }

    /** Daftar tanggal hari kerja pegawai. @return array<int, string> */
    public function workDays(SchoolUnit $unit, User $pegawai, string $dari, string $sampai): array
    {
        $aturan = $this->aturan($unit);
        $libur = $this->libur($unit, $dari, $sampai);
        $jadwal = StaffSchedule::forSchool((int) $unit->company_id)->where('user_id', $pegawai->id)->get()->keyBy('day_of_week');
        $hasil = [];
        foreach (CarbonPeriod::create($dari, $sampai) as $d) {
            $tgl = $d->toDateString();
            if ($this->hitungPegawai($unit, $jadwal, $tgl, $aturan, $libur)->hariSekolah) {
                $hasil[] = $tgl;
            }
        }

        return $hasil;
    }

    // =================================================================
    // Inti perhitungan
    // =================================================================

    /** @param array<string, bool> $libur */
    private function hitungSiswa(SchoolUnit $unit, ?SchoolClass $kelas, string $tanggal, Collection $aturan, array $libur): JamBerlaku
    {
        $iso = Carbon::parse($tanggal)->isoWeekday();
        $nilai = [
            'hari'               => in_array($iso, SchoolUnit::parseSchoolDays((string) $unit->school_days), true),
            'gate_open_at'       => (string) $unit->gate_open_at,
            'check_in_time'      => (string) $unit->check_in_time,
            'late_after'         => (string) $unit->late_after,
            'check_out_earliest' => (string) $unit->check_out_earliest,
            'check_out_time'     => (string) $unit->check_out_time,
            'auto_absent_at'     => (string) $unit->auto_absent_at,
        ];
        $sumber = [];

        $cocok = $aturan->filter(fn (SchoolHourRule $r) => in_array($r->applies_to, ['siswa', 'semua'], true) && $this->cocokTarget($r, $kelas) && $this->cocokWaktu($r, $tanggal, $iso));
        foreach ($this->urutkan($cocok) as $r) {
            $this->terapkan($nilai, $r);
            $sumber[] = $r->name;
        }

        return $this->jadikan($nilai, isset($libur[$tanggal]), $sumber);
    }

    /** @param Collection<int, StaffSchedule> $jadwal kunci = hari ISO @param array<string, bool> $libur */
    private function hitungPegawai(SchoolUnit $unit, Collection $jadwal, string $tanggal, Collection $aturan, array $libur): JamBerlaku
    {
        $iso = Carbon::parse($tanggal)->isoWeekday();
        $hariKerja = SchoolUnit::parseSchoolDays((string) ($unit->staff_work_days ?: $unit->school_days));
        $nilai = [
            'hari'               => in_array($iso, $hariKerja, true),
            'gate_open_at'       => '00:00:00',
            'check_in_time'      => (string) $unit->staff_check_in_time,
            'late_after'         => (string) $unit->staff_late_after,
            'check_out_earliest' => (string) ($unit->staff_check_out_earliest ?: $unit->check_out_earliest),
            'check_out_time'     => (string) $unit->staff_check_out_time,
            'auto_absent_at'     => (string) ($unit->staff_auto_absent_at ?: '12:00:00'),
        ];
        $sumber = [];

        $cocok = $aturan->filter(fn (SchoolHourRule $r) => in_array($r->applies_to, ['pegawai', 'semua'], true) && $r->target === 'unit' && $this->cocokWaktu($r, $tanggal, $iso));
        $mingguan = $this->urutkan($cocok->filter(fn ($r) => $r->start_date === null));
        $bertanggal = $this->urutkan($cocok->filter(fn ($r) => $r->start_date !== null));

        foreach ($mingguan as $r) {
            $this->terapkan($nilai, $r);
            $sumber[] = $r->name;
        }

        if ($jadwal->isNotEmpty()) {
            $hariIni = $jadwal->get($iso);
            $nilai['hari'] = $hariIni !== null;
            if ($hariIni) {
                foreach (StaffSchedule::JAM as $k) {
                    if ($hariIni->{$k} !== null) {
                        $nilai[$k] = (string) $hariIni->{$k};
                    }
                }
            }
            $sumber[] = 'jadwal pribadi';
        }

        foreach ($bertanggal as $r) {
            $this->terapkan($nilai, $r);
            $sumber[] = $r->name;
        }

        return $this->jadikan($nilai, isset($libur[$tanggal]), $sumber);
    }

    private function cocokTarget(SchoolHourRule $r, ?SchoolClass $kelas): bool
    {
        return match ($r->target) {
            'unit'    => true,
            'shift'   => $kelas !== null && (int) $kelas->school_shift_id === (int) $r->school_shift_id,
            'tingkat' => $kelas !== null && (int) $kelas->grade_level === (int) $r->grade_level,
            'kelas'   => $kelas !== null && (int) $kelas->id === (int) $r->school_class_id,
            default   => false,
        };
    }

    private function cocokWaktu(SchoolHourRule $r, string $tanggal, int $iso): bool
    {
        if ($r->day_of_week !== null && (int) $r->day_of_week !== $iso) {
            return false;
        }
        if ($r->start_date !== null && ($tanggal < $r->start_date->toDateString() || $tanggal > $r->end_date->toDateString())) {
            return false;
        }

        return true;
    }

    /** Unit -> shift -> tingkat -> kelas; di dalamnya mingguan lalu bertanggal; semua hari sebelum hari tertentu. */
    private function urutkan(Collection $aturan): Collection
    {
        return $aturan->sortBy(fn (SchoolHourRule $r) => sprintf(
            '%d-%d-%d-%010d',
            self::URUTAN_TARGET[$r->target] ?? 9,
            $r->start_date ? 1 : 0,
            $r->day_of_week !== null ? 1 : 0,
            $r->id
        ))->values();
    }

    private function terapkan(array &$nilai, SchoolHourRule $r): void
    {
        if ($r->is_school_day !== null) {
            $nilai['hari'] = (bool) $r->is_school_day;
        }
        foreach (SchoolHourRule::JAM as $k) {
            if ($r->{$k} !== null) {
                $nilai[$k] = (string) $r->{$k};
            }
        }
    }

    private function jadikan(array $n, bool $libur, array $sumber): JamBerlaku
    {
        if ($libur) {
            $sumber[] = 'hari libur';
        }

        return new JamBerlaku(
            hariSekolah: $n['hari'] && !$libur,
            gateOpen: $n['gate_open_at'],
            checkIn: $n['check_in_time'],
            lateAfter: $n['late_after'],
            checkOutEarliest: $n['check_out_earliest'],
            checkOut: $n['check_out_time'],
            autoAbsent: $n['auto_absent_at'],
            libur: $libur,
            sumber: $sumber,
        );
    }

    /** @return Collection<int, SchoolHourRule> */
    private function aturan(SchoolUnit $unit): Collection
    {
        return SchoolHourRule::forSchool((int) $unit->company_id)
            ->where('school_unit_id', $unit->id)
            ->where('is_active', true)
            ->get();
    }

    /** @return array<string, bool> tanggal libur dalam rentang */
    private function libur(SchoolUnit $unit, string $dari, string $sampai): array
    {
        $hasil = [];
        SchoolHoliday::forSchool((int) $unit->company_id)
            ->where('start_date', '<=', $sampai)
            ->where('end_date', '>=', $dari)
            ->where(fn ($q) => $q->whereNull('school_unit_id')->orWhere('school_unit_id', $unit->id))
            ->get(['start_date', 'end_date'])
            ->each(function ($h) use (&$hasil) {
                foreach (CarbonPeriod::create($h->start_date, $h->end_date) as $d) {
                    $hasil[$d->toDateString()] = true;
                }
            });

        return $hasil;
    }
}
