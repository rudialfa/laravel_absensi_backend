<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Announcement;
use App\Models\School\AuditLog;
use App\Models\School\Dormitory;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\AttendanceService;
use App\Services\School\BoardingService;
use App\Services\School\DormitoryService;
use App\Services\School\LeaveRequestService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S4a-3: uji API sekolah untuk admin (poin + "berlaku mulai tanggal", pengumuman, persetujuan izin,
 * absensi manual, laporan, riwayat perubahan) lewat HTTP sungguhan, memakai token Sanctum asli.
 *
 *   php artisan school:test-s4a3        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file sementara dihapus.
 */
class SchoolTestS4a3 extends Command
{
    protected $signature = 'school:test-s4a3';

    protected $description = 'Tahap S4a-3: uji API sekolah (poin, pengumuman, izin, absensi manual, laporan, riwayat) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units',
        'academic_years', 'semesters', 'school_classes', 'students', 'student_class_histories', 'guardians', 'guardian_student',
        'school_violation_types', 'school_student_points', 'school_point_thresholds', 'school_point_threshold_hits',
        'school_announcements', 'school_announcement_recipients', 'student_leave_requests', 'staff_leave_requests', 'boarding_leaves',
        'student_attendances', 'staff_attendances', 'dormitories', 'dorm_residents', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> token per user id */
    private array $token = [];

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S4a-3: API sekolah (poin, pengumuman, izin, absensi manual, laporan) ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('school_violation_types', 'effective_from'), 'Kolom school_violation_types.effective_from ada (migrasi S4a-3)');
        $this->cek(Route::has('school.points.sync') && Route::has('school.announcements.publish') && Route::has('school.leaves.students.decide')
            && Route::has('school.attendance.student') && Route::has('school.reports.students') && Route::has('school.history.student'),
            'Route S4a-3 terdaftar (poin, pengumuman, izin, absensi, laporan, riwayat)');
        $this->cek(method_exists(ViolationType::class, 'berlakuPadaTanggal'), 'ViolationType punya aturan "berlaku mulai tanggal"');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        // C21b: cache pembatas diganti lewat refleksi (batas bernama seperti "api" tetap terdaftar; Laravel 12 menolak batas yang hilang)
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));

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
            app('auth')->forgetGuards();
            config(['cache.default' => $konfigCache[0], 'cache.limiter' => $konfigCache[1]]);
            $laci->setValue($pembatas, $cacheAsli);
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

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));

        $paket = SubscriptionPlan::create([
            'name' => 'UJI S4a-3 Paket', 'slug' => 'uji-s4a3-' . Str::lower(Str::random(8)), 'description' => 'Paket uji S4a-3',
            'duration_days' => 30, 'price' => 100000, 'is_free' => false, 'company_type' => 'school', 'is_popular' => false, 'is_active' => true, 'sort_order' => 254,
        ]);
        $a = $this->lembaga('school', 'UJI S4a-3 Sekolah A');
        $b = $this->lembaga('school', 'UJI S4a-3 Sekolah B');
        foreach ([$a, $b] as $s) {
            CompanySubscription::create(['company_id' => $s->id, 'plan_id' => $paket->id, 'status' => 'active',
                'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => false]);
        }

        $adminA = $this->buatUser($a->id, 'admin', 'Admin A S4a3');
        $kepsekA = $this->buatUser($a->id, 'kepsek', 'Kepsek A S4a3');
        $guru = $this->buatUser($a->id, 'guru', 'Guru S4a3');

        $unitA = (int) SchoolUnit::forSchool($a->id)->value('id');
        $unitB = (int) SchoolUnit::forSchool($b->id)->value('id');

        [$kelas, $s1, $s2, $s3] = SchoolContext::run($a->id, function () use ($unitA) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => false])->save();
            $tahun->activate();
            $sem = new Semester();
            $sem->forceFill(['academic_year_id' => $tahun->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-31', 'is_active' => false])->save();
            $sem->activate();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unitA, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['S4A3-01', 'Ahmad Uji', 'L'], ['S4A3-02', 'Budi Uji', 'L'], ['S4A3-03', 'Citra Uji', 'P']] as [$nis, $nama, $jk]) {
                $s = Student::create(['school_unit_id' => $unitA, 'nis' => $nis, 'name' => $nama, 'gender' => $jk]);
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-07-13'));
                $siswa[] = $s->fresh();
            }
            $wali = new Guardian();
            $wali->fill(['name' => 'Wali Ahmad Uji', 'phone' => '081234500301'])->save();
            $wali->linkStudent($siswa[0], 'ayah', true, true);

            return [$k, ...$siswa];
        });
        $siswaB = SchoolContext::run($b->id, fn () => Student::create(['school_unit_id' => $unitB, 'nis' => 'S4A3-B01', 'name' => 'Siswa Sekolah B', 'gender' => 'L']));

        // ---------- 1. Poin ----------
        $this->line('<comment>-- 1. Poin pelanggaran & prestasi --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'violation-types', ['name' => 'Tidak memakai seragam', 'category' => 'pelanggaran', 'points' => 10]);
        $seragam = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && $seragam > 0, '1.1 Jenis pelanggaran manual ditambahkan', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'violation-types', ['name' => 'Terlambat masuk', 'category' => 'pelanggaran', 'points' => 5, 'auto_source' => 'terlambat', 'effective_from' => '2026-12-10']);
        $telat = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['effective_from'] ?? '') === '2026-12-10', '1.2 Poin otomatis "terlambat" berlaku mulai 2026-12-10', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'POST', 'violation-types', ['name' => 'Telat lagi', 'category' => 'pelanggaran', 'points' => 3, 'auto_source' => 'terlambat']);
        $this->cek($k === 422, '1.3 Sumber otomatis yang sama dipakai dua kali: ditolak', (string) $k);
        [$k1] = $this->api($adminA, 'POST', 'point-thresholds', ['points' => 20, 'name' => 'Peringatan 1', 'action' => 'Panggil orang tua', 'notify_guardian' => true]);
        [$k2] = $this->api($adminA, 'POST', 'point-thresholds', ['points' => 20, 'name' => 'Kembar']);
        $this->cek($k1 === 201 && $k2 === 422, '1.4 Ambang 20 poin ditambahkan; ambang dengan poin sama ditolak', "{$k1}/{$k2}");

        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam, 'date' => '2026-12-14', 'notes' => 'Tanpa dasi']);
        $this->cek($k === 201 && (int) ($j['data']['ringkasan']['total'] ?? -1) === 10, '1.5 Poin manual dicatat (total 10)', "{$k} " . ($j['message'] ?? ''));
        [$k1] = $this->api($kepsekA, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam]);
        [$k2, $j2] = $this->api($adminA, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $telat]);
        [$k3, $j3] = $this->api($adminA, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam, 'date' => '2026-12-20']);
        $this->cek($k1 === 403 && $k2 === 422 && $k3 === 422, '1.6 Ditolak: kepsek mencatat, jenis otomatis dicatat manual, tanggal masa depan', "{$k1}/{$k2}/{$k3}");
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam, 'date' => '2026-12-15']);
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'point-alerts');
        $alert = (int) ($j2['data'][0]['id'] ?? 0);
        $this->cek($k === 201 && (int) ($j['data']['ringkasan']['total'] ?? -1) === 20 && $k2 === 200 && count($j2['data'] ?? []) === 1,
            '1.7 Total 20 poin: ambang "Peringatan 1" tercapai dan muncul di daftar', "{$k}/{$k2}");

        // "berlaku mulai tanggal"
        $svcAbsen = app(AttendanceService::class);
        SchoolContext::run($a->id, function () use ($svcAbsen, $s2) {
            $svcAbsen->setStudentStatus($s2, '2026-12-08', 'terlambat');
            $svcAbsen->setStudentStatus($s2, '2026-12-11', 'terlambat');
        });
        [$k, $j] = $this->api($adminA, 'POST', 'points/sync', ['from' => '2026-12-01', 'to' => '2026-12-15']);
        [, $jt] = $this->api($kepsekA, 'GET', "students/{$s2->id}/points", ['date' => '2026-12-15']);
        $this->cek($k === 200 && (int) ($j['data']['dibuat'] ?? -1) === 1 && (int) ($jt['data']['ringkasan']['total'] ?? -1) === 5,
            '1.8 Sinkron: terlambat 8 Des (sebelum tanggal berlaku) tidak dipoin, 11 Des dipoin', "{$k} " . json_encode($j['data'] ?? []));
        $this->api($adminA, 'PUT', "violation-types/{$telat}", ['effective_from' => '2026-12-01']);
        [, $j1] = $this->api($adminA, 'POST', 'points/sync', ['from' => '2026-12-01', 'to' => '2026-12-15']);
        [, $jt1] = $this->api($adminA, 'GET', "students/{$s2->id}/points", ['date' => '2026-12-15']);
        $this->api($adminA, 'PUT', "violation-types/{$telat}", ['effective_from' => '2026-12-11']);
        [, $j2] = $this->api($adminA, 'POST', 'points/sync', ['from' => '2026-12-01', 'to' => '2026-12-15']);
        [, $jt2] = $this->api($adminA, 'GET', "students/{$s2->id}/points", ['date' => '2026-12-15']);
        $this->cek((int) ($j1['data']['dibuat'] ?? -1) === 1 && (int) ($jt1['data']['ringkasan']['total'] ?? -1) === 10
            && (int) ($j2['data']['dibatalkan'] ?? -1) === 1 && (int) ($jt2['data']['ringkasan']['total'] ?? -1) === 5,
            '1.9 Tanggal berlaku dimundurkan -> poin lama ikut dihitung; dimajukan lagi -> poin itu dibatalkan otomatis',
            json_encode([$j1['data'] ?? null, $jt1['data']['ringkasan']['total'] ?? null, $j2['data'] ?? null, $jt2['data']['ringkasan']['total'] ?? null]));
        [$k] = $this->api($adminA, 'POST', 'points/sync', ['from' => '2026-01-01', 'to' => '2026-12-15']);
        $this->cek($k === 422, '1.10 Rentang sinkron lebih dari 92 hari: ditolak', (string) $k);

        [$k] = $this->api($adminA, 'POST', "point-alerts/{$alert}/handle", ['notes' => 'Orang tua sudah dipanggil']);
        [, $jr] = $this->api($adminA, 'GET', "students/{$s1->id}/points", ['date' => '2026-12-15']);
        $poinPertama = (int) ($jr['data']['riwayat'][0]['id'] ?? 0);
        [$k2, $j2] = $this->api($adminA, 'POST', "points/{$poinPertama}/void", ['reason' => 'Salah catat']);
        [$k3] = $this->api($adminA, 'POST', "points/{$poinPertama}/void", ['reason' => 'Lagi']);
        $this->cek($k === 200 && $k2 === 200 && (int) ($j2['data']['ringkasan']['total'] ?? -1) === 10 && $k3 === 422,
            '1.11 Ambang ditindaklanjuti; poin dibatalkan (total 10); batal dua kali ditolak', "{$k}/{$k2}/{$k3}");
        [$k, $j] = $this->api($kepsekA, 'GET', "classes/{$kelas->id}/points", ['date' => '2026-12-15']);
        $this->cek($k === 200 && count($j['data'] ?? []) === 3 && isset($j['data'][0]['student_id']), '1.12 Rekap poin satu kelas', (string) $k);
        $ambangId = (int) DB::table('school_point_thresholds')->where('company_id', $a->id)->value('id');
        [$k1] = $this->api($adminA, 'DELETE', "point-thresholds/{$ambangId}");
        [, $jb] = $this->api($adminA, 'POST', 'point-thresholds', ['points' => 100, 'name' => 'Skorsing']);
        [$k2] = $this->api($adminA, 'DELETE', 'point-thresholds/' . (int) ($jb['data']['id'] ?? 0));
        $this->cek($k1 === 422 && $k2 === 200, '1.13 Ambang yang pernah tercapai tidak bisa dihapus; yang belum boleh', "{$k1}/{$k2}");

        // ---------- 2. Pengumuman ----------
        $this->newLine();
        $this->line('<comment>-- 2. Pengumuman --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'announcements', ['title' => 'Rapat wali kelas 7A', 'body' => 'Rapat Sabtu pukul 09.00 di aula.', 'audience' => 'kelas', 'school_class_id' => $kelas->id]);
        $p1 = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['status'] ?? '') === 'draf', '2.1 Draf pengumuman untuk kelas 7A', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "announcements/{$p1}/publish");
        [$k2] = $this->api($adminA, 'POST', "announcements/{$p1}/publish");
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'terbit' && (int) ($j['data']['statistik']['penerima'] ?? 0) === 1 && $k2 === 422,
            '2.2 Diterbitkan ke 1 wali; terbit dua kali ditolak', "{$k}/{$k2} " . ($j['message'] ?? ''));
        $jumlah = Announcement::forSchool($a->id)->count();
        [$k, $j] = $this->api($adminA, 'POST', 'announcements', ['title' => 'Untuk Citra', 'body' => 'Isi', 'audience' => 'siswa', 'student_ids' => [$s3->id], 'publish' => true]);
        $this->cek($k === 422 && Announcement::forSchool($a->id)->count() === $jumlah, '2.3 Langsung terbit tanpa wali penerima: ditolak dan draf tidak tertinggal', "{$k} " . ($j['message'] ?? ''));
        [$k1] = $this->api($kepsekA, 'POST', "announcements/{$p1}/cancel");
        [$k2, $j2] = $this->api($adminA, 'POST', "announcements/{$p1}/cancel");
        [$k3, $j3] = $this->api($kepsekA, 'GET', 'announcements', ['status' => 'dibatalkan']);
        $this->cek($k1 === 403 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'dibatalkan' && $k3 === 200 && (int) ($j3['data']['total'] ?? 0) === 1,
            '2.4 Pengumuman dibatalkan (kepsek hanya bisa melihat)', "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Izin ----------
        $this->newLine();
        $this->line('<comment>-- 3. Persetujuan izin --</comment>');
        $izinSvc = app(LeaveRequestService::class);
        $izin = $izinSvc->submitStudentLeave($guru, $s2, 'izin', '2026-12-16', '2026-12-17', 'Acara keluarga');
        [$k, $j] = $this->api($kepsekA, 'GET', 'leaves/students');
        $this->cek($izin->status === 'menunggu' && $k === 200 && (int) ($j['data']['total'] ?? 0) === 1, '3.1 Izin siswa dari guru menunggu persetujuan', "{$izin->status} {$k}");
        [$k1] = $this->api($kepsekA, 'POST', "leaves/students/{$izin->id}/decide", ['approve' => true]);
        [$k2, $j2] = $this->api($adminA, 'POST', "leaves/students/{$izin->id}/decide", ['approve' => true, 'note' => 'OK']);
        $absenIzin = StudentAttendance::forSchool($a->id)->where('student_id', $s2->id)->where('status', 'izin')->count();
        [$k3] = $this->api($adminA, 'POST', "leaves/students/{$izin->id}/decide", ['approve' => false]);
        $this->cek($k1 === 403 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'disetujui' && $absenIzin === 2 && $k3 === 422,
            '3.2 Admin menyetujui: absensi 16-17 Des terisi "izin"; diputuskan dua kali ditolak', "{$k1}/{$k2}/{$k3} absen={$absenIzin}");
        [$k, $j] = $this->api($adminA, 'POST', "leaves/students/{$izin->id}/cancel", ['note' => 'Acara batal']);
        $sisa = StudentAttendance::forSchool($a->id)->where('student_id', $s2->id)->where('status', 'izin')->count();
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'dibatalkan' && $sisa === 0, '3.3 Izin yang sudah disetujui dibatalkan: absensinya dikembalikan', "{$k} sisa={$sisa}");
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s3->id}/leaves", ['type' => 'sakit', 'start_date' => '2026-12-15', 'end_date' => '2026-12-15', 'reason' => 'Demam']);
        $this->cek($k === 201 && ($j['data']['status'] ?? '') === 'disetujui', '3.4 Admin mencatat izin sakit langsung (otomatis disetujui)', "{$k} " . ($j['message'] ?? ''));
        $izinPeg = $izinSvc->submitStaffLeave($guru, 'dinas', '2026-12-16', '2026-12-16', 'Pelatihan kurikulum');
        [$k, $j] = $this->api($adminA, 'POST', "leaves/staff/{$izinPeg->id}/decide", ['approve' => false, 'note' => 'Bentrok ujian']);
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'ditolak', '3.5 Izin pegawai ditolak dengan catatan', "{$k} " . ($j['message'] ?? ''));
        $izinAsrama = SchoolContext::run($a->id, function () use ($s1, $guru) {
            $d = new Dormitory();
            $d->forceFill(['school_unit_id' => null, 'name' => 'Asrama Uji S4a3', 'gender' => 'L', 'is_active' => true])->save();
            app(DormitoryService::class)->assign($s1, $d, null, '2026-12-01');

            return app(BoardingService::class)->submit($guru, Student::find($s1->id), 'keluar', '2026-12-15 14:00', '2026-12-15 17:00', 'Beli buku');
        });
        [$k, $j] = $this->api($adminA, 'POST', "leaves/boarding/{$izinAsrama->id}/decide", ['approve' => true]);
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'leaves/boarding', ['status' => 'semua']);
        $this->cek($izinAsrama->status === 'menunggu' && $k === 200 && ($j['data']['status'] ?? '') === 'disetujui' && (int) ($j2['data']['total'] ?? 0) === 1,
            '3.6 Izin keluar asrama disetujui', "{$izinAsrama->status} {$k}/{$k2} " . ($j['message'] ?? ''));

        // ---------- 4. Absensi manual ----------
        $this->newLine();
        $this->line('<comment>-- 4. Absensi manual --</comment>');
        [$k, $j] = $this->api($adminA, 'PUT', "students/{$s1->id}/attendance", ['date' => '2026-12-14', 'status' => 'alpa', 'notes' => 'Tanpa keterangan']);
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'attendance/daily', ['date' => '2026-12-14', 'class_id' => $kelas->id]);
        $baris = collect($j2['data']['siswa'] ?? [])->firstWhere('student_id', $s1->id);
        $this->cek($k === 200 && $k2 === 200 && ($baris['status'] ?? '') === 'alpa' && count($j2['data']['siswa'] ?? []) === 3,
            '4.1 Status siswa diisi manual dan tampil di absensi harian kelas', "{$k}/{$k2}");
        [$k1] = $this->api($adminA, 'PUT', "students/{$s1->id}/attendance", ['date' => '2026-12-16', 'status' => 'hadir']);
        [$k2] = $this->api($adminA, 'PUT', "students/{$s1->id}/attendance", ['date' => '2026-12-14', 'status' => 'bolos']);
        [$k3] = $this->api($adminA, 'PUT', "students/{$siswaB->id}/attendance", ['date' => '2026-12-14', 'status' => 'hadir']);
        $this->cek($k1 === 422 && $k2 === 422 && $k3 === 404, '4.2 Ditolak: tanggal masa depan, status tidak dikenal, siswa sekolah lain', "{$k1}/{$k2}/{$k3}");
        [$k, $j] = $this->api($adminA, 'PUT', "staff/{$guru->id}/attendance", ['date' => '2026-12-14', 'status' => 'dinas']);
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'attendance/staff', ['date' => '2026-12-14']);
        $bp = collect($j2['data']['pegawai'] ?? [])->firstWhere('user_id', $guru->id);
        $this->cek($k === 200 && $k2 === 200 && ($bp['status'] ?? '') === 'dinas', '4.3 Status pegawai diisi manual (dinas)', "{$k}/{$k2}");

        // ---------- 5. Laporan ----------
        $this->newLine();
        $this->line('<comment>-- 5. Laporan & riwayat --</comment>');
        [$k, $j] = $this->api($kepsekA, 'GET', 'reports/students', ['from' => '2026-12-01', 'to' => '2026-12-15', 'class_id' => $kelas->id]);
        $r1 = collect($j['data']['rows'] ?? [])->firstWhere('id', $s1->id);
        $this->cek($k === 200 && count($j['data']['rows'] ?? []) === 3 && (int) ($r1['alpa'] ?? 0) === 1, '5.1 Rekap siswa per kelas (alpa Ahmad = 1)', "{$k} " . json_encode($r1));
        $kode = [];
        foreach (['classes', 'staff', 'activities', 'dormitories'] as $r) {
            [$kode[$r]] = $this->api($kepsekA, 'GET', "reports/{$r}", ['from' => '2026-12-01', 'to' => '2026-12-15']);
        }
        $this->cek(array_unique(array_values($kode)) === [200], '5.2 Rekap kelas, pegawai, kegiatan, asrama', json_encode($kode));
        [$k] = $this->api($kepsekA, 'GET', 'reports/students', ['from' => '2026-12-01', 'to' => '2026-12-15', 'format' => 'xlsx']);
        $tipe = (string) $this->terakhir?->headers->get('content-type');
        if (method_exists($this->terakhir, 'getFile')) {
            $this->fileUji[] = $this->terakhir->getFile()->getPathname();
        }
        $this->cek($k === 200 && (str_contains($tipe, 'spreadsheet') || str_contains($tipe, 'octet') || str_contains($tipe, 'zip')), '5.3 Laporan diunduh sebagai Excel', "{$k} {$tipe}");
        [$k] = $this->api($kepsekA, 'GET', 'reports/students', ['from' => '2026-12-15', 'to' => '2026-12-01']);
        $this->cek($k === 422, '5.4 Tanggal akhir sebelum tanggal awal: ditolak', (string) $k);
        [$k, $j] = $this->api($kepsekA, 'GET', "students/{$s1->id}/history");
        $this->cek($k === 200 && count($j['data'] ?? []) > 0 && collect($j['data'])->contains(fn ($r) => ($r['sumber'] ?? '') === 'api'),
            '5.5 Riwayat perubahan data siswa (termasuk perubahan lewat API)', "{$k} " . count($j['data'] ?? []));
        [$k] = $this->api($kepsekA, 'GET', "students/{$siswaB->id}/history");
        $this->cek($k === 404, '5.6 Riwayat siswa sekolah lain: tidak ditemukan', (string) $k);

        // ---------- 6. Audit ----------
        $this->newLine();
        $this->line('<comment>-- 6. Audit log --</comment>');
        $audit = AuditLog::where('auditable_type', (new ViolationType())->getMorphClass())->where('user_id', $adminA->id)->where('source', 'api')->count();
        $this->cek($audit > 0, '6.1 Perubahan jenis pelanggaran lewat API tercatat di audit log', "jumlah={$audit}");
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** @var \Symfony\Component\HttpFoundation\Response|null */
    private $terakhir = null;

    /**
     * Kirim permintaan HTTP sungguhan ke /api/school/v1/... (route + middleware + controller).
     *
     * @return array{0: int, 1: array}
     */
    private function api(?User $user, string $metode, string $url, array $isi = [], array $berkas = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if ($user) {
            $this->token[$user->id] ??= $user->createToken('uji-s4a3')->plainTextToken;
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->token[$user->id];
        }

        $req = Request::create('/api/school/v1/' . ltrim($url, '/'), $metode, $isi, [], $berkas, $server);
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        SchoolContext::clear();
        $this->terakhir = $res;

        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function lembaga(string $jenis, string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-s4a3-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S4a-3',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '07:00',
            'time_out'    => '15:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => $jenis,
            'is_boarding' => false,
            'is_active'   => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s4a3-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-s4a3'),
        ])->save();

        return $user->fresh();
    }

    private function temp(string $nama, string $isi): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s4a3_' . getmypid() . '_' . $nama;
        file_put_contents($path, $isi);
        $this->fileUji[] = $path;

        return $path;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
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
