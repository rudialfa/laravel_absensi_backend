<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentClassHistory;
use App\Models\User;
use App\Services\School\GuardianActivationService;
use App\Services\School\RfidCardService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S1: uji fondasi modul sekolah.
 *
 *   php artisan school:test-s1        (target: "Gagal: 0")
 *   php artisan school:test-s1 -v     (tampilkan juga pesan penolakan tiap uji)
 *
 * Semua data uji (2 lembaga sekolah, 1 lembaga company, akun, siswa, kartu, wali)
 * dibuat di dalam SATU transaksi database lalu DIBATALKAN di akhir,
 * sehingga database tidak berubah sama sekali.
 */
class SchoolTestS1 extends Command
{
    protected $signature = 'school:test-s1';

    protected $description = 'Tahap S1: uji fondasi modul sekolah (data uji otomatis dibatalkan)';

    /** Tabel S1 beserta kolom penting yang wajib ada. */
    private const TABEL = [
        'school_units'            => ['company_id', 'name', 'jenjang', 'is_boarding', 'timezone', 'school_days', 'check_in_time', 'late_after', 'check_out_time', 'auto_absent_at', 'tap_cooldown_seconds', 'staff_check_in_time', 'notify_guardian_check_in'],
        'academic_years'          => ['company_id', 'name', 'start_date', 'end_date', 'is_active'],
        'semesters'               => ['company_id', 'academic_year_id', 'number', 'name', 'is_active'],
        'school_staff'            => ['company_id', 'user_id', 'school_unit_id', 'nip', 'position', 'is_active'],
        'school_classes'          => ['company_id', 'school_unit_id', 'academic_year_id', 'name', 'grade_level', 'homeroom_user_id'],
        'students'                => ['company_id', 'school_unit_id', 'current_class_id', 'nis', 'nisn', 'name', 'gender', 'is_boarding', 'status', 'deleted_at'],
        'student_class_histories' => ['company_id', 'student_id', 'school_class_id', 'academic_year_id', 'started_at', 'ended_at', 'reason'],
        'guardians'               => ['company_id', 'user_id', 'name', 'phone', 'activation_code_hash', 'activation_code_expires_at', 'activated_at'],
        'guardian_student'        => ['company_id', 'guardian_id', 'student_id', 'relationship', 'is_primary', 'receive_notifications'],
        'rfid_cards'              => ['company_id', 'uid', 'active_uid', 'cardable_type', 'cardable_id', 'status', 'deactivated_reason'],
    ];

    private int $lulus = 0;
    private int $gagal = 0;

    public function handle(): int
    {
        $this->info('=== Uji tahap S1: fondasi modul sekolah ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur tabel --</comment>');
        if (!$this->cekTabel()) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();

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
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji (semua data uji dibatalkan)', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    // =================================================================
    // SKENARIO
    // =================================================================
    private function skenario(): void
    {
        $a  = $this->buatLembaga('UJI S1 Sekolah A', 'school');
        $b  = $this->buatLembaga('UJI S1 Sekolah B', 'school');
        $co = $this->buatLembaga('UJI S1 Perusahaan', 'company');

        // -- 1. Unit & isi otomatis -------------------------------------
        $this->newLine();
        $this->line('<comment>-- 1. Unit sekolah & lembaga aktif --</comment>');
        SchoolContext::set($a);

        $unitA = SchoolUnit::create(['name' => 'SD Uji', 'jenjang' => 'sd', 'school_days' => '5,1,2,3,4,4,9']);
        $this->cek((int) $unitA->company_id === $a, '1.1 company_id terisi otomatis dari lembaga aktif');

        $unitA->refresh();
        $this->cek($unitA->school_days === '1,2,3,4,5' && $unitA->check_in_time === '07:00:00' && $unitA->tap_cooldown_seconds === 60,
            '1.2 Hari sekolah dirapikan, jam & pengaturan default terisi', "school_days={$unitA->school_days}, check_in={$unitA->check_in_time}");
        $this->cek($unitA->isSchoolDay(Carbon::parse('2026-12-14')) && !$unitA->isSchoolDay(Carbon::parse('2026-12-13')),
            '1.3 Senin = hari sekolah, Minggu = libur');

        $this->harusGagal(fn () => SchoolUnit::create(['name' => 'X', 'jenjang' => 'kuliah']), 'Jenjang',
            '1.4 Jenjang yang tidak dikenal ditolak');
        $this->harusGagal(fn () => SchoolContext::run($co, fn () => SchoolUnit::create(['name' => 'X', 'jenjang' => 'sd'])), 'bertipe school',
            '1.5 Unit sekolah tidak bisa dibuat di lembaga company');
        $this->harusGagal(fn () => SchoolContext::run(null, fn () => SchoolUnit::create(['name' => 'X', 'jenjang' => 'sd'])), 'company_id wajib',
            '1.6 Tanpa lembaga aktif dan tanpa company_id, data ditolak');

        // -- 2. Tahun ajaran & semester ---------------------------------
        $this->newLine();
        $this->line('<comment>-- 2. Tahun ajaran & semester --</comment>');
        $ta1 = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30']);
        $ta2 = AcademicYear::create(['name' => '2027/2028', 'start_date' => '2027-07-12', 'end_date' => '2028-06-30']);
        $ta1->activate();
        $ta2->activate();
        $this->cek(AcademicYear::active()->count() === 1 && AcademicYear::active()->value('id') === $ta2->id,
            '2.1 Hanya satu tahun ajaran aktif per lembaga');
        $ta1->activate();

        $this->harusGagal(fn () => AcademicYear::create(['name' => 'Salah', 'start_date' => '2027-01-01', 'end_date' => '2026-01-01']), 'harus sesudah',
            '2.2 Tanggal selesai sebelum tanggal mulai ditolak');

        $sem1 = Semester::create(['academic_year_id' => $ta1->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-19']);
        $sem2 = Semester::create(['academic_year_id' => $ta1->id, 'number' => 2, 'name' => 'Genap', 'start_date' => '2027-01-04', 'end_date' => '2027-06-30']);
        $sem1->activate();
        $sem2->activate();
        $this->cek(Semester::where('is_active', true)->pluck('id')->all() === [$sem2->id], '2.3 Hanya satu semester aktif per lembaga');
        $this->harusGagal(fn () => Semester::create(['academic_year_id' => $ta1->id, 'number' => 3, 'name' => 'X', 'start_date' => '2027-01-01', 'end_date' => '2027-02-01']), 'Nomor semester',
            '2.4 Semester selain 1 dan 2 ditolak');

        // -- 3. Pegawai, kelas & siswa ----------------------------------
        $this->newLine();
        $this->line('<comment>-- 3. Pegawai, kelas & siswa --</comment>');
        $guru = $this->buatUser($a, 'guru', 'Guru Uji');
        $hr   = $this->buatUser($co, 'hr', 'HR Perusahaan Uji');

        $staf = SchoolStaff::create(['user_id' => $guru->id, 'school_unit_id' => $unitA->id, 'nip' => '1987001', 'position' => 'Wali Kelas 7A']);
        $this->cek((int) $staf->company_id === $a, '3.1 Data kepegawaian guru tersimpan');
        $this->harusGagal(fn () => SchoolStaff::create(['user_id' => $hr->id]), 'bukan milik lembaga',
            '3.2 Akun dari lembaga lain tidak bisa jadi pegawai sekolah ini');

        $kelas7A = SchoolClass::create(['school_unit_id' => $unitA->id, 'academic_year_id' => $ta1->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru->id]);
        $kelas7B = SchoolClass::create(['school_unit_id' => $unitA->id, 'academic_year_id' => $ta1->id, 'name' => '7B', 'grade_level' => 7]);
        $this->cek($kelas7A->homeroomTeacher->id === $guru->id, '3.3 Kelas 7A dibuat dengan wali kelas');
        $this->harusGagal(fn () => SchoolClass::create(['school_unit_id' => $unitA->id, 'academic_year_id' => $ta1->id, 'name' => '7A', 'grade_level' => 7]), 'Duplicate entry',
            '3.4 Nama kelas kembar di unit & tahun ajaran yang sama ditolak');

        $siswa  = Student::create(['school_unit_id' => $unitA->id, 'nis' => ' S1-001 ', 'name' => 'Siswa Uji Satu', 'gender' => 'L']);
        $siswa2 = Student::create(['school_unit_id' => $unitA->id, 'nis' => 'S1-002', 'name' => 'Siswa Uji Dua', 'gender' => 'P']);
        $siswa->refresh();
        $this->cek($siswa->nis === 'S1-001' && $siswa->status === 'aktif', '3.5 Siswa tersimpan, NIS dirapikan, status default "aktif"');
        $this->harusGagal(fn () => Student::create(['school_unit_id' => $unitA->id, 'nis' => 'S1-001', 'name' => 'Kembar', 'gender' => 'L']), 'Duplicate entry',
            '3.6 NIS kembar di sekolah yang sama ditolak');
        $this->harusGagal(fn () => Student::create(['school_unit_id' => $unitA->id, 'nis' => 'S1-009', 'name' => 'X', 'gender' => 'X']), 'Jenis kelamin',
            '3.7 Jenis kelamin selain L/P ditolak');

        // -- 4. Pemisahan data antar sekolah ----------------------------
        $this->newLine();
        $this->line('<comment>-- 4. Pemisahan data antar sekolah --</comment>');
        SchoolContext::set($b);
        $unitB  = SchoolUnit::create(['name' => 'SMP Uji', 'jenjang' => 'smp']);
        $taB    = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30']);
        $siswaB = Student::create(['school_unit_id' => $unitB->id, 'nis' => 'S1-001', 'name' => 'Siswa Sekolah B', 'gender' => 'P']);
        $this->cek((int) $siswaB->company_id === $b, '4.1 NIS dan nama tahun ajaran yang sama boleh dipakai di sekolah lain');
        $this->cek(Student::count() === 1 && Student::find($siswa->id) === null, '4.2 Saat sekolah B aktif, siswa sekolah A tidak terlihat');
        $this->harusGagal(fn () => SchoolClass::create(['school_unit_id' => $unitA->id, 'academic_year_id' => $taB->id, 'name' => 'X', 'grade_level' => 7]), 'bukan milik lembaga',
            '4.3 Kelas sekolah B tidak bisa memakai unit milik sekolah A');
        $this->harusGagal(fn () => SchoolClass::create(['school_unit_id' => $unitB->id, 'academic_year_id' => $taB->id, 'name' => 'X', 'grade_level' => 7, 'homeroom_user_id' => $guru->id]), 'bukan milik lembaga',
            '4.4 Wali kelas harus pegawai sekolah yang sama');
        $this->harusGagal(fn () => (new Student())->forceFill(['company_id' => $a, 'school_unit_id' => $unitA->id, 'nis' => 'S1-777', 'name' => 'X', 'gender' => 'L'])->save(), 'berbeda dengan lembaga',
            '4.5 Saat sekolah B aktif, tidak bisa menulis data ke sekolah A');

        SchoolContext::clear();
        $this->cek(Student::whereIn('id', [$siswa->id, $siswaB->id])->count() === 2, '4.6 Tanpa lembaga aktif (artisan/wali), data tidak difilter');
        $this->harusGagal(function () use ($siswa, $b) {
            $s = Student::find($siswa->id);
            $s->company_id = $b;
            $s->save();
        }, 'tidak boleh diubah', '4.7 company_id siswa tidak bisa dipindah ke lembaga lain');

        // -- 5. Riwayat kelas -------------------------------------------
        $this->newLine();
        $this->line('<comment>-- 5. Kelas & riwayat kelas --</comment>');
        SchoolContext::set($a);
        $siswa->assignToClass($kelas7A, 'masuk', Carbon::parse('2026-07-13'));
        $siswa->assignToClass($kelas7B, 'pindah_kelas', Carbon::parse('2026-09-01'));
        $siswa->refresh();
        $riwayat = StudentClassHistory::where('student_id', $siswa->id)->orderBy('id')->get();
        $this->cek(
            $siswa->current_class_id === $kelas7B->id
            && $riwayat->count() === 2
            && $riwayat[0]->ended_at?->toDateString() === '2026-09-01'
            && $riwayat[1]->ended_at === null,
            '5.1 Pindah kelas: riwayat 7A ditutup 2026-09-01, kelas sekarang 7B'
        );
        $this->cek($kelas7B->students()->count() === 1 && $kelas7A->students()->count() === 0, '5.2 Daftar siswa per kelas mengikuti kelas sekarang');
        $siswa2->assignToClass($kelas7A);
        $this->harusGagal(fn () => $siswaB->assignToClass($kelas7A), 'bukan milik lembaga',
            '5.3 Siswa sekolah B tidak bisa dimasukkan ke kelas sekolah A');

        // -- 6. Kartu RFID ----------------------------------------------
        $this->newLine();
        $this->line('<comment>-- 6. Kartu RFID --</comment>');
        $rfid = app(RfidCardService::class);

        $k1 = $rfid->assign($siswa, ' 04:a1:b2:c3 ', $guru->id);
        $this->cek($k1->uid === '04A1B2C3' && $k1->active_uid === '04A1B2C3', '6.1 UID kartu dirapikan jadi HEX huruf besar ("04A1B2C3")');
        $this->harusGagal(fn () => $rfid->assign($siswa2, '04-a1-b2-c3'), 'masih aktif dipakai',
            '6.2 Kartu yang masih aktif tidak bisa dipasang ke siswa lain');
        $this->cek($rfid->assign($siswa, '04A1B2C3')->id === $k1->id, '6.3 Memasang ulang kartu yang sama ke siswa yang sama tidak membuat duplikat');

        $k2 = $rfid->assign($siswa, 'DEADBEEF');
        $k1->refresh();
        $this->cek($k1->active_uid === null && $k1->deactivated_reason === 'diganti' && $siswa->activeCard()->value('id') === $k2->id,
            '6.4 Ganti kartu: kartu lama otomatis nonaktif, riwayatnya tetap ada');

        $k3 = $rfid->assign($siswa2, '04A1B2C3');
        $this->cek($k3->active_uid === '04A1B2C3' && $k3->id !== $k1->id, '6.5 Kartu yang sudah nonaktif bisa dipakai siswa lain');

        $kg = $rfid->assign($guru, 'CAFE0001');
        $this->cek($kg->cardable_type === User::class, '6.6 Kartu pegawai (guru) bisa dipasang');
        $this->cek($rfid->findActive($a, 'cafe0001')?->cardable?->id === $guru->id, '6.7 Cari kartu aktif dari UID hasil tap (huruf kecil tetap cocok)');
        $this->cek($rfid->findActive($b, 'CAFE0001') === null, '6.8 Kartu sekolah A tidak dikenali di sekolah B');

        $kB = SchoolContext::run($b, fn () => $rfid->assign($siswaB, '04A1B2C3'));
        $this->cek($kB->active_uid === '04A1B2C3' && (int) $kB->company_id === $b, '6.9 UID yang sama boleh aktif di sekolah lain');

        $this->harusGagal(fn () => $rfid->assign($hr, 'AAAA1111'), 'Kartu pegawai hanya',
            '6.10 Akun non-sekolah (HR perusahaan) tidak bisa diberi kartu');
        $this->harusGagal(fn () => $rfid->assign($siswa, 'XYZ'), 'tidak valid',
            '6.11 UID yang bukan HEX / terlalu pendek ditolak');

        $siswa2->markLeft('lulus', Carbon::parse('2027-06-30'));
        $siswa2->refresh();
        $this->cek($siswa2->status === 'lulus' && $siswa2->current_class_id === null && $siswa2->left_at?->toDateString() === '2027-06-30'
            && $rfid->findActive($a, '04A1B2C3') === null,
            '6.12 Siswa lulus: kelas ditutup dan kartunya otomatis nonaktif');
        $this->harusGagal(fn () => $rfid->assign($siswa2, 'BBBB2222'), 'siswa aktif',
            '6.13 Siswa yang sudah lulus tidak bisa diberi kartu baru');

        // -- 7. Wali murid & aktivasi -----------------------------------
        $this->newLine();
        $this->line('<comment>-- 7. Wali murid & akun wali global --</comment>');
        $aktivasi = app(GuardianActivationService::class);

        $waliA = Guardian::create(['name' => 'Bapak Uji', 'phone' => '0812-0000-1111']);
        $this->cek($waliA->phone === '6281200001111', '7.1 Nomor HP wali dirapikan ke format 62...');
        $waliA->linkStudent($siswa, 'ayah', true);
        $this->cek($siswa->guardians()->wherePivot('is_primary', true)->count() === 1, '7.2 Wali terhubung ke siswa sebagai kontak utama');

        $this->harusGagal(fn () => Guardian::create(['name' => 'X', 'phone' => '+62 812 0000 1111']), 'Duplicate entry',
            '7.3 Nomor HP wali kembar di sekolah yang sama ditolak');
        $this->harusGagal(fn () => $waliA->linkStudent($siswaB), 'sekolah yang sama',
            '7.4 Wali sekolah A tidak bisa dihubungkan ke siswa sekolah B');
        $this->harusGagal(fn () => Guardian::create(['name' => 'X', 'phone' => '12345']), 'tidak valid',
            '7.5 Nomor HP yang tidak valid ditolak');

        $kodeA = $aktivasi->issueCode($waliA);
        $this->cek(strlen($kodeA) === 8 && $waliA->fresh()->activation_code_hash !== $kodeA && Hash::check($kodeA, $waliA->fresh()->activation_code_hash),
            '7.6 Kode aktivasi 8 karakter; database hanya menyimpan hash-nya');

        $this->harusGagal(fn () => $aktivasi->activate('081200001111', 'SALAH123'), 'kode aktivasi salah',
            '7.7 Kode aktivasi yang salah ditolak');

        SchoolContext::clear(); // aplikasi wali tidak punya lembaga aktif
        $kodeDiketik = strtolower(substr($kodeA, 0, 4)) . '-' . substr($kodeA, 4);
        $akun = $aktivasi->activate('0812 0000 1111', $kodeDiketik, 'rahasia123');
        $this->cek($akun->role === 'wali' && $akun->company_id === null && $akun->phone === '6281200001111',
            '7.8 Aktivasi membuat akun wali GLOBAL (role wali, tanpa lembaga)');
        $this->cek(Hash::check('rahasia123', $akun->password) && $akun->password !== 'rahasia123', '7.9 Password wali tersimpan dalam bentuk hash');
        $this->cek(Guardian::find($waliA->id)->user_id === $akun->id && Guardian::find($waliA->id)->activation_code_hash === null,
            '7.10 Data wali sekolah A terhubung ke akun, kode dihapus');
        $this->harusGagal(fn () => $aktivasi->activate('081200001111', $kodeA), 'kode aktivasi salah',
            '7.11 Kode aktivasi hanya bisa dipakai sekali');

        SchoolContext::set($a);
        $kodeKedaluwarsa = $aktivasi->issueCode($waliA);
        $waliA->forceFill(['activation_code_expires_at' => now()->subMinute()])->save();
        $this->harusGagal(fn () => $aktivasi->activate('081200001111', $kodeKedaluwarsa), 'kedaluwarsa',
            '7.12 Kode yang sudah kedaluwarsa ditolak');

        SchoolContext::set($b);
        $waliB = Guardian::create(['name' => 'Bapak Uji (di sekolah B)', 'phone' => '+62 812-0000-1111']);
        $waliB->linkStudent($siswaB, 'ayah', true);
        $kodeB = $aktivasi->issueCode($waliB);

        SchoolContext::clear();
        $akun2 = $aktivasi->activate('6281200001111', $kodeB, 'password-lain');
        $this->cek($akun2->id === $akun->id, '7.13 Anak di sekolah kedua: akun wali tetap SATU');
        $this->cek(Hash::check('rahasia123', $akun2->fresh()->password), '7.14 Password wali tidak tertimpa saat aktivasi sekolah kedua');

        $anak = Student::forGuardianUser($akun->id)->orderBy('id')->pluck('id')->all();
        $this->cek($anak === [$siswa->id, $siswaB->id], '7.15 Akun wali melihat anaknya di KEDUA sekolah');

        SchoolContext::set($a);
        $this->cek(Guardian::count() === 1 && Guardian::find($waliB->id) === null, '7.16 Admin sekolah A tidak bisa melihat data wali milik sekolah B');
        $this->harusGagal(fn () => $waliA->forceFill(['user_id' => $guru->id])->save(), 'akun wali global',
            '7.17 Data wali hanya bisa terhubung ke akun wali global, bukan akun guru');

        // -- 8. Hapus siswa (soft delete) -------------------------------
        $this->newLine();
        $this->line('<comment>-- 8. Lain-lain --</comment>');
        $siswa2->delete();
        $this->cek(Student::find($siswa2->id) === null && Student::withTrashed()->find($siswa2->id) !== null,
            '8.1 Hapus siswa = soft delete (data dan riwayat absensinya nanti tetap aman)');
        $this->cek(RfidCard::where('cardable_id', $siswa->id)->where('cardable_type', Student::class)->count() === 2,
            '8.2 Riwayat semua kartu siswa tersimpan (1 aktif + 1 lama)');
    }

    // =================================================================
    // Pembantu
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
        foreach (array_merge(['companies', 'users', 'audit_logs'], array_keys(self::TABEL)) as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function buatLembaga(string $nama, string $jenis): int
    {
        return (int) DB::table('companies')->insertGetId([
            'name'       => $nama,
            'email'      => 'uji-s1-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S1',
            'latitude'   => '-7.0',
            'longitude'  => '110.0',
            'radius_km'  => '0.1',
            'time_in'    => '07:00',
            'time_out'   => '15:00',
            'timezone'   => 'Asia/Jakarta',
            'type'       => $jenis,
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
            'email'      => 'uji-s1-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s1',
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
            if ($cocok && $this->output->isVerbose()) {
                $this->line('           <fg=gray>alasan: ' . mb_substr($e->getMessage(), 0, 140) . '</>');
            }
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
