<?php

namespace App\Console\Commands;

use App\Models\School\AcademicYear;
use App\Models\School\AuditLog;
use App\Models\School\Guardian;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\AuditService;
use App\Services\School\DeviceService;
use App\Services\School\GuardianActivationService;
use App\Services\School\RfidCardService;
use App\Services\School\StudentImportService;
use App\Services\School\TapProcessor;
use App\Support\School\AuditContext;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S7b: uji biodata standar Dapodik (siswa & pegawai), impor kolom Dapodik, dan audit log.
 *
 *   php artisan school:test-s7b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file uji sementara dihapus.
 */
class SchoolTestS7b extends Command
{
    protected $signature = 'school:test-s7b';

    protected $description = 'Tahap S7b: uji biodata Dapodik, impor, dan audit log (data uji otomatis dibatalkan)';

    private const TZ = 'Asia/Jakarta';

    private const TABEL = [
        'students'     => ['nik', 'kk_number', 'religion', 'citizenship', 'child_order', 'father_name', 'mother_name', 'living_with', 'rt', 'rw', 'village', 'district', 'regency', 'province', 'postal_code'],
        'school_staff' => ['nik', 'nuptk', 'gender', 'birth_place', 'birth_date', 'religion', 'education_level'],
        'school_audit_logs'   => ['company_id', 'auditable_type', 'auditable_id', 'event', 'old_values', 'new_values', 'related_type', 'related_id', 'user_id', 'source', 'ip', 'url', 'created_at'],
    ];

    private const HITUNG = ['companies', 'users', 'students', 'school_staff', 'guardians', 'rfid_cards', 'student_attendances', 'school_audit_logs', 'device_taps'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S7b: biodata Dapodik, impor, audit log ===');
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
            Carbon::setTestNow();
            foreach ($this->fileUji as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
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
        Carbon::setTestNow(Carbon::parse('2026-12-14 06:00', self::TZ));
        $audit = app(AuditService::class);

        $a = $this->buatLembaga('UJI S7b Sekolah A');
        $b = $this->buatLembaga('UJI S7b Sekolah B');
        SchoolContext::set($a);
        $unit = SchoolUnit::create(['name' => 'SMP Uji S7b', 'jenjang' => 'smp', 'timezone' => self::TZ]);
        $tahun = AcademicYear::create(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => true]);
        $k7a = SchoolClass::create(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7]);
        $admin = $this->buatUser($a, 'admin', 'Admin Uji S7b');
        $guru1 = $this->buatUser($a, 'guru', 'Guru Satu');
        $guru2 = $this->buatUser($a, 'guru', 'Guru Dua');
        $guru3 = $this->buatUser($a, 'guru', 'Guru Tiga');

        // ---------- 1. Biodata siswa ----------
        $this->line('<comment>-- 1. Biodata siswa --</comment>');
        $ahmad = Student::create([
            'school_unit_id' => $unit->id, 'nis' => 'S7B-001', 'name' => 'Ahmad', 'gender' => 'L',
            'nik' => '3374 0101-0101.0001', 'kk_number' => '3374010101010099', 'religion' => 'ISLAM', 'child_order' => '2',
            'living_with' => 'Bersama orang tua', 'rt' => '5', 'rw' => '12', 'postal_code' => '50123', 'father_name' => '  Budi   Santoso ',
        ])->fresh();
        $this->cek($ahmad->nik === '3374010101010001' && $ahmad->religion === 'islam' && $ahmad->citizenship === 'WNI' && $ahmad->child_order === 2
            && $ahmad->living_with === 'orang_tua' && $ahmad->rt === '005' && $ahmad->rw === '012' && $ahmad->father_name === 'Budi Santoso',
            '1.1 Biodata dirapikan: NIK tanpa spasi/titik, agama huruf kecil, WNI bawaan, RT/RW 3 digit, jenis tinggal baku',
            json_encode($ahmad->only(['nik', 'religion', 'citizenship', 'child_order', 'living_with', 'rt', 'rw', 'father_name'])));
        $baru = fn (array $isi) => Student::create($isi + ['school_unit_id' => $unit->id, 'nis' => 'S7B-' . Str::random(5), 'name' => 'X', 'gender' => 'L']);
        $this->harusGagal(fn () => $baru(['nik' => '337401010101000']), 'NIK harus 16 digit', '1.2 NIK selain 16 digit ditolak');
        $this->harusGagal(fn () => $baru(['nik' => '3.37401010101E+15']), 'Teks', '1.3 NIK yang terbaca sebagai angka Excel (3.37E+15) ditolak dengan petunjuk');
        $this->harusGagal(fn () => $baru(['nik' => '3374010101010001']), 'sudah dipakai', '1.4 NIK kembar di sekolah yang sama ditolak');
        $diB = SchoolContext::run($b, function () {
            $u = SchoolUnit::create(['name' => 'SMP B', 'jenjang' => 'smp', 'timezone' => self::TZ]);

            return Student::create(['school_unit_id' => $u->id, 'nis' => 'B-001', 'name' => 'Ahmad di B', 'gender' => 'L', 'nik' => '3374010101010001']);
        });
        $this->cek($diB->exists && $diB->nik === '3374010101010001', '1.5 NIK yang sama boleh ada di sekolah lain (data tiap sekolah terpisah)');
        $kristen = $baru(['religion' => 'Kristen Protestan'])->fresh();
        $this->cek($kristen->religion === 'kristen', '1.6 Agama "Kristen Protestan" dibakukan jadi kristen', (string) $kristen->religion);
        $this->harusGagal(fn () => $baru(['religion' => 'Animisme X']), 'Agama', '1.7 Agama yang tidak dikenal ditolak');
        $this->harusGagal(fn () => $baru(['postal_code' => '123']), 'Kode pos', '1.8 Kode pos selain 5 digit ditolak');
        $sebagian = Student::select(['id', 'company_id', 'school_unit_id', 'nis', 'name', 'gender', 'status'])->find($ahmad->id);
        $sebagian->name = 'Ahmad F';
        $sebagian->save();
        $this->cek($ahmad->fresh()->nik === '3374010101010001' && $ahmad->fresh()->rt === '005', '1.9 Menyimpan siswa yang dimuat sebagian kolom tidak menghapus biodata');

        // ---------- 2. Biodata pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 2. Biodata pegawai --</comment>');
        $s1 = SchoolStaff::create(['user_id' => $guru1->id, 'school_unit_id' => $unit->id, 'nik' => '3374015505900002', 'nuptk' => '1234 5678 9012 3456',
            'gender' => 'perempuan', 'education_level' => 'S1', 'religion' => 'Islam', 'birth_place' => 'Semarang', 'birth_date' => '1990-05-15'])->fresh();
        $this->cek($s1->nuptk === '1234567890123456' && $s1->gender === 'P' && $s1->education_level === 's1' && $s1->religion === 'islam' && $s1->birth_date?->toDateString() === '1990-05-15',
            '2.1 Biodata pegawai dirapikan (NUPTK, jenis kelamin, pendidikan S1 -> s1)', json_encode($s1->only(['nuptk', 'gender', 'education_level', 'religion'])));
        $this->harusGagal(fn () => SchoolStaff::create(['user_id' => $guru2->id, 'nuptk' => '12345']), 'NUPTK', '2.2 NUPTK selain 16 digit ditolak');
        $this->harusGagal(fn () => SchoolStaff::create(['user_id' => $guru2->id, 'nuptk' => '1234567890123456']), 'sudah dipakai', '2.3 NUPTK kembar ditolak');
        $s3 = SchoolStaff::create(['user_id' => $guru3->id, 'education_level' => 'D-III'])->fresh();
        $this->cek($s3->education_level === 'd3', '2.4 Pendidikan "D-III" dibakukan jadi d3', (string) $s3->education_level);

        // ---------- 3. Audit log ----------
        $this->newLine();
        $this->line('<comment>-- 3. Audit log --</comment>');
        $logSiswa = fn () => AuditLog::where('auditable_type', $ahmad->getMorphClass())->where('auditable_id', $ahmad->id)->orderBy('id')->get();
        $dibuat = $logSiswa()->firstWhere('event', 'created');
        $this->cek($dibuat && $dibuat->source === 'artisan' && $dibuat->user_id === null && ($dibuat->new_values['nik'] ?? '') === '3374********0001'
            && ($dibuat->new_values['kk_number'] ?? '') === '3374********0099' && (int) $dibuat->related_id === $ahmad->id && (int) $dibuat->company_id === $a,
            '3.1 Siswa baru tercatat (sumber artisan); NIK & No KK disamarkan di log', json_encode($dibuat?->new_values));

        AuditContext::run('web', $admin->id, function () use ($ahmad) {
            $s = Student::find($ahmad->id);
            $s->name = 'Ahmad Fauzi';
            $s->save();
        });
        $ubah = $logSiswa()->last();
        $this->cek($ubah->event === 'updated' && array_keys($ubah->new_values) === ['name'] && $ubah->old_values === ['name' => 'Ahmad F']
            && (int) $ubah->user_id === $admin->id && $ubah->source === 'web',
            '3.2 Perubahan nama tercatat: hanya kolom yang berubah, nilai lama & baru, pelaku admin, sumber web', json_encode([$ubah->old_values, $ubah->new_values]));
        $jumlah = $logSiswa()->count();
        Student::find($ahmad->id)->save();
        $this->cek($logSiswa()->count() === $jumlah, '3.3 Simpan tanpa perubahan tidak membuat catatan');

        $absen = app(AttendanceService::class);
        $absen->setStudentStatus($ahmad, '2026-12-14', 'alpa');
        $absen->setStudentStatus($ahmad->fresh(), '2026-12-14', 'izin', 'Surat menyusul', $admin);
        $baris = StudentAttendance::where('student_id', $ahmad->id)->where('date', '2026-12-14')->first();
        $logAbsen = AuditLog::where('auditable_type', $baris->getMorphClass())->where('auditable_id', $baris->id)->orderBy('id')->get();
        $this->cek($logAbsen->count() === 2 && $logAbsen[1]->old_values['status'] === 'alpa' && $logAbsen[1]->new_values['status'] === 'izin' && (int) $logAbsen[1]->related_id === $ahmad->id,
            '3.4 Absensi: alpa -> izin tercatat beserta nilai lamanya, dikaitkan ke siswa', json_encode($logAbsen->pluck('new_values')));

        app(RfidCardService::class)->assign($ahmad, 'C7B00001');
        [$gerbang] = app(DeviceService::class)->create(['name' => 'Gerbang S7b', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 06:50', self::TZ));
        $h = app(TapProcessor::class)->process($gerbang, 'C7B00001')['body'];
        $tap = StudentAttendance::where('student_id', $ahmad->id)->where('date', '2026-12-15')->first();
        $this->cek($h['code'] === 'OK_MASUK' && $tap && AuditLog::where('auditable_type', $tap->getMorphClass())->where('auditable_id', $tap->id)->where('event', 'created')->exists(),
            '3.5 Absensi dari tap kartu ikut tercatat', $h['code']);

        $kartu = RfidCard::where('active_uid', 'C7B00001')->first();
        $kartu->deactivate('hilang', 'uji');
        $logKartu = AuditLog::where('auditable_type', $kartu->getMorphClass())->where('auditable_id', $kartu->id)->orderBy('id')->get();
        $this->cek($logKartu->pluck('event')->all() === ['created', 'updated'] && (int) $logKartu[0]->related_id === $ahmad->id, '3.6 Kartu dipasang & dinonaktifkan tercatat, dikaitkan ke pemiliknya', json_encode($logKartu->pluck('event')));

        Student::find($ahmad->id)->delete();
        Student::withTrashed()->find($ahmad->id)->restore();
        $peristiwa = $logSiswa()->pluck('event')->all();
        $this->cek(array_slice($peristiwa, -2) === ['deleted', 'restored'], '3.7 Hapus (soft delete) & pulihkan siswa tercatat', json_encode($peristiwa));

        $wali = Guardian::create(['name' => 'Wali Ahmad', 'phone' => '081377770001']);
        app(GuardianActivationService::class)->issueCode($wali);
        $logWali = AuditLog::where('auditable_type', $wali->getMorphClass())->where('auditable_id', $wali->id)->get();
        $bocor = $logWali->contains(fn ($l) => array_key_exists('activation_code_hash', ($l->new_values ?? []) + ($l->old_values ?? [])));
        $this->cek($logWali->isNotEmpty() && !$bocor, '3.8 Hash kode aktivasi wali tidak pernah masuk log');

        $riwayat = $audit->riwayatOrang($ahmad, $a);
        $jenis = $riwayat->map(fn ($l) => class_basename($l->auditable_type))->unique()->sort()->values()->all();
        $this->cek($jenis === ['RfidCard', 'Student', 'StudentAttendance'] && $riwayat->first()->id > $riwayat->last()->id,
            '3.9 Riwayat satu siswa: data siswa, absensi, dan kartunya (terbaru di atas)', json_encode($jenis));

        $lembagaDiB = SchoolContext::run($b, fn () => AuditLog::query()->distinct()->pluck('company_id')->map(fn ($v) => (int) $v)->all());
        $this->cek($lembagaDiB === [$b], '3.10 Sekolah B hanya melihat catatan miliknya', json_encode($lembagaDiB));

        $sebelumMati = $logSiswa()->count();
        AuditContext::tanpaAudit(function () use ($ahmad) {
            $s = Student::find($ahmad->id);
            $s->name = 'Ahmad Tanpa Log';
            $s->save();
        });
        $this->cek($logSiswa()->count() === $sebelumMati, '3.11 Audit bisa dimatikan sementara untuk proses khusus');

        $kode = Artisan::call('school:audit', ['jenis' => 'siswa', 'kunci' => 'S7B-001', '--company' => (string) $a]);
        $keluaran = Artisan::output();
        $this->cek($kode === 0 && str_contains($keluaran, 'Ahmad Fauzi') && str_contains($keluaran, 'web') && str_contains($keluaran, 'Admin Uji S7b'),
            '3.12 Perintah school:audit menampilkan riwayat (nilai lama -> baru, pelaku, sumber)', mb_substr($keluaran, 0, 200));

        DB::table('school_audit_logs')->insert(['company_id' => $a, 'auditable_type' => 'uji', 'auditable_id' => 1, 'event' => 'updated', 'source' => 'artisan', 'created_at' => now()->subDays(800)]);
        $dihapus = $audit->prune(730);
        $this->cek($dihapus >= 1 && !DB::table('school_audit_logs')->where('auditable_type', 'uji')->exists() && $logSiswa()->count() === $sebelumMati,
            '3.13 Pembersihan log lama (> 730 hari) tidak menyentuh log baru', "dihapus={$dihapus}");

        // ---------- 4. Impor kolom Dapodik ----------
        $this->newLine();
        $this->line('<comment>-- 4. Impor kolom Dapodik --</comment>');
        $impor = app(StudentImportService::class);
        $judul = "No;Nama;NIPD;JK;NISN;Tempat Lahir;Tanggal Lahir;NIK;Agama;Alamat;RT;RW;Kelurahan;Kecamatan;Kode Pos;Jenis Tinggal;No KK;Anak ke-berapa;Rombel Saat Ini;Nama Ayah;Nama Ibu\r\n";
        file_put_contents($this->temp('dapodik.csv'), "Daftar Peserta Didik;;;\r\nSMP Uji S7b;;;\r\n;;;\r\n" . $judul
            . "1;Siti Aminah;S7B-101;P;0099887766;Kudus;2014-02-01;3319014102140002;Islam;Jl. Mawar;2;4;Purwosari;Kota;59316;Bersama orang tua;3319010101100007;1;7A;Hasan;Fatimah\r\n"
            . "2;Umar Faruq;S7B-102;L;;;;;Katholik;;;;;;;Asrama;;3;7A;;\r\n");
        $h = $impor->import($a, $this->temp('dapodik.csv'), true, ['tanggal' => '2026-07-13']);
        $siti = Student::where('nis', 'S7B-101')->first();
        $umar = Student::where('nis', 'S7B-102')->first();
        $this->cek($h['baru'] === 2 && !$h['errors'] && $siti?->nik === '3319014102140002' && $siti->kk_number === '3319010101100007' && $siti->rt === '002'
            && $siti->living_with === 'orang_tua' && $siti->mother_name === 'Fatimah' && $siti->father_name === 'Hasan' && $siti->village === 'Purwosari'
            && (int) $siti->current_class_id === $k7a->id && $umar?->religion === 'katolik' && $umar->living_with === 'asrama' && $umar->child_order === 3,
            '4.1 File berformat Dapodik (baris judul laporan dilewati, NIPD, Rombel Saat Ini, Anak ke-berapa) terimpor lengkap', json_encode($h['errors']));
        $this->cek(AuditLog::where('auditable_type', $siti->getMorphClass())->where('auditable_id', $siti->id)->where('event', 'created')->value('source') === 'artisan',
            '4.2 Siswa hasil impor tercatat di audit log');

        file_put_contents($this->temp('salah.csv'), $judul
            . "1;Ali;S7B-103;L;;;;12345;Islam;;1234;;;;ABCDE;;;;7A;;\r\n"
            . "2;Zaid;S7B-104;L;;;;3319014102140099;Islam;;;;;;;;;;7A;;\r\n"
            . "3;Bilal;S7B-105;L;;;;3319014102140099;Islam;;;;;;;;;;7A;;\r\n"
            . "4;Hamzah;S7B-106;L;;;;3374010101010001;Islam;;;;;;;;;;7A;;\r\n");
        $jumlahSiswa = Student::count();
        $h = $impor->import($a, $this->temp('salah.csv'), true);
        $semua = implode(' | ', $h['errors']);
        $this->cek(!$h['disimpan'] && Student::count() === $jumlahSiswa && str_contains($semua, 'NIK harus 16 digit') && str_contains($semua, 'RT harus')
            && str_contains($semua, 'Kode pos') && str_contains($semua, 'dipakai dua kali') && str_contains($semua, 'sudah dipakai siswa lain (Ahmad Tanpa Log'),
            '4.3 Kesalahan biodata dilaporkan per baris (NIK, RT, kode pos, NIK kembar di file & di database); tidak ada yang disimpan', $semua);
        $tpl = StudentImportService::templateRows();
        $this->cek(isset($tpl[0]['nik'], $tpl[0]['no_kk'], $tpl[0]['nama_ibu'], $tpl[0]['kode_pos']), '4.4 File contoh (template) memuat kolom biodata baru');
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function temp(string $nama): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s7b_' . getmypid() . '_' . $nama;
        if (!in_array($path, $this->fileUji, true)) {
            $this->fileUji[] = $path;
        }

        return $path;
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
            'email'      => 'uji-s7b-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'address'    => 'Alamat uji S7b',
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
            'email'      => 'uji-s7b-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s7b',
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
