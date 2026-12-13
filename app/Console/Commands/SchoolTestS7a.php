<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffSchedule;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\DeviceService;
use App\Services\School\LeaveRequestService;
use App\Services\School\ReportService;
use App\Services\School\RfidCardService;
use App\Services\School\SchoolHoursService;
use App\Services\School\TapProcessor;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S7a: uji jam sekolah per hari / tanggal / tingkat / kelas / shift, jadwal kerja pegawai,
 * dan alpa otomatis pegawai.
 *
 *   php artisan school:test-s7a        (target: "Gagal: 0")
 *   php artisan school:test-s7a -v     (tampilkan juga kode hasil tiap tap)
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS7a extends Command
{
    protected $signature = 'school:test-s7a';

    protected $description = 'Tahap S7a: uji jam sekolah per hari/kelas/shift, jadwal & alpa pegawai (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'school_shifts'     => ['company_id', 'school_unit_id', 'name'],
        'school_classes'    => ['school_shift_id'],
        'school_hour_rules' => ['company_id', 'school_unit_id', 'name', 'applies_to', 'target', 'school_shift_id', 'grade_level', 'school_class_id', 'day_of_week', 'start_date', 'end_date', 'is_school_day', 'gate_open_at', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time', 'auto_absent_at', 'is_active'],
        'staff_schedules'   => ['company_id', 'user_id', 'day_of_week', 'check_in_time', 'late_after', 'check_out_earliest', 'check_out_time'],
        'school_units'      => ['staff_work_days', 'staff_check_out_earliest', 'staff_auto_absent_at'],
    ];

    private const HITUNG = ['companies', 'users', 'students', 'school_classes', 'school_shifts', 'school_hour_rules', 'staff_schedules', 'student_attendances', 'staff_attendances', 'device_taps'];

    private int $lulus = 0;
    private int $gagal = 0;

    private TapProcessor $tap;

    public function handle(): int
    {
        $this->info('=== Uji tahap S7a: jam sekolah per hari/kelas/shift, jadwal & alpa pegawai ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $this->tap = app(TapProcessor::class);

        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            SchoolContext::clear();
            Carbon::setTestNow();
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    // =================================================================
    // SKENARIO
    // =================================================================
    private function skenario(): void
    {
        $this->jam('2026-12-14 06:00');
        $jam = app(SchoolHoursService::class);

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S7a Sekolah A');
        $b = $this->buatLembaga('UJI S7a Sekolah B');
        SchoolContext::set($a);

        $unit = SchoolUnit::create(['name' => 'SD Uji S7a', 'jenjang' => 'sd', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5,6', 'staff_work_days' => '5,4,3,2,1'])->fresh();
        $smp = SchoolUnit::create(['name' => 'SMP Uji S7a', 'jenjang' => 'smp', 'timezone' => self::TZ])->fresh();
        $tahun = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $siang = SchoolShift::create(['school_unit_id' => $unit->id, 'name' => 'Siang']);
        $k = [];
        foreach (['1A' => [1, null], '5A' => [5, null], '5B' => [5, $siang->id], '6A' => [6, null]] as $nama => [$tingkat, $shift]) {
            $k[$nama] = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => $nama, 'grade_level' => $tingkat, 'school_shift_id' => $shift])->fresh();
        }
        $k7 = SchoolClass::create(['school_unit_id' => $smp->id, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7]);

        $s = [];
        foreach ([1 => '5A', 2 => '1A', 3 => '5B', 4 => '6A', 5 => '5A'] as $n => $kls) {
            $s[$n] = Student::create(['school_unit_id' => $unit->id, 'nis' => "S7A-00{$n}", 'name' => "Siswa {$n}", 'gender' => 'L']);
            $s[$n]->assignToClass($k[$kls], 'masuk', Carbon::parse('2026-07-13'));
            $s[$n] = $s[$n]->fresh();
        }

        $admin   = $this->buatUser($a, 'admin', 'Admin Uji S7a');
        $kepsek  = $this->buatUser($a, 'kepsek', 'Kepsek Uji S7a');
        $guru    = $this->buatUser($a, 'guru', 'Guru Tetap');
        $honorer = $this->buatUser($a, 'guru', 'Guru Honorer');
        $baru    = $this->buatUser($a, 'staf', 'Staf Baru');
        foreach ([$kepsek, $guru, $honorer] as $u) {
            SchoolStaff::create(['user_id' => $u->id, 'school_unit_id' => $unit->id]);
        }
        SchoolStaff::create(['user_id' => $baru->id, 'school_unit_id' => $unit->id, 'joined_at' => '2026-12-16']);
        StaffSchedule::create(['user_id' => $honorer->id, 'day_of_week' => 1, 'check_in_time' => '08:00', 'late_after' => '08:10']);
        StaffSchedule::create(['user_id' => $honorer->id, 'day_of_week' => 3]);

        $rfid = app(RfidCardService::class);
        foreach ($s as $n => $siswa) {
            $rfid->assign($siswa, "B700000{$n}");
        }
        $rfid->assign($honorer, 'B7000099');
        [$gerbang] = app(DeviceService::class)->create(['name' => 'Gerbang S7a', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);

        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Jumat', 'day_of_week' => 5, 'check_out_earliest' => '10:30', 'check_out_time' => '11:00']);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Sabtu setengah hari', 'day_of_week' => 6, 'check_out_earliest' => '11:00', 'check_out_time' => '12:00']);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Kelas 1 pulang awal', 'target' => 'tingkat', 'grade_level' => 1, 'check_out_earliest' => '10:00', 'check_out_time' => '10:30']);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Shift siang', 'target' => 'shift', 'school_shift_id' => $siang->id,
            'gate_open_at' => '11:30', 'check_in_time' => '12:30', 'late_after' => '12:45', 'check_out_earliest' => '16:00', 'check_out_time' => '17:00', 'auto_absent_at' => '14:00']);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Ramadan', 'applies_to' => 'semua', 'start_date' => '2026-12-21', 'end_date' => '2026-12-23',
            'check_in_time' => '07:30', 'late_after' => '07:45', 'check_out_earliest' => '11:00']);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Kelas 6 masuk Minggu', 'target' => 'kelas', 'school_class_id' => $k['6A']->id, 'start_date' => '2026-12-20', 'is_school_day' => true]);
        SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'Libur kelas 5A', 'target' => 'kelas', 'school_class_id' => $k['5A']->id, 'start_date' => '2026-12-15', 'end_date' => '2026-12-15', 'is_school_day' => false]);
        SchoolHoliday::create(['name' => 'Libur Uji', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17']);

        // ---------- 1. Aturan jam sekolah ----------
        $this->line('<comment>-- 1. Aturan jam sekolah --</comment>');
        $j = $jam->siswa($unit, $k['5A'], '2026-12-14');
        $this->cek($j->hariSekolah && $j->checkIn === '07:00:00' && $j->checkOutEarliest === '12:00:00' && $j->sumber === [], '1.1 Senin kelas 5A: jam bawaan unit (masuk 07:00, pulang paling awal 12:00)', json_encode($j->toArray()));
        $j = $jam->siswa($unit, $k['5A'], '2026-12-18');
        $this->cek($j->checkOutEarliest === '10:30:00' && $j->checkOut === '11:00:00', '1.2 Jumat: pulang lebih awal (10:30 - 11:00)', json_encode($j->toArray()));
        $j = $jam->siswa($unit, $k['1A'], '2026-12-18');
        $this->cek($j->checkOutEarliest === '10:00:00' && $j->sumber === ['Jumat', 'Kelas 1 pulang awal'], '1.3 Jumat kelas 1: aturan tingkat menang atas aturan Jumat (pulang 10:00)', json_encode($j->toArray()));
        $j = $jam->siswa($unit, $k['5A'], '2026-12-19');
        $this->cek($j->hariSekolah && $j->checkOutEarliest === '11:00:00', '1.4 Sabtu setengah hari (pulang 11:00)', json_encode($j->toArray()));
        $j = $jam->siswa($unit, $k['5B'], '2026-12-14');
        $this->cek($j->gateOpen === '11:30:00' && $j->checkIn === '12:30:00' && $j->lateAfter === '12:45:00' && $j->checkOutEarliest === '16:00:00' && $j->autoAbsent === '14:00:00',
            '1.5 Kelas 5B shift siang: gerbang 11:30, masuk 12:30, pulang 16:00, alpa otomatis 14:00', json_encode($j->toArray()));
        $j1 = $jam->siswa($unit, $k['5A'], '2026-12-21');
        $j2 = $jam->siswa($unit, $k['5B'], '2026-12-21');
        $this->cek($j1->checkIn === '07:30:00' && $j1->lateAfter === '07:45:00' && $j1->checkOutEarliest === '11:00:00' && $j2->checkIn === '12:30:00',
            '1.6 Ramadan (21-23 Des): kelas pagi masuk 07:30; shift siang tetap jam shift-nya', json_encode([$j1->toArray(), $j2->checkIn]));
        $this->cek($jam->siswa($unit, $k['6A'], '2026-12-20')->hariSekolah && !$jam->siswa($unit, $k['5A'], '2026-12-20')->hariSekolah,
            '1.7 Minggu 20 Des: hanya kelas 6A yang masuk (persiapan ujian)');
        $this->cek(!$jam->siswa($unit, $k['5A'], '2026-12-15')->hariSekolah && $jam->siswa($unit, $k['5B'], '2026-12-15')->hariSekolah,
            '1.8 Libur khusus kelas 5A (15 Des) tidak meliburkan kelas lain');
        $j = $jam->siswa($unit, $k['6A'], '2026-12-17');
        $this->cek(!$j->hariSekolah && $j->libur, '1.9 Hari libur sekolah (17 Des) selalu libur');

        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'target' => 'tingkat', 'check_out_time' => '10:00']), 'Tingkat', '1.10 Aturan tingkat tanpa tingkat ditolak');
        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'applies_to' => 'pegawai', 'target' => 'kelas', 'school_class_id' => $k['5A']->id, 'check_in_time' => '08:00']), 'seluruh unit', '1.11 Aturan pegawai hanya untuk seluruh unit');
        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X']), 'tidak mengubah', '1.12 Aturan tanpa isi ditolak');
        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'check_in_time' => '08:00', 'late_after' => '07:50']), 'Batas terlambat', '1.13 Batas terlambat sebelum jam masuk ditolak');
        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'is_school_day' => false, 'start_date' => '2026-12-20', 'end_date' => '2026-12-10']), 'Tanggal selesai', '1.14 Rentang tanggal terbalik ditolak');
        $this->harusGagal(fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'target' => 'kelas', 'school_class_id' => $k7->id, 'is_school_day' => false]), 'unit yang sama', '1.15 Kelas dari unit lain ditolak');
        $this->cek($k['5B']->shift?->name === 'Siang', '1.16 Kelas punya shift');

        // ---------- 2. Tap gerbang mengikuti aturan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Tap gerbang mengikuti aturan --</comment>');
        $this->online($gerbang, 'B7000001', '2026-12-18 06:50');
        $h = $this->online($gerbang, 'B7000001', '2026-12-18 10:45');
        $this->cek($h['code'] === 'OK_PULANG', '2.1 Jumat 10:45 kelas 5A -> PULANG (sebelum S7a dianggap masih jam masuk)', $this->ringkas($h));
        $this->online($gerbang, 'B7000002', '2026-12-18 06:55');
        $h = $this->online($gerbang, 'B7000002', '2026-12-18 10:05');
        $this->cek($h['code'] === 'OK_PULANG', '2.2 Jumat 10:05 kelas 1A -> PULANG (aturan kelas 1)', $this->ringkas($h));
        $h1 = $this->online($gerbang, 'B7000003', '2026-12-14 11:00');
        $h2 = $this->online($gerbang, 'B7000003', '2026-12-14 12:50');
        $h3 = $this->online($gerbang, 'B7000005', '2026-12-14 12:40');
        $this->cek($h1['code'] === 'TERLALU_PAGI' && $h2['code'] === 'OK_MASUK' && $h2['status'] === 'terlambat' && $h2['late_minutes'] === 20 && $h3['code'] === 'BELUM_MASUK',
            '2.3 Shift siang: 11:00 terlalu pagi, 12:50 masuk terlambat 20 menit; kelas pagi jam 12:40 sudah jam pulang', $this->ringkas($h2) . ' / ' . $h3['code']);
        $h1 = $this->online($gerbang, 'B7000004', '2026-12-20 07:10');
        $h2 = $this->online($gerbang, 'B7000001', '2026-12-20 07:10');
        $this->cek($h1['code'] === 'OK_MASUK' && $h2['code'] === 'LIBUR', '2.4 Minggu: kelas 6A boleh absen, kelas lain LIBUR', $h1['code'] . ' / ' . $h2['code']);
        $h1 = $this->online($gerbang, 'B7000001', '2026-12-15 06:50');
        $h2 = $this->online($gerbang, 'B7000003', '2026-12-15 12:35');
        $this->cek($h1['code'] === 'LIBUR' && $h2['code'] === 'OK_MASUK', '2.5 Libur khusus kelas 5A; kelas 5B tetap masuk', $h1['code'] . ' / ' . $h2['code']);
        $h1 = $this->online($gerbang, 'B7000001', '2026-12-21 07:40');
        $h2 = $this->online($gerbang, 'B7000005', '2026-12-21 07:50');
        $this->cek($h1['status'] === 'hadir' && $h2['status'] === 'terlambat' && $h2['late_minutes'] === 20, '2.6 Ramadan: 07:40 hadir, 07:50 terlambat 20 menit (dari 07:30)', $this->ringkas($h1) . ' / ' . $this->ringkas($h2));

        // ---------- 3. Alpa otomatis siswa per kelas ----------
        $this->newLine();
        $this->line('<comment>-- 3. Alpa otomatis siswa per kelas --</comment>');
        $absen = app(AttendanceService::class);
        $alpa = fn (string $tgl) => StudentAttendance::where('date', $tgl)->where('status', 'alpa')->pluck('student_id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $r = $absen->markAbsent($this->waktu('2026-12-16 10:05'), null, $a);
        $this->cek($r['marked'] === 4 && !in_array($s[3]->id, $alpa('2026-12-16'), true), '3.1 Rabu 10:05: 4 siswa kelas pagi alpa; shift siang belum (alpa otomatis 14:00)', json_encode($r));
        $r = $absen->markAbsent($this->waktu('2026-12-16 14:05'), null, $a);
        $this->cek($r['marked'] === 1 && in_array($s[3]->id, $alpa('2026-12-16'), true), '3.2 Rabu 14:05: siswa shift siang ikut alpa', json_encode($r));
        $r = $absen->markAbsent($this->waktu('2026-12-15 10:05'), null, $a);
        $this->cek($r['marked'] === 2 && !in_array($s[1]->id, $alpa('2026-12-15'), true) && !in_array($s[5]->id, $alpa('2026-12-15'), true),
            '3.3 Selasa (libur khusus 5A): siswa 5A tidak dialpakan', json_encode($r));
        $r = $absen->markAbsent($this->waktu('2026-12-20 10:05'), null, $a);
        $this->cek($r['marked'] === 0 && $alpa('2026-12-20') === [], '3.4 Minggu: kelas lain tidak dialpakan (kelas 6A sudah tap)', json_encode($r));
        $r = $absen->markAbsent($this->waktu('2026-12-17 10:05'), null, $a);
        $this->cek($r['marked'] === 0 && $r['units'] === 0, '3.5 Hari libur sekolah dilewati', json_encode($r));

        // ---------- 4. Pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 4. Jadwal & alpa otomatis pegawai --</comment>');
        $this->cek($unit->staff_work_days === '1,2,3,4,5' && $unit->staff_auto_absent_at === '12:00:00', '4.1 Hari kerja pegawai unit dirapikan (1-5), alpa otomatis pegawai bawaan 12:00', $unit->staff_work_days . ' ' . $unit->staff_auto_absent_at);
        $hSen = $jam->pegawai($unit, $honorer, '2026-12-14');
        $this->cek($hSen->hariSekolah && $hSen->checkIn === '08:00:00' && $hSen->lateAfter === '08:10:00' && !$jam->pegawai($unit, $honorer, '2026-12-15')->hariSekolah
            && !$jam->pegawai($unit, $guru, '2026-12-19')->hariSekolah && $jam->pegawai($unit, $guru, '2026-12-21')->checkIn === '07:30:00',
            '4.2 Jadwal pribadi: honorer hanya Senin (08:00) & Rabu; pegawai tidak kerja Sabtu; aturan Ramadan "semua" berlaku untuk pegawai');
        $h = $this->online($gerbang, 'B7000099', '2026-12-14 08:05');
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'hadir', '4.3 Honorer tap Senin 08:05 -> hadir (batas terlambatnya 08:10)', $this->ringkas($h));

        $r0 = $absen->markStaffAbsent($this->waktu('2026-12-15 11:00'), null, $a);
        $r1 = $absen->markStaffAbsent($this->waktu('2026-12-15 12:05'), null, $a);
        $alpaPeg = fn (string $tgl) => StaffAttendance::where('date', $tgl)->where('status', 'alpa')->pluck('user_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $harap = collect([$kepsek->id, $guru->id])->sort()->values()->all();
        $this->cek($r0['marked'] === 0 && $r1['marked'] === 2 && $alpaPeg('2026-12-15') === $harap,
            '4.4 Selasa: sebelum 12:00 belum ada; sesudahnya kepsek & guru tetap alpa (honorer tidak terjadwal, staf baru belum bergabung, admin tanpa data kepegawaian dilewati)', json_encode([$r0, $r1]));
        $r = $absen->markStaffAbsent($this->waktu('2026-12-16 12:05'), null, $a);
        $r2 = $absen->markStaffAbsent($this->waktu('2026-12-16 12:30'), null, $a);
        $this->cek($r['marked'] === 4 && $r2['marked'] === 0, '4.5 Rabu: kepsek, guru, honorer (terjadwal), staf baru (mulai 16 Des) alpa; dijalankan ulang tidak dobel', json_encode([$r, $r2]));
        $r = $absen->markStaffAbsent($this->waktu('2026-12-17 12:05'), null, $a);
        $r2 = $absen->markStaffAbsent($this->waktu('2026-12-19 12:05'), null, $a);
        $this->cek($r['marked'] === 0 && $r2['marked'] === 0, '4.6 Hari libur & Sabtu (bukan hari kerja pegawai) dilewati', json_encode([$r, $r2]));

        $izinSvc = app(LeaveRequestService::class);
        $dinas = $izinSvc->submitStaffLeave($guru, 'dinas', '2026-12-18', '2026-12-18', 'Rapat dinas');
        $izinSvc->decideStaffLeave($kepsek, $dinas, true);
        $r = $absen->markStaffAbsent($this->waktu('2026-12-18 12:05'), null, $a);
        $this->cek($r['marked'] === 2 && StaffAttendance::where('user_id', $guru->id)->where('date', '2026-12-18')->value('status') === 'dinas',
            '4.7 Jumat: guru yang dinas (disetujui) tidak dialpakan', json_encode($r));

        $izinHon = $izinSvc->submitStaffLeave($honorer, 'izin', '2026-12-21', '2026-12-23', 'Keperluan keluarga');
        $izinSvc->decideStaffLeave($kepsek, $izinHon, true);
        $tgl = StaffAttendance::where('leave_request_id', $izinHon->id)->orderBy('date')->get()->map(fn ($x) => $x->date->toDateString())->all();
        $this->cek($tgl === ['2026-12-21', '2026-12-23'], '4.8 Izin honorer 21-23 Des hanya mengisi hari jadwalnya (Senin & Rabu)', json_encode($tgl));

        $izinSiswa = $izinSvc->submitStudentLeave($admin, $s[1], 'sakit', '2026-12-14', '2026-12-16', 'Demam');
        $tgl = StudentAttendance::where('leave_request_id', $izinSiswa->id)->orderBy('date')->get()->map(fn ($x) => $x->date->toDateString())->all();
        $this->cek($izinSiswa->fresh()->status === 'disetujui' && $tgl === ['2026-12-14', '2026-12-16'], '4.9 Izin siswa 5A 14-16 Des melewati tanggal libur khusus kelasnya (15 Des)', json_encode($tgl));

        // ---------- 5. Laporan ----------
        $this->newLine();
        $this->line('<comment>-- 5. Laporan mengikuti aturan --</comment>');
        $lap = app(ReportService::class);
        $this->cek($lap->hariSekolah($unit, '2026-12-14', '2026-12-20', $k['5A']) === ['2026-12-14', '2026-12-16', '2026-12-18', '2026-12-19']
            && $lap->hariSekolah($unit, '2026-12-14', '2026-12-20', $k['6A']) === ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-18', '2026-12-19', '2026-12-20'],
            '5.1 Hari sekolah per kelas: 5A 4 hari, 6A 6 hari (termasuk Minggu khusus)');
        $rekap = collect($lap->studentRecap($a, '2026-12-14', '2026-12-20'))->keyBy('nis');
        $harian = collect($lap->dailyReport($a, '2026-12-20'))->keyBy('nis');
        $this->cek(($rekap['S7A-004']['hari_sekolah'] ?? 0) === 6 && ($rekap['S7A-001']['hari_sekolah'] ?? 0) === 4
            && ($harian['S7A-004']['status'] ?? '') === 'hadir' && ($harian['S7A-001']['status'] ?? '') === 'libur',
            '5.2 Rekap & laporan harian memakai hari sekolah per kelas', json_encode([$rekap['S7A-004'] ?? null, $harian['S7A-001'] ?? null]));

        // ---------- 6. Pemisahan sekolah ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pemisahan sekolah --</comment>');
        $lihatB = SchoolContext::run($b, fn () => [SchoolHourRule::count(), SchoolShift::count(), StaffSchedule::count()]);
        $this->cek($lihatB === [0, 0, 0], '6.1 Sekolah B tidak melihat aturan jam, shift, dan jadwal pegawai sekolah A', json_encode($lihatB));
        $this->harusGagal(fn () => SchoolContext::run($b, fn () => SchoolHourRule::create(['school_unit_id' => $unit->id, 'name' => 'X', 'is_school_day' => false])), 'bukan milik', '6.2 Sekolah B tidak bisa membuat aturan untuk unit sekolah A');
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function waktu(string $lokal): Carbon
    {
        return Carbon::parse($lokal, self::TZ);
    }

    private function jam(string $lokal): void
    {
        Carbon::setTestNow($this->waktu($lokal));
    }

    private function online(SchoolDevice $alat, string $uid, string $lokal): array
    {
        $this->jam($lokal);
        $hasil = $this->tap->process($alat, $uid)['body'];
        if ($this->output->isVerbose()) {
            $this->line("           <fg=gray>tap {$uid} {$lokal} -> {$hasil['code']}</>");
        }

        return $hasil;
    }

    private function ringkas(array $hasil): string
    {
        return 'hasil: ' . json_encode(array_intersect_key($hasil, array_flip(['code', 'status', 'late_minutes', 'message'])), JSON_UNESCAPED_UNICODE);
    }

    private function cekTabel(): bool
    {
        $ok = true;
        foreach (self::TABEL as $tabel => $kolom) {
            if (!Schema::hasTable($tabel)) {
                $this->cek(false, "Tabel {$tabel} ada", 'belum ada, jalankan: php artisan migrate');
                $ok = false;
                continue;
            }
            $kurang = array_values(array_filter($kolom, fn ($k) => !Schema::hasColumn($tabel, $k)));
            $this->cek(!$kurang, "Tabel {$tabel} lengkap", 'kolom kurang: ' . implode(', ', $kurang));
            $ok = $ok && !$kurang;
        }

        return $ok;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s7a-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S7a',
            'latitude'   => '-7.0',
            'longitude'  => '110.0',
            'radius_km'  => '0.1',
            'time_in'    => '07:00',
            'time_out'   => '15:00',
            'timezone'   => self::TZ,
            'type'       => 'school',
            'is_active'  => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s7a-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s7a',
        ])->save();

        return $user->fresh();
    }

    private function harusGagal(callable $aksi, string $pesanHarusMemuat, string $nama): void
    {
        try {
            $aksi();
            $this->cek(false, $nama, 'TIDAK ditolak, padahal seharusnya ditolak');
        } catch (Throwable $e) {
            $cocok = stripos($e->getMessage(), $pesanHarusMemuat) !== false;
            $this->cek($cocok, $nama, 'ditolak dengan alasan lain: ' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    private function cek(bool $ok, string $nama, string $detail = ''): void
    {
        if ($ok) {
            $this->lulus++;
            $this->line("  <info>LULUS</info>  {$nama}");
        } else {
            $this->gagal++;
            $this->line("  <error>GAGAL</error>  {$nama}" . ($detail !== '' ? "  ({$detail})" : ''));
        }
    }

    private function ringkasan(): int
    {
        $this->newLine();
        $this->line("Lulus: {$this->lulus}");
        $this->{$this->gagal ? 'error' : 'info'}("Gagal: {$this->gagal}");

        return $this->gagal ? self::FAILURE : self::SUCCESS;
    }
}
