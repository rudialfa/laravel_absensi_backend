<?php

namespace App\Console\Commands;

use App\Events\School\LeaveRequestDecided;
use App\Events\School\LeaveRequestSubmitted;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\DeviceService;
use App\Services\School\GuardianActivationService;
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
 * Tahap S3: uji perizinan siswa & pegawai.
 *
 *   php artisan school:test-s3        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 * Jam "sekarang" dikendalikan dengan Carbon::setTestNow (Senin 14-12-2026).
 */
class SchoolTestS3 extends Command
{
    protected $signature = 'school:test-s3';

    protected $description = 'Tahap S3: uji perizinan siswa & pegawai (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'student_leave_requests' => ['company_id', 'student_id', 'school_unit_id', 'type', 'start_date', 'end_date', 'reason', 'attachment_path', 'status', 'submitted_by', 'submitted_as', 'guardian_id', 'decided_by', 'decided_at', 'decision_note', 'cancelled_by', 'cancelled_at'],
        'staff_leave_requests'   => ['company_id', 'user_id', 'school_unit_id', 'type', 'start_date', 'end_date', 'reason', 'status', 'decided_by', 'decided_at', 'cancelled_at'],
        'student_attendances'    => ['leave_request_id', 'status_before_leave'],
        'staff_attendances'      => ['leave_request_id', 'status_before_leave'],
    ];

    private int $lulus = 0;
    private int $gagal = 0;

    private int $jumlahDiajukan = 0;
    private int $jumlahDiputuskan = 0;

    private LeaveRequestService $izin;

    public function handle(): int
    {
        $this->info('=== Uji tahap S3: perizinan siswa & pegawai ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        Event::listen(LeaveRequestSubmitted::class, function () {
            $this->jumlahDiajukan++;
        });
        Event::listen(LeaveRequestDecided::class, function () {
            $this->jumlahDiputuskan++;
        });
        $this->izin = app(LeaveRequestService::class);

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

        // ---------- Data dasar ----------
        $a = $this->buatLembaga('UJI S3 Sekolah A');
        $b = $this->buatLembaga('UJI S3 Sekolah B');

        SchoolContext::set($a);
        $unit  = SchoolUnit::create(['name' => 'SD Uji S3', 'jenjang' => 'sd', 'timezone' => self::TZ, 'school_days' => '1,2,3,4,5']);
        $tahun = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);

        $admin    = $this->buatUser($a, 'admin', 'Admin Uji S3');
        $kepsek   = $this->buatUser($a, 'kepsek', 'Kepsek Uji S3');
        $guruWali = $this->buatUser($a, 'guru', 'Wali Kelas 1A');
        $guruLain = $this->buatUser($a, 'guru', 'Wali Kelas 1B');
        $staf     = $this->buatUser($a, 'staf', 'Staf TU');
        SchoolStaff::create(['user_id' => $staf->id, 'school_unit_id' => $unit->id]);

        $kelas1A = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '1A', 'grade_level' => 1, 'homeroom_user_id' => $guruWali->id]);
        $kelas1B = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '1B', 'grade_level' => 1, 'homeroom_user_id' => $guruLain->id]);

        $s1 = $this->buatSiswa($unit, $kelas1A, 'S3-001', 'Siswa Satu');
        $s2 = $this->buatSiswa($unit, $kelas1A, 'S3-002', 'Siswa Dua');
        $s3 = $this->buatSiswa($unit, $kelas1B, 'S3-003', 'Siswa Tiga');
        $s4 = $this->buatSiswa($unit, $kelas1A, 'S3-004', 'Siswa Empat');

        $aktivasi = app(GuardianActivationService::class);
        $guardian1 = Guardian::create(['name' => 'Ayah Siswa Satu', 'phone' => '081300001111']);
        $guardian1->linkStudent($s1, 'ayah', true);
        $guardian3 = Guardian::create(['name' => 'Ibu Siswa Tiga', 'phone' => '081300003333']);
        $guardian3->linkStudent($s3, 'ibu', true);
        $wali  = $aktivasi->activate('081300001111', $aktivasi->issueCode($guardian1));
        $aktivasi->activate('081300003333', $aktivasi->issueCode($guardian3));

        SchoolHoliday::create(['name' => 'Libur Uji', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16']);

        [$gerbang] = app(DeviceService::class)->create(['name' => 'Gerbang Uji S3', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);
        app(RfidCardService::class)->assign($s1, 'C3000001');

        $kepsekB = SchoolContext::run($b, fn () => $this->buatUser($b, 'kepsek', 'Kepsek Sekolah B'));

        // ---------- 1. Pengajuan oleh wali ----------
        $this->newLine();
        $this->line('<comment>-- 1. Pengajuan izin oleh wali --</comment>');
        SchoolContext::clear(); // aplikasi wali tidak punya lembaga aktif
        $izin1 = $this->izin->submitStudentLeave($wali, $s1, 'sakit', '2026-12-14', '2026-12-18', 'Demam, surat dokter terlampir', 'izin/surat-dokter.jpg');
        $this->cek($izin1->status === 'menunggu' && $izin1->submitted_as === 'wali' && (int) $izin1->guardian_id === $guardian1->id && $izin1->type === 'sakit',
            '1.1 Wali mengajukan sakit 14-18 Des untuk anaknya -> menunggu persetujuan');
        $this->cek($izin1->attachment_path === 'izin/surat-dokter.jpg' && (int) $izin1->company_id === $a, '1.2 Lampiran surat tersimpan, izin tercatat di sekolah anak');
        $this->cek($this->jumlahDiajukan === 1, '1.3 Peristiwa LeaveRequestSubmitted terkirim (untuk notifikasi wali kelas di S4)');

        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s3, 'izin', '2026-12-15', '2026-12-15', 'X'), 'bukan anak',
            '1.4 Wali tidak bisa mengajukan izin untuk anak orang lain');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-17', '2026-12-17', 'X'), 'bertabrakan',
            '1.5 Tanggal yang bertabrakan dengan izin lain ditolak');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-01', '2026-12-01', 'X'), 'mundur maksimal 7',
            '1.6 Wali mengajukan mundur lebih dari 7 hari ditolak');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-22', '2026-12-21', 'X'), 'Tanggal selesai',
            '1.7 Tanggal selesai sebelum tanggal mulai ditolak');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-21', '2027-01-20', 'X'), 'maksimal 30',
            '1.8 Rentang lebih dari 30 hari ditolak');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'cuti', '2026-12-21', '2026-12-21', 'X'), 'Jenis izin',
            '1.9 Jenis selain izin/sakit ditolak');
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-21', '2026-12-21', '   '), 'Alasan',
            '1.10 Alasan kosong ditolak');

        // ---------- 2. Keputusan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Persetujuan --</comment>');
        $tap = app(TapProcessor::class);
        $this->jam('2026-12-14 07:00');
        $tap->process($gerbang, 'C3000001'); // Senin: siswa 1 sempat datang
        app(AttendanceService::class)->setStudentStatus($s1, '2026-12-15', 'alpa'); // Selasa: sudah tercatat alpa
        $this->jam('2026-12-14 08:00');

        $this->harusGagal(fn () => $this->izin->decideStudentLeave($guruLain, $izin1, true), 'tidak berhak',
            '2.1 Guru yang bukan wali kelasnya tidak bisa menyetujui');
        $this->harusGagal(fn () => $this->izin->decideStudentLeave($wali, $izin1, true), 'tidak berhak',
            '2.2 Wali tidak bisa menyetujui izinnya sendiri');

        $izin1 = $this->izin->decideStudentLeave($guruWali, $izin1, true, 'Semoga lekas sembuh');
        $this->cek($izin1->status === 'disetujui' && (int) $izin1->decided_by === $guruWali->id && $izin1->decided_at !== null,
            '2.3 Wali kelas menyetujui');

        SchoolContext::set($a);
        $absen = fn (Student $s, string $tgl) => StudentAttendance::where('student_id', $s->id)->where('date', $tgl)->first();
        $sen = $absen($s1, '2026-12-14');
        $sel = $absen($s1, '2026-12-15');
        $rab = $absen($s1, '2026-12-16');
        $kam = $absen($s1, '2026-12-17');
        $jum = $absen($s1, '2026-12-18');
        $this->cek($sen?->status === 'hadir' && $sen->leave_request_id === null, '2.4 Senin (siswa sempat tap masuk) tidak diubah');
        $this->cek($sel?->status === 'sakit' && $sel->status_before_leave === 'alpa' && (int) $sel->leave_request_id === $izin1->id,
            '2.5 Selasa: alpa diganti sakit (status lama disimpan)');
        $this->cek($rab === null, '2.6 Rabu (libur sekolah) dilewati');
        $this->cek($kam?->status === 'sakit' && $kam->source === 'izin' && $jum?->status === 'sakit' && $kam->status_before_leave === null,
            '2.7 Kamis & Jumat: baris absensi sakit dibuat');
        $this->harusGagal(fn () => $this->izin->decideStudentLeave($kepsek, $izin1, false), 'sudah diputuskan',
            '2.8 Izin yang sudah diputuskan tidak bisa diputuskan lagi');
        $this->cek($this->jumlahDiputuskan === 1, '2.9 Peristiwa LeaveRequestDecided terkirim (untuk notifikasi wali di S4)');

        // ---------- 3. Tap selama izin & pembatalan ----------
        $this->newLine();
        $this->line('<comment>-- 3. Tap selama izin & pembatalan --</comment>');
        $this->jam('2026-12-17 07:20');
        $h = $tap->process($gerbang, 'C3000001')['body'];
        $this->cek($h['code'] === 'OK_MASUK' && $h['status'] === 'sakit', '3.1 Siswa ternyata datang Kamis 07:20 -> jam masuk tercatat, status tetap sakit');
        $this->jam('2026-12-14 08:00');

        $this->harusGagal(fn () => $this->izin->cancelStudentLeave($wali, $izin1), 'tidak berhak',
            '3.2 Wali tidak bisa membatalkan izin yang sudah disetujui');
        $izin1 = $this->izin->cancelStudentLeave($admin, $izin1, 'Salah input');
        SchoolContext::set($a);
        $this->cek($izin1->status === 'dibatalkan' && (int) $izin1->cancelled_by === $admin->id, '3.3 Admin membatalkan izin yang sudah disetujui');
        $this->cek($absen($s1, '2026-12-15')?->status === 'alpa' && $absen($s1, '2026-12-15')->leave_request_id === null,
            '3.4 Selasa kembali alpa');
        $this->cek($absen($s1, '2026-12-18') === null, '3.5 Jumat: baris yang dibuat izin dihapus');
        $this->cek($absen($s1, '2026-12-17')?->status === 'terlambat' && $absen($s1, '2026-12-17')->late_minutes === 20,
            '3.6 Kamis (sempat tap 07:20) jadi terlambat 20 menit');
        $this->cek($absen($s1, '2026-12-14')?->status === 'hadir', '3.7 Senin tetap hadir');
        $this->harusGagal(fn () => $this->izin->cancelStudentLeave($admin, $izin1), 'tidak bisa dibatalkan',
            '3.8 Izin yang sudah dibatalkan tidak bisa dibatalkan lagi');

        // ---------- 4. Dicatat guru, ditolak, dibatalkan wali ----------
        $this->newLine();
        $this->line('<comment>-- 4. Dicatat guru, ditolak, dibatalkan pengaju --</comment>');
        $izin2 = $this->izin->submitStudentLeave($guruWali, $s2, 'izin', '2026-12-14', '2026-12-14', 'Acara keluarga');
        SchoolContext::set($a);
        $this->cek($izin2->status === 'disetujui' && $izin2->submitted_as === 'guru' && $absen($s2, '2026-12-14')?->status === 'izin',
            '4.1 Wali kelas mencatat izin langsung -> otomatis disetujui & absensi terisi');

        $izin3 = $this->izin->submitStudentLeave($guruLain, $s2, 'sakit', '2026-12-17', '2026-12-17', 'Kabar dari orang tua');
        $this->cek($izin3->status === 'menunggu', '4.2 Guru lain (bukan wali kelas) mencatat -> menunggu persetujuan');
        $izin3 = $this->izin->decideStudentLeave($kepsek, $izin3, false, 'Tidak ada surat');
        SchoolContext::set($a);
        $this->cek($izin3->status === 'ditolak' && $izin3->decision_note === 'Tidak ada surat' && $absen($s2, '2026-12-17') === null,
            '4.3 Kepsek menolak -> absensi tidak diubah, alasan tersimpan');

        $izin4 = $this->izin->submitStudentLeave($wali, $s1, 'izin', '2026-12-21', '2026-12-21', 'Ke dokter gigi');
        $izin4 = $this->izin->cancelStudentLeave($wali, $izin4);
        $this->cek($izin4->status === 'dibatalkan', '4.4 Wali membatalkan pengajuannya sendiri yang masih menunggu');

        $izin5 = $this->izin->submitStudentLeave($guruWali, $s2, 'sakit', '2026-11-20', '2026-11-20', 'Data susulan');
        SchoolContext::set($a);
        $this->cek($izin5->status === 'disetujui' && $absen($s2, '2026-11-20')?->status === 'sakit',
            '4.5 Pegawai sekolah boleh mencatat izin mundur sampai 30 hari');

        $s4->markLeft('pindah', Carbon::parse('2026-12-14'));
        $this->harusGagal(fn () => $this->izin->submitStudentLeave($guruWali, $s4->fresh(), 'izin', '2026-12-15', '2026-12-15', 'X'), 'tidak aktif',
            '4.6 Siswa yang sudah pindah/lulus tidak bisa diberi izin');

        // ---------- 5. Pemisahan sekolah ----------
        $this->newLine();
        $this->line('<comment>-- 5. Pemisahan sekolah --</comment>');
        $izin6 = $this->izin->submitStudentLeave($guruLain, $s2, 'izin', '2026-12-22', '2026-12-22', 'Menunggu');
        $this->harusGagal(fn () => $this->izin->decideStudentLeave($kepsekB, $izin6, true), 'tidak berhak',
            '5.1 Kepsek sekolah lain tidak bisa memutuskan izin sekolah ini');
        $this->cek(SchoolContext::run($b, fn () => StudentLeaveRequest::count()) === 0, '5.2 Sekolah B tidak melihat izin milik sekolah A');

        // ---------- 6. Izin pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 6. Izin pegawai --</comment>');
        $dinas = $this->izin->submitStaffLeave($staf, 'dinas', '2026-12-15', '2026-12-16', 'Rapat dinas kabupaten');
        $this->cek($dinas->status === 'menunggu' && (int) $dinas->school_unit_id === $unit->id, '6.1 Staf mengajukan dinas 15-16 Des -> menunggu');
        $this->harusGagal(fn () => $this->izin->decideStaffLeave($staf, $dinas, true), 'izin sendiri', '6.2 Tidak boleh menyetujui izin sendiri');
        $this->harusGagal(fn () => $this->izin->decideStaffLeave($guruWali, $dinas, true), 'tidak berhak', '6.3 Guru tidak bisa menyetujui izin pegawai');

        $dinas = $this->izin->decideStaffLeave($kepsek, $dinas, true);
        SchoolContext::set($a);
        $baris = StaffAttendance::where('user_id', $staf->id)->get();
        $this->cek($dinas->status === 'disetujui' && $baris->count() === 1 && $baris[0]->status === 'dinas' && $baris[0]->date->toDateString() === '2026-12-15',
            '6.4 Kepsek menyetujui -> absensi pegawai Selasa = dinas (Rabu libur dilewati)');

        $dinas = $this->izin->cancelStaffLeave($admin, $dinas);
        SchoolContext::set($a);
        $this->cek($dinas->status === 'dibatalkan' && StaffAttendance::where('user_id', $staf->id)->count() === 0,
            '6.5 Admin membatalkan -> absensi pegawai dikembalikan');

        $this->harusGagal(fn () => $this->izin->submitStaffLeave($wali, 'izin', '2026-12-15', '2026-12-15', 'X'), 'Hanya pegawai sekolah',
            '6.6 Akun wali tidak bisa mengajukan izin pegawai');
        $this->izin->submitStaffLeave($staf, 'izin', '2026-12-15', '2026-12-15', 'Keperluan keluarga');
        $this->harusGagal(fn () => $this->izin->submitStaffLeave($staf, 'sakit', '2026-12-15', '2026-12-15', 'X'), 'bertabrakan',
            '6.7 Izin pegawai yang bertabrakan ditolak');
        $this->harusGagal(fn () => $this->izin->submitStaffLeave($staf, 'cuti', '2026-12-21', '2026-12-21', 'X'), 'Jenis izin',
            '6.8 Jenis selain izin/sakit/dinas ditolak');
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function jam(string $lokal): void
    {
        Carbon::setTestNow(Carbon::parse($lokal, self::TZ));
    }

    private function buatSiswa(SchoolUnit $unit, SchoolClass $kelas, string $nis, string $nama): Student
    {
        $s = Student::create(['school_unit_id' => $unit->id, 'nis' => $nis, 'name' => $nama, 'gender' => 'L']);
        $s->assignToClass($kelas, 'masuk', Carbon::parse('2026-07-13'));

        return $s->fresh();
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
        foreach (['companies', 'users', 'students', 'guardians', 'student_attendances', 'staff_attendances', 'student_leave_requests', 'staff_leave_requests'] as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s3-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S3',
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
            'email'      => 'uji-s3-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s3',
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
