<?php

namespace App\Console\Commands;

use App\Events\School\AttendanceRecorded;
use App\Models\School\AcademicYear;
use App\Models\School\DeviceTap;
use App\Models\School\Firmware;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\DeviceService;
use App\Services\School\FirmwareService;
use App\Services\School\RfidCardService;
use App\Services\School\TapProcessor;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S2: uji perangkat, tap kartu, absensi siswa & pegawai, alpa otomatis, dan firmware.
 *
 *   php artisan school:test-s2        (target: "Gagal: 0")
 *   php artisan school:test-s2 -v     (tampilkan juga kode hasil tiap tap)
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File firmware uji dihapus.
 * Jam "sekarang" dikendalikan dengan Carbon::setTestNow, jadi tidak bergantung jam komputer.
 */
class SchoolTestS2 extends Command
{
    protected $signature = 'school:test-s2';

    protected $description = 'Tahap S2: uji perangkat RFID, tap, absensi, alpa otomatis, firmware (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'school_devices'      => ['company_id', 'school_unit_id', 'code', 'api_key_hash', 'mode', 'is_active', 'last_seen_at', 'pending_taps', 'firmware_build', 'ota_channel', 'ota_status'],
        'device_taps'         => ['company_id', 'device_id', 'queue_id', 'seq', 'uid', 'cardable_type', 'cardable_id', 'tapped_at', 'is_offline', 'result_code'],
        'school_holidays'     => ['company_id', 'school_unit_id', 'name', 'start_date', 'end_date'],
        'student_attendances' => ['company_id', 'school_unit_id', 'student_id', 'school_class_id', 'date', 'status', 'late_minutes', 'check_in_at', 'check_out_at', 'source'],
        'staff_attendances'   => ['company_id', 'school_unit_id', 'user_id', 'date', 'status', 'late_minutes', 'check_in_at', 'check_out_at', 'source'],
        'firmwares'           => ['build', 'version', 'channel', 'is_active', 'file_path', 'size', 'md5', 'sha256'],
    ];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var AttendanceRecorded[] */
    private array $peristiwa = [];

    /** @var string[] file yang harus dihapus di akhir */
    private array $fileSampah = [];

    private TapProcessor $tap;

    public function handle(): int
    {
        $this->info('=== Uji tahap S2: perangkat, tap kartu, absensi ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        Event::listen(AttendanceRecorded::class, function (AttendanceRecorded $e) {
            $this->peristiwa[] = $e;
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
            foreach ($this->fileSampah as $f) {
                File::delete($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_filter($this->fileSampah, fn ($f) => File::exists($f));
        $this->cek(!$sisa, 'File firmware uji sudah dihapus', implode(', ', $sisa));

        return $this->ringkasan();
    }

    // =================================================================
    // SKENARIO
    // =================================================================
    private function skenario(): void
    {
        Carbon::setTestNow($this->jam('2026-12-14 06:00'));

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S2 Sekolah A');
        $b = $this->buatLembaga('UJI S2 Sekolah B');

        SchoolContext::set($a);
        $unit  = SchoolUnit::create(['name' => 'SD Uji S2', 'jenjang' => 'sd', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $unit->refresh();
        $tahun = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $kelas = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '1A', 'grade_level' => 1]);

        $siswa = [];
        foreach ([1, 2, 3, 4, 5] as $n) {
            $siswa[$n] = Student::create(['school_unit_id' => $unit->id, 'nis' => "S2-00{$n}", 'name' => "Siswa Uji {$n}", 'gender' => $n % 2 ? 'L' : 'P']);
            $siswa[$n]->assignToClass($kelas, 'masuk', Carbon::parse('2026-07-13'));
        }

        $guru = $this->buatUser($a, 'guru', 'Guru Uji S2');
        SchoolStaff::create(['user_id' => $guru->id, 'school_unit_id' => $unit->id]);

        $rfid = app(RfidCardService::class);
        foreach ([1, 2, 3, 4, 5] as $n) {
            $rfid->assign($siswa[$n], "A100000{$n}");
        }
        $rfid->assign($guru, 'B2000001');

        // ---------- 1. Perangkat ----------
        $this->newLine();
        $this->line('<comment>-- 1. Perangkat ESP32 --</comment>');
        $perangkat = app(DeviceService::class);

        [$gerbang, $kunci] = $perangkat->create(['name' => 'Gerbang Depan', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);
        $this->cek(str_starts_with($gerbang->code, 'SD') && strlen($gerbang->code) === 8 && strlen($kunci) === 40,
            '1.1 Perangkat dibuat: kode 8 karakter (SDxxxxxx) + kunci rahasia 40 karakter', "kode={$gerbang->code}");
        $this->cek($gerbang->api_key_hash === hash('sha256', $kunci) && !array_key_exists('api_key_hash', $gerbang->toArray()),
            '1.2 Database hanya menyimpan hash kunci, dan hash tidak ikut terkirim di JSON');
        $this->cek($perangkat->authenticate(strtolower($gerbang->code), $kunci)?->id === $gerbang->id, '1.3 Login perangkat dengan kode + kunci yang benar berhasil');
        $this->cek($perangkat->authenticate($gerbang->code, 'kunci-salah') === null, '1.4 Kunci salah ditolak');

        $kunciBaru = $perangkat->rotateKey($gerbang);
        $this->cek($perangkat->authenticate($gerbang->code, $kunci) === null && $perangkat->authenticate($gerbang->code, $kunciBaru)?->id === $gerbang->id,
            '1.5 Ganti kunci: kunci lama langsung tidak berlaku');

        [$mati, $kunciMati] = $perangkat->create(['name' => 'Perangkat Mati', 'mode' => 'gerbang']);
        $mati->forceFill(['is_active' => false])->save();
        [$kegiatan] = $perangkat->create(['name' => 'Lab Komputer', 'mode' => 'kegiatan']);
        $this->cek($perangkat->authenticate($mati->code, $kunciMati) === null, '1.6 Perangkat nonaktif tidak bisa login walau kuncinya benar');

        $perangkat->touch($gerbang, '192.168.1.50', 3, '1.3.0', 4);
        $gerbang->refresh();
        $onlineSekarang = $gerbang->isOnline();
        Carbon::setTestNow($this->jam('2026-12-14 06:10'));
        $this->cek($onlineSekarang && !$gerbang->isOnline() && $gerbang->firmware_build === 3 && $gerbang->pending_taps === 4 && $gerbang->last_ip === '192.168.1.50',
            '1.7 Status perangkat: online, IP, build firmware, antrean offline; offline setelah 7 menit tanpa kabar');

        $this->harusGagal(fn () => $perangkat->create(['name' => 'X', 'mode' => 'kantin']), 'Mode perangkat', '1.8 Mode selain gerbang/kegiatan/asrama ditolak');

        [$unitB, $alatB] = SchoolContext::run($b, function () use ($perangkat) {
            $u = SchoolUnit::create(['name' => 'SMP Uji S2', 'jenjang' => 'smp', 'timezone' => self::TZ]);
            [$d] = $perangkat->create(['name' => 'Gerbang B', 'mode' => 'gerbang', 'school_unit_id' => $u->id]);

            return [$u, $d];
        });
        $this->harusGagal(fn () => $perangkat->create(['name' => 'X', 'school_unit_id' => $unitB->id]), 'bukan milik lembaga',
            '1.9 Perangkat sekolah A tidak bisa memakai unit sekolah B');

        // ---------- 2. Tap online hari Senin ----------
        $this->newLine();
        $this->line('<comment>-- 2. Tap online (Senin 14-12-2026) --</comment>');
        $h = $this->online($gerbang, 'a1000001', '2026-12-14 06:50');
        $abs1 = StudentAttendance::where('student_id', $siswa[1]->id)->where('date', '2026-12-14')->first();
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'hadir' && $abs1?->school_class_id === $kelas->id && $abs1?->source === 'rfid',
            '2.1 Siswa 1 tap 06:50 -> MASUK, status hadir, kelas tercatat', $this->ringkas($h));

        $h = $this->online($gerbang, 'A1000001', '2026-12-14 06:50:30');
        $this->cek($h['code'] === 'TAP_GANDA', '2.2 Tap ulang 30 detik kemudian -> TAP_GANDA (diabaikan)', $this->ringkas($h));

        $h = $this->online($gerbang, 'A1000001', '2026-12-14 07:30');
        $this->cek($h['code'] === 'SUDAH_MASUK', '2.3 Tap lagi 07:30 -> SUDAH_MASUK', $this->ringkas($h));

        $h = $this->online($gerbang, 'A1000002', '2026-12-14 07:25');
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'terlambat' && $h['late_minutes'] === 25,
            '2.4 Siswa 2 tap 07:25 (batas 07:15) -> terlambat 25 menit', $this->ringkas($h));

        $r = $this->tap->process($gerbang, 'FFFF0000');
        $this->cek($r['http'] === 404 && $r['body']['code'] === 'CARD_NOT_FOUND', '2.5 Kartu tidak terdaftar -> CARD_NOT_FOUND (404)', $this->ringkas($r['body']));

        $r = $this->tap->process($gerbang, 'ZZ');
        $this->cek($r['http'] === 422 && $r['body']['code'] === 'INVALID_UID', '2.6 UID rusak -> INVALID_UID (422)', $this->ringkas($r['body']));

        $h = $this->online($gerbang, 'A1000001', '2026-12-14 12:30');
        $abs1->refresh();
        $this->cek($h['code'] === 'OK_PULANG' && $abs1->check_out_at?->copy()->setTimezone(self::TZ)->format('H:i') === '12:30',
            '2.7 Tap 12:30 (sesudah 12:00) -> PULANG tercatat', $this->ringkas($h));

        $h = $this->online($gerbang, 'A1000001', '2026-12-14 13:00');
        $this->cek($h['code'] === 'SUDAH_PULANG', '2.8 Tap lagi 13:00 -> SUDAH_PULANG', $this->ringkas($h));

        $kodeLog = DeviceTap::where('cardable_id', $siswa[1]->id)->where('cardable_type', Student::class)->orderBy('id')->pluck('result_code')->all();
        $this->cek($kodeLog === ['OK_MASUK', 'TAP_GANDA', 'SUDAH_MASUK', 'OK_PULANG', 'SUDAH_PULANG']
            && DeviceTap::whereIn('result_code', ['CARD_NOT_FOUND', 'INVALID_UID'])->count() === 2,
            '2.9 Semua tap tercatat di device_taps, termasuk yang ditolak', implode(',', $kodeLog));
        $this->cek(count($this->peristiwa) === 3 && $this->peristiwa[0]->type === 'masuk' && $this->peristiwa[2]->type === 'pulang',
            '2.10 Peristiwa AttendanceRecorded terkirim untuk masuk & pulang (untuk notifikasi wali di S4)', 'jumlah=' . count($this->peristiwa));

        // ---------- 3. Aturan hari & jam ----------
        $this->newLine();
        $this->line('<comment>-- 3. Aturan hari & jam --</comment>');
        $h = $this->online($gerbang, 'A1000001', '2026-12-15 05:00');
        $this->cek($h['code'] === 'TERLALU_PAGI', '3.1 Tap 05:00 (gerbang buka 05:30) -> TERLALU_PAGI', $this->ringkas($h));
        $h = $this->online($gerbang, 'A1000001', '2026-12-19 07:00');
        $this->cek($h['code'] === 'LIBUR', '3.2 Tap hari Sabtu (bukan hari sekolah) -> LIBUR', $this->ringkas($h));
        SchoolHoliday::create(['name' => 'Libur Uji', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);
        $h = $this->online($gerbang, 'A1000001', '2026-12-16 07:00');
        $this->cek($h['code'] === 'LIBUR', '3.3 Tap di tanggal libur sekolah -> LIBUR', $this->ringkas($h));
        $this->cek(!SchoolHoliday::isHoliday($b, $unitB->id, '2026-12-16'), '3.4 Libur sekolah A tidak berlaku untuk sekolah B');

        // ---------- 4. Pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 4. Absensi pegawai --</comment>');
        $h = $this->online($gerbang, 'B2000001', '2026-12-14 06:40');
        $absG = StaffAttendance::where('user_id', $guru->id)->where('date', '2026-12-14')->first();
        $this->cek($h['code'] === 'OK_MASUK' && $h['kind'] === 'pegawai' && $absG?->status === 'hadir',
            '4.1 Guru tap 06:40 -> masuk ke staff_attendances (terpisah dari siswa)', $this->ringkas($h));
        $h = $this->online($gerbang, 'B2000001', '2026-12-14 15:30');
        $this->cek($h['code'] === 'OK_PULANG', '4.2 Guru tap 15:30 -> PULANG', $this->ringkas($h));
        $h = $this->online($gerbang, 'B2000001', '2026-12-15 07:20');
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'terlambat' && $h['late_minutes'] === 20,
            '4.3 Guru tap 07:20 (batas pegawai 07:15) -> terlambat 20 menit', $this->ringkas($h));
        $h = $this->online($gerbang, 'B2000001', '2026-12-19 08:00');
        $this->cek($h['code'] === 'OK_MASUK', '4.4 Pegawai tetap bisa absen di hari Sabtu', $this->ringkas($h));
        $this->cek(StudentAttendance::where('date', '2026-12-19')->count() === 0 && StaffAttendance::where('user_id', $guru->id)->count() === 3,
            '4.5 Absen guru hanya masuk ke tabel pegawai (3 hari), tidak ke tabel siswa');

        // ---------- 5. Antrean offline ----------
        $this->newLine();
        $this->line('<comment>-- 5. Tap dari antrean offline --</comment>');
        $h = $this->offline($gerbang, 'A1000003', '2026-12-17 12:40', 777, 1, '2026-12-17 13:00');
        $this->cek($h['code'] === 'BELUM_MASUK', '5.1 Tap pulang tiba lebih dulu -> BELUM_MASUK (disimpan)', $this->ringkas($h));
        $h = $this->offline($gerbang, 'A1000003', '2026-12-17 06:55', 777, 2, '2026-12-17 13:00');
        $abs3 = StudentAttendance::where('student_id', $siswa[3]->id)->where('date', '2026-12-17')->first();
        $this->cek($h['code'] === 'OK_MASUK'
            && $abs3?->check_out_at?->copy()->setTimezone(self::TZ)->format('H:i') === '12:40'
            && $abs3->check_in_offline === true
            && DeviceTap::where('queue_id', 777)->where('seq', 1)->value('result_code') === 'PULANG_TERTUNDA_DITERAPKAN',
            '5.2 Tap masuk 06:55 tiba -> masuk tercatat DAN pulang 12:40 yang tertunda ikut diterapkan', $this->ringkas($h));

        $jumlahLog = DeviceTap::count();
        $h = $this->offline($gerbang, 'A1000003', '2026-12-17 06:55', 777, 2, '2026-12-17 13:05');
        $this->cek($h['code'] === 'DUPLICATE' && ($h['original'] ?? null) === 'OK_MASUK' && DeviceTap::count() === $jumlahLog,
            '5.3 Tap yang sama dikirim ulang -> DUPLICATE, tidak tercatat dua kali', $this->ringkas($h));

        $h = $this->online($gerbang, 'A1000002', '2026-12-18 07:20');
        $h2 = $this->offline($gerbang, 'A1000002', '2026-12-18 06:58', 778, 1, '2026-12-18 07:30');
        $abs2 = StudentAttendance::where('student_id', $siswa[2]->id)->where('date', '2026-12-18')->first();
        $this->cek($h['status'] === 'terlambat' && $h2['code'] === 'MASUK_DIPERBARUI' && $abs2?->status === 'hadir' && $abs2->late_minutes === 0,
            '5.4 Tap offline 06:58 tiba setelah tap online 07:20 -> jam masuk dimajukan, status jadi hadir', $this->ringkas($h2));

        $this->online($gerbang, 'A1000002', '2026-12-18 13:30');
        $h = $this->offline($gerbang, 'A1000002', '2026-12-18 12:10', 778, 2, '2026-12-18 13:35');
        $abs2->refresh();
        $this->cek($h['code'] === 'PULANG_DIPERBARUI' && $abs2->check_out_at->copy()->setTimezone(self::TZ)->format('H:i') === '12:10',
            '5.5 Tap pulang offline yang lebih awal -> jam pulang pertama yang berlaku', $this->ringkas($h));

        $h = $this->offline($gerbang, 'A1000001', '2026-12-10 07:00', 778, 3, '2026-12-18 13:40');
        $this->cek($h['code'] === 'TOO_OLD', '5.6 Tap offline lebih dari 7 hari -> TOO_OLD', $this->ringkas($h));
        $h = $this->offline($gerbang, 'A1000001', '2026-12-18 13:55', 778, 4, '2026-12-18 13:40');
        $this->cek($h['code'] === 'TIME_INVALID', '5.7 Jam tap lebih maju dari jam server -> TIME_INVALID', $this->ringkas($h));

        // ---------- 6. Pemisahan sekolah & status perangkat/kartu ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pemisahan sekolah, mode, kartu nonaktif --</comment>');
        $h = $this->online($alatB, 'A1000001', '2026-12-15 07:00');
        $this->cek($h['code'] === 'CARD_NOT_FOUND' && StudentAttendance::forSchool($b)->count() === 0,
            '6.1 Kartu sekolah A ditempel di perangkat sekolah B -> tidak dikenal', $this->ringkas($h));
        $this->cek(DeviceTap::forSchool($b)->count() === 1 && (int) DeviceTap::forSchool($b)->value('company_id') === $b,
            '6.2 Tap di perangkat B tercatat sebagai milik sekolah B');
        $h = $this->online($kegiatan, 'A1000001', '2026-12-15 08:00');
        $this->cek($h['code'] === 'TIDAK_ADA_KEGIATAN', '6.3 Perangkat mode kegiatan tanpa kegiatan berjalan -> TIDAK_ADA_KEGIATAN (S5a)', $this->ringkas($h));
        $h = $this->online($mati, 'A1000001', '2026-12-15 08:00');
        $this->cek($h['code'] === 'DEVICE_INACTIVE', '6.4 Perangkat nonaktif -> DEVICE_INACTIVE', $this->ringkas($h));
        $siswa[5]->markLeft('lulus', Carbon::parse('2026-12-14'));
        $h = $this->online($gerbang, 'A1000005', '2026-12-15 07:00');
        $this->cek($h['code'] === 'CARD_NOT_FOUND', '6.5 Kartu siswa yang sudah lulus tidak bisa dipakai', $this->ringkas($h));

        // ---------- 7. Izin manual & alpa otomatis ----------
        $this->newLine();
        $this->line('<comment>-- 7. Izin manual & alpa otomatis --</comment>');
        $layanan = app(AttendanceService::class);
        $izin = $layanan->setStudentStatus($siswa[4], '2026-12-14', 'izin', 'Acara keluarga', $guru);
        $this->cek($izin->status === 'izin' && $izin->source === 'manual' && $izin->recorded_by === $guru->id, '7.1 Guru mengisi izin manual untuk siswa 4');

        $r = $layanan->markAbsent($this->jam('2026-12-14 09:00'), null, $a);
        $this->cek($r['marked'] === 0, '7.2 Sebelum jam alpa otomatis (10:00) belum ada yang ditandai', json_encode($r));

        $r = $layanan->markAbsent($this->jam('2026-12-14 10:05'), null, $a);
        $abs3Senin = StudentAttendance::where('student_id', $siswa[3]->id)->where('date', '2026-12-14')->first();
        $this->cek($r['marked'] === 1 && $abs3Senin?->status === 'alpa' && $abs3Senin->source === 'otomatis',
            '7.3 Sesudah 10:00: hanya siswa 3 (belum tap, tidak izin, masih aktif) yang ditandai alpa', json_encode($r));
        $this->cek(StudentAttendance::where('student_id', $siswa[1]->id)->where('date', '2026-12-14')->value('status') === 'hadir'
            && StudentAttendance::where('student_id', $siswa[4]->id)->where('date', '2026-12-14')->value('status') === 'izin',
            '7.4 Siswa yang hadir dan yang izin tidak tertimpa alpa');

        $r = $layanan->markAbsent($this->jam('2026-12-14 10:15'), null, $a);
        $this->cek($r['marked'] === 0, '7.5 Dijalankan ulang -> tidak membuat dobel', json_encode($r));
        $r = $layanan->markAbsent($this->jam('2026-12-16 11:00'), null, $a);
        $this->cek($r['units'] === 0 && $r['marked'] === 0, '7.6 Hari libur dilewati', json_encode($r));

        $h = $this->online($gerbang, 'A1000003', '2026-12-14 10:30');
        $abs3Senin->refresh();
        $this->cek($h['code'] === 'OK_MASUK' && $abs3Senin->status === 'terlambat' && $abs3Senin->late_minutes === 210 && $abs3Senin->source === 'rfid',
            '7.7 Siswa 3 datang 10:30 -> alpa berubah jadi terlambat 210 menit', $this->ringkas($h));
        $h = $this->online($gerbang, 'A1000004', '2026-12-14 07:05');
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'izin', '7.8 Siswa yang sudah izin lalu tap -> jam masuk tercatat, status tetap izin', $this->ringkas($h));

        // ---------- 8. Firmware / OTA ----------
        $this->newLine();
        $this->line('<comment>-- 8. Firmware (OTA) --</comment>');
        $fwSvc = app(FirmwareService::class);
        $bin2 = $this->fileBin(10 * 1024);
        $fw2 = $fwSvc->store($bin2, 902001, '9.2.1', 'uji-s2', 'Uji S2');
        $this->fileSampah[] = $fw2->fullPath();
        $this->cek(File::exists($fw2->fullPath()) && $fw2->size === 10240 && $fw2->md5 === md5_file($bin2) && $fw2->sha256 === hash_file('sha256', $bin2),
            '8.1 File .bin tersimpan dengan ukuran, MD5, dan SHA-256');
        $this->harusGagal(fn () => $fwSvc->store($this->fileBin(1921 * 1024), 902002, 'x', 'uji-s2'), 'maksimal 1920 KB', '8.2 File lebih dari 1920 KB ditolak');
        $this->harusGagal(fn () => $fwSvc->store($this->fileBin(1024, "\x00"), 902003, 'x', 'uji-s2'), 'bukan firmware ESP32', '8.3 File yang bukan firmware ESP32 ditolak');
        $this->harusGagal(fn () => $fwSvc->store($this->fileBin(1024), 902001, 'x', 'uji-s2'), 'sudah ada', '8.4 Nomor build kembar di channel yang sama ditolak');

        $fw3 = $fwSvc->store($this->fileBin(2048), 902002, '9.2.2', 'uji-s2');
        $this->fileSampah[] = $fw3->fullPath();
        $fwSvc->activate($fw2);
        $fwSvc->activate($fw3);
        $this->cek(Firmware::where('channel', 'uji-s2')->where('is_active', true)->pluck('id')->all() === [$fw3->id], '8.5 Hanya satu firmware aktif per channel');

        $gerbang->forceFill(['ota_channel' => 'uji-s2', 'firmware_build' => 902001])->save();
        $target = $fwSvc->targetFor($gerbang);
        $gerbang->forceFill(['firmware_build' => 902002])->save();
        $this->cek($target?->id === $fw3->id && $fwSvc->targetFor($gerbang) === null, '8.6 Perangkat build lama diberi update; yang sudah sama tidak');

        $gerbang->forceFill(['firmware_build' => 902001])->save();
        $fwSvc->report($gerbang, 'success', 'OTA selesai', 902002);
        $gerbang->refresh();
        $this->cek($gerbang->ota_status === 'success' && $gerbang->firmware_build === 902002, '8.7 Laporan OTA sukses memperbarui build perangkat');
        $this->harusGagal(fn () => $fwSvc->delete($fw3), 'sedang aktif', '8.8 Firmware yang sedang aktif tidak boleh dihapus');
    }

    // =================================================================
    // Pembantu tap
    // =================================================================

    private function jam(string $lokal): Carbon
    {
        return Carbon::parse($lokal, self::TZ);
    }

    /** Tap online: jam server = jam tap. */
    private function online(SchoolDevice $alat, string $uid, string $lokal): array
    {
        Carbon::setTestNow($this->jam($lokal));
        $hasil = $this->tap->process($alat, $uid)['body'];
        $this->tampil($uid, $lokal, $hasil);

        return $hasil;
    }

    /** Tap dari antrean offline: kartu ditempel jam $lokal, dikirim ke server jam $sekarang. */
    private function offline(SchoolDevice $alat, string $uid, string $lokal, int $antrean, int $urut, string $sekarang): array
    {
        Carbon::setTestNow($this->jam($sekarang));
        $hasil = $this->tap->process($alat, $uid, $this->jam($lokal), true, $antrean, $urut)['body'];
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
        return 'hasil: ' . json_encode(array_intersect_key($hasil, array_flip(['code', 'status', 'late_minutes', 'message', 'original'])), JSON_UNESCAPED_UNICODE);
    }

    private function fileBin(int $ukuran, string $awal = "\xE9"): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fw');
        file_put_contents($path, $awal . random_bytes(max(0, $ukuran - 1)));
        $this->fileSampah[] = $path;

        return $path;
    }

    // =================================================================
    // Pembantu umum
    // =================================================================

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
        foreach (array_merge(['companies', 'users', 'students', 'rfid_cards'], array_keys(self::TABEL)) as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s2-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S2',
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
            'email'      => 'uji-s2-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s2',
        ])->save();

        return $user;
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
