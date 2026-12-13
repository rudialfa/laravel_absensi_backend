<?php

namespace App\Console\Commands;

use App\Events\School\ActivityAttendanceRecorded;
use App\Models\School\AcademicYear;
use App\Models\School\ActivityAttendance;
use App\Models\School\ActivitySchedule;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\User;
use App\Services\School\ActivityService;
use App\Services\School\DeviceService;
use App\Services\School\LeaveRequestService;
use App\Services\School\RfidCardService;
use App\Services\School\TapProcessor;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S5a: uji kegiatan (ekskul, ibadah berjamaah, upacara, les) dan perangkat mode kegiatan.
 *
 *   php artisan school:test-s5a        (target: "Gagal: 0")
 *   php artisan school:test-s5a -v     (tampilkan juga kode hasil tiap tap)
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS5a extends Command
{
    protected $signature = 'school:test-s5a';

    protected $description = 'Tahap S5a: uji kegiatan & perangkat mode kegiatan (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'school_activities'    => ['company_id', 'school_unit_id', 'name', 'category', 'participant_scope', 'is_mandatory', 'skip_holidays', 'open_before_minutes', 'late_after_minutes', 'supervisor_user_id', 'is_active'],
        'activity_schedules'   => ['company_id', 'school_activity_id', 'day_of_week', 'start_time', 'end_time'],
        'activity_members'     => ['company_id', 'school_activity_id', 'student_id', 'joined_at', 'left_at'],
        'activity_classes'     => ['company_id', 'school_activity_id', 'school_class_id'],
        'activity_devices'     => ['company_id', 'school_activity_id', 'school_device_id'],
        'activity_attendances' => ['company_id', 'school_activity_id', 'activity_schedule_id', 'student_id', 'date', 'status', 'late_minutes', 'tapped_at', 'device_id', 'is_offline', 'source'],
    ];

    private int $lulus = 0;
    private int $gagal = 0;
    private int $jumlahHadir = 0;

    private TapProcessor $tap;

    public function handle(): int
    {
        $this->info('=== Uji tahap S5a: kegiatan & perangkat mode kegiatan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        Event::listen(ActivityAttendanceRecorded::class, function () {
            $this->jumlahHadir++;
        });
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
        $this->jam('2026-12-14 08:00');
        $layanan = app(ActivityService::class);

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S5a Sekolah A');
        $b = $this->buatLembaga('UJI S5a Sekolah B');

        SchoolContext::set($a);
        $unit  = SchoolUnit::create(['name' => 'SD Uji S5a', 'jenjang' => 'sd', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $tahun = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $k5A   = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '5A', 'grade_level' => 5]);
        $k5B   = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '5B', 'grade_level' => 5]);

        $s = [];
        foreach ([1 => $k5A, 2 => $k5A, 3 => $k5B, 4 => $k5A, 5 => $k5A, 6 => $k5B] as $n => $kelas) {
            $s[$n] = Student::create(['school_unit_id' => $unit->id, 'nis' => "S5A-00{$n}", 'name' => "Santri {$n}", 'gender' => 'L']);
            $s[$n]->assignToClass($kelas, 'masuk', Carbon::parse('2026-07-13'));
            $s[$n] = $s[$n]->fresh();
        }

        $admin = $this->buatUser($a, 'admin', 'Admin Uji S5a');
        $guru  = $this->buatUser($a, 'guru', 'Pembina Uji S5a');

        $rfid = app(RfidCardService::class);
        foreach ($s as $n => $siswa) {
            $rfid->assign($siswa, "D500000{$n}");
        }
        $rfid->assign($guru, 'D5000099');

        $perangkat = app(DeviceService::class);
        [$masjid]  = $perangkat->create(['name' => 'Masjid', 'mode' => 'kegiatan']);
        [$aula]    = $perangkat->create(['name' => 'Aula', 'mode' => 'kegiatan']);
        [$lain]    = $perangkat->create(['name' => 'Perangkat Kegiatan Umum', 'mode' => 'kegiatan']);
        [$gerbang] = $perangkat->create(['name' => 'Gerbang', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);

        $pramuka = SchoolActivity::create(['name' => 'Pramuka', 'category' => 'ekskul', 'supervisor_user_id' => $guru->id])->fresh();
        ActivitySchedule::create(['school_activity_id' => $pramuka->id, 'day_of_week' => 5, 'start_time' => '14:00', 'end_time' => '16:00']);
        foreach ([1, 2, 4, 5] as $n) {
            $layanan->addMember($pramuka, $s[$n], '2026-07-13');
        }
        $layanan->attachDevice($pramuka, $aula);

        $subuh = SchoolActivity::create(['name' => 'Sholat Subuh Berjamaah', 'category' => 'ibadah', 'participant_scope' => 'unit', 'school_unit_id' => $unit->id, 'skip_holidays' => false])->fresh();
        ActivitySchedule::create(['school_activity_id' => $subuh->id, 'day_of_week' => null, 'start_time' => '04:15', 'end_time' => '05:00']);
        $layanan->attachDevice($subuh, $masjid);

        $les = SchoolActivity::create(['name' => 'Les Matematika', 'category' => 'les', 'participant_scope' => 'kelas', 'is_mandatory' => false])->fresh();
        ActivitySchedule::create(['school_activity_id' => $les->id, 'day_of_week' => 1, 'start_time' => '14:00', 'end_time' => '15:00']);
        $layanan->attachClass($les, $k5B);
        $layanan->attachDevice($les, $aula);

        $upacara = SchoolActivity::create(['name' => 'Upacara', 'category' => 'upacara', 'participant_scope' => 'unit', 'school_unit_id' => $unit->id])->fresh();
        ActivitySchedule::create(['school_activity_id' => $upacara->id, 'day_of_week' => 4, 'start_time' => '07:00', 'end_time' => '07:30']);

        SchoolHoliday::create(['name' => 'Libur Uji', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17']);
        app(LeaveRequestService::class)->submitStudentLeave($admin, $s[4], 'izin', '2026-12-18', '2026-12-18', 'Ikut lomba');
        SchoolContext::set($a);

        // ---------- 1. Pengaturan kegiatan ----------
        $this->newLine();
        $this->line('<comment>-- 1. Pengaturan kegiatan --</comment>');
        $this->cek($pramuka->participant_scope === 'anggota' && $pramuka->is_mandatory === true && $pramuka->open_before_minutes === 15 && $pramuka->late_after_minutes === 10,
            '1.1 Kegiatan dibuat dengan bawaan: cakupan anggota, wajib, buka 15 menit sebelum, terlambat lewat 10 menit');
        $this->harusGagal(fn () => SchoolActivity::create(['name' => 'X', 'category' => 'olahraga']), 'Kategori', '1.2 Kategori yang tidak dikenal ditolak');
        $this->harusGagal(fn () => SchoolActivity::create(['name' => 'X', 'category' => 'ekskul', 'participant_scope' => 'semua']), 'Cakupan', '1.3 Cakupan peserta yang tidak dikenal ditolak');
        $this->harusGagal(fn () => ActivitySchedule::create(['school_activity_id' => $pramuka->id, 'day_of_week' => 5, 'start_time' => '16:00', 'end_time' => '14:00']), 'Jam selesai',
            '1.4 Jam selesai sebelum jam mulai ditolak');
        $this->harusGagal(fn () => ActivitySchedule::create(['school_activity_id' => $pramuka->id, 'day_of_week' => 8, 'start_time' => '14:00', 'end_time' => '15:00']), 'Hari harus',
            '1.5 Hari di luar 1-7 ditolak');
        $kajian = SchoolActivity::create(['name' => 'Kajian (nonaktif)', 'category' => 'kajian', 'is_active' => false]);
        $jKajian = ActivitySchedule::create(['school_activity_id' => $kajian->id, 'start_time' => '7:5', 'end_time' => '8:0']);
        $this->cek($jKajian->start_time === '07:05:00' && $jKajian->end_time === '08:00:00', '1.6 Jam ditulis "7:5" dirapikan jadi 07:05:00');

        $ids = fn (SchoolActivity $k, string $tgl) => $layanan->participants($k, $tgl)->orderBy('id')->pluck('id')->all();
        $this->cek($ids($pramuka, '2026-12-14') === [$s[1]->id, $s[2]->id, $s[4]->id, $s[5]->id]
            && count($ids($subuh, '2026-12-14')) === 6
            && $ids($les, '2026-12-14') === [$s[3]->id, $s[6]->id],
            '1.7 Peserta: Pramuka = 4 anggota, Subuh = semua siswa unit (6), Les = siswa kelas 5B');
        $this->harusGagal(fn () => $layanan->addMember($subuh, $s[1]), 'tidak memakai daftar anggota', '1.8 Kegiatan cakupan unit tidak memakai daftar anggota');
        $this->harusGagal(fn () => $layanan->attachDevice($pramuka, $gerbang), 'mode kegiatan', '1.9 Perangkat gerbang tidak bisa dihubungkan ke kegiatan');
        $kelasB = SchoolContext::run($b, function () {
            $u = SchoolUnit::create(['name' => 'SD B', 'jenjang' => 'sd', 'timezone' => self::TZ]);
            $t = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30']);

            return SchoolClass::create(['school_unit_id' => $u->id, 'academic_year_id' => $t->id, 'name' => '5A', 'grade_level' => 5]);
        });
        $this->harusGagal(fn () => $layanan->attachClass($les, $kelasB), 'bukan milik lembaga', '1.10 Kelas sekolah lain tidak bisa dihubungkan');
        $layanan->removeMember($pramuka, $s[5], '2026-12-19');
        $this->cek(in_array($s[5]->id, $ids($pramuka, '2026-12-18'), true) && !in_array($s[5]->id, $ids($pramuka, '2026-12-25'), true),
            '1.11 Anggota yang keluar tetap dihitung sampai tanggal keluarnya');

        // ---------- 2. Tap kartu di perangkat kegiatan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Tap kartu di perangkat kegiatan --</comment>');
        $h = $this->online($aula, 'D5000001', '2026-12-18 13:50');
        $this->cek($h['code'] === 'OK_HADIR' && $h['status'] === 'hadir' && ($h['activity'] ?? '') === 'Pramuka', '2.1 Jumat 13:50 (buka 13:45) -> hadir Pramuka', $this->ringkas($h));
        $h = $this->online($aula, 'D5000002', '2026-12-18 13:40');
        $this->cek($h['code'] === 'TIDAK_ADA_KEGIATAN', '2.2 Jumat 13:40 (belum buka) -> TIDAK_ADA_KEGIATAN', $this->ringkas($h));
        $h = $this->online($aula, 'D5000002', '2026-12-18 14:12');
        $this->cek($h['code'] === 'OK_HADIR' && $h['status'] === 'terlambat' && $h['late_minutes'] === 12, '2.3 Jumat 14:12 -> terlambat 12 menit', $this->ringkas($h));
        $h = $this->online($aula, 'D5000001', '2026-12-18 14:20');
        $this->cek($h['code'] === 'SUDAH_HADIR', '2.4 Tap ulang -> SUDAH_HADIR', $this->ringkas($h));
        $h = $this->online($aula, 'D5000003', '2026-12-18 14:05');
        $this->cek($h['code'] === 'BUKAN_PESERTA', '2.5 Siswa yang bukan anggota Pramuka -> BUKAN_PESERTA', $this->ringkas($h));
        $h = $this->online($aula, 'D5000001', '2026-12-18 16:30');
        $this->cek($h['code'] === 'TIDAK_ADA_KEGIATAN', '2.6 Sesudah kegiatan selesai -> TIDAK_ADA_KEGIATAN', $this->ringkas($h));
        $h = $this->online($aula, 'D5000003', '2026-12-14 14:05');
        $this->cek($h['code'] === 'OK_HADIR' && ($h['activity'] ?? '') === 'Les Matematika', '2.7 Perangkat Aula hari Senin otomatis mencatat Les Matematika', $this->ringkas($h));
        $h = $this->online($masjid, 'D5000001', '2026-12-19 04:20');
        $this->cek($h['code'] === 'OK_HADIR' && ($h['activity'] ?? '') === 'Sholat Subuh Berjamaah', '2.8 Sabtu 04:20 di Masjid -> hadir Subuh (kegiatan harian, termasuk akhir pekan)', $this->ringkas($h));
        $h = $this->online($aula, 'D5000002', '2026-12-19 04:20');
        $this->cek($h['code'] === 'TIDAK_ADA_KEGIATAN', '2.9 Perangkat Aula tidak melayani Subuh (tidak dihubungkan)', $this->ringkas($h));
        $h = $this->online($lain, 'D5000002', '2026-12-19 04:25');
        $this->cek($h['code'] === 'OK_HADIR' && ($h['activity'] ?? '') === 'Sholat Subuh Berjamaah', '2.10 Perangkat kegiatan tanpa hubungan melayani semua kegiatan', $this->ringkas($h));
        $h = $this->online($masjid, 'D5000099', '2026-12-19 04:30');
        $this->cek($h['code'] === 'BUKAN_PESERTA', '2.11 Kartu pegawai di perangkat kegiatan tidak dicatat', $this->ringkas($h));

        $h = $this->online($masjid, 'D5000003', '2026-12-20 04:40');
        $h2 = $this->offline($masjid, 'D5000003', '2026-12-20 04:18', 501, 1, '2026-12-20 04:50');
        $baris = ActivityAttendance::where('student_id', $s[3]->id)->where('date', '2026-12-20')->first();
        $this->cek($h['status'] === 'terlambat' && $h2['code'] === 'HADIR_DIPERBARUI' && $baris?->status === 'hadir' && $baris->is_offline === true,
            '2.12 Tap offline yang lebih awal tiba belakangan -> jam hadir dimajukan, status jadi hadir', $this->ringkas($h2));
        $h = $this->online($lain, 'D5000001', '2026-12-17 07:10');
        $this->cek($h['code'] === 'TIDAK_ADA_KEGIATAN', '2.13 Upacara di hari libur sekolah tidak berjalan', $this->ringkas($h));
        $h = $this->online($gerbang, 'D5000001', '2026-12-14 06:50');
        $this->cek($h['code'] === 'OK_MASUK', '2.14 Perangkat gerbang tetap berjalan seperti S2', $this->ringkas($h));
        $this->cek($this->jumlahHadir === 6, '2.15 Peristiwa ActivityAttendanceRecorded terkirim untuk setiap hadir baru', 'jumlah=' . $this->jumlahHadir);

        // ---------- 3. Alpa otomatis & status manual ----------
        $this->newLine();
        $this->line('<comment>-- 3. Alpa otomatis & status manual --</comment>');
        $jPramuka = ActivitySchedule::where('school_activity_id', $pramuka->id)->first();
        $status = fn (SchoolActivity $k, string $tgl) => ActivityAttendance::where('school_activity_id', $k->id)->where('date', $tgl)->pluck('status', 'student_id')->all();

        $layanan->markAbsent($this->waktu('2026-12-18 15:00'), null, $a);
        $this->cek(count($status($pramuka, '2026-12-18')) === 2, '3.1 Sesi belum selesai -> belum ada alpa (hanya 2 yang tap)');

        $layanan->markAbsent($this->waktu('2026-12-18 16:05'), null, $a);
        $p = $status($pramuka, '2026-12-18');
        $this->cek(count($p) === 4 && $p[$s[1]->id] === 'hadir' && $p[$s[2]->id] === 'terlambat' && $p[$s[4]->id] === 'izin' && $p[$s[5]->id] === 'alpa',
            '3.2 Sesudah selesai: yang izin sekolah (disetujui) jadi izin, yang tidak tap jadi alpa', json_encode($p));
        $r = $layanan->markAbsent($this->waktu('2026-12-18 16:10'), null, $a);
        $this->cek($r['marked'] === 0, '3.3 Dijalankan ulang -> tidak membuat dobel', json_encode($r));

        $layanan->markAbsent($this->waktu('2026-12-14 15:30'), null, $a);
        $this->cek(count($status($les, '2026-12-14')) === 1, '3.4 Kegiatan tidak wajib (Les) tidak membuat alpa otomatis');

        $layanan->markAbsent($this->waktu('2026-12-17 08:00'), null, $a);
        $this->cek(count($status($upacara, '2026-12-17')) === 0 && count($status($subuh, '2026-12-17')) === 6,
            '3.5 Hari libur: Upacara dilewati, Subuh (tetap jalan saat libur) mencatat alpa');

        $manual = $layanan->setStatus($jPramuka, $s[5], '2026-12-18', 'sakit', 'Surat menyusul', $guru);
        $this->cek($manual->status === 'sakit' && $manual->source === 'manual' && (int) $manual->recorded_by === $guru->id,
            '3.6 Pembina mengubah alpa menjadi sakit secara manual');

        // ---------- 4. Pemisahan sekolah ----------
        $this->newLine();
        $this->line('<comment>-- 4. Pemisahan sekolah --</comment>');
        [$alatB] = SchoolContext::run($b, fn () => $perangkat->create(['name' => 'Masjid B', 'mode' => 'kegiatan']));
        $h = $this->online($alatB, 'D5000001', '2026-12-19 04:20');
        $this->cek($h['code'] === 'CARD_NOT_FOUND', '4.1 Kartu sekolah A di perangkat kegiatan sekolah B -> tidak dikenal', $this->ringkas($h));
        $this->cek(SchoolContext::run($b, fn () => SchoolActivity::count()) === 0, '4.2 Sekolah B tidak melihat kegiatan sekolah A');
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
        $this->tampil($uid, $lokal, $hasil);

        return $hasil;
    }

    private function offline(SchoolDevice $alat, string $uid, string $lokal, int $antrean, int $urut, string $sekarang): array
    {
        $this->jam($sekarang);
        $hasil = $this->tap->process($alat, $uid, $this->waktu($lokal), true, $antrean, $urut)['body'];
        $this->tampil($uid, $lokal . ' (offline)', $hasil);

        return $hasil;
    }

    private function tampil(string $uid, string $jam, array $hasil): void
    {
        if ($this->output->isVerbose()) {
            $this->line("           <fg=gray>tap {$uid} {$jam} -> {$hasil['code']}</>");
        }
    }

    private function ringkas(array $hasil): string
    {
        return 'hasil: ' . json_encode(array_intersect_key($hasil, array_flip(['code', 'status', 'late_minutes', 'activity', 'message'])), JSON_UNESCAPED_UNICODE);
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
        foreach (array_merge(['companies', 'users', 'students', 'device_taps', 'student_attendances'], array_keys(self::TABEL)) as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s5a-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S5a',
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
            'email'      => 'uji-s5a-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s5a',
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
