<?php

namespace App\Console\Commands;

use App\Events\School\LeaveRequestSubmitted;
use App\Models\AppNotification;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ActivitySchedule;
use App\Models\School\BoardingLeave;
use App\Models\School\ClassSchedule;
use App\Models\School\Dormitory;
use App\Models\School\Guardian;
use App\Models\School\PushOutbox;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentLeaveRequest;
use App\Models\School\Subject;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\FcmService;
use App\Services\School\ActivityService;
use App\Services\School\BoardingService;
use App\Services\School\DormitoryService;
use App\Services\School\GuardianActivationService;
use App\Services\School\GuardianPushSender;
use App\Services\School\GuardianPushService;
use App\Services\School\LeaveRequestService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S4d: uji API guru & pegawai sekolah (/api/school/v1/my) + notifikasi pegawai, lewat HTTP sungguhan
 * dengan token Sanctum asli. Push FCM memakai pengirim PALSU.
 *
 *   php artisan school:test-s4d        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS4d extends Command
{
    protected $signature = 'school:test-s4d';

    protected $description = 'Tahap S4d: uji API guru & pegawai sekolah + notifikasi pegawai (FCM palsu) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units',
        'academic_years', 'semesters', 'school_classes', 'students', 'student_class_histories', 'guardians', 'guardian_student',
        'school_subjects', 'school_class_schedules', 'school_lesson_sessions', 'school_lesson_attendances', 'staff_attendances',
        'staff_leave_requests', 'student_leave_requests', 'student_attendances', 'school_activities', 'activity_schedules',
        'activity_members', 'activity_attendances', 'dormitories', 'dorm_residents', 'dorm_movements', 'boarding_leaves',
        'school_violation_types', 'school_student_points', 'app_notifications', 'school_guardian_devices', 'school_push_outbox',
        'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    private ?object $palsu = null;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S4d: API guru & pegawai sekolah + notifikasi pegawai ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Push memakai pengirim palsu.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Route::has('school.my.profile') && Route::has('school.my.lessons.open') && Route::has('school.my.student-leaves.decide')
            && Route::has('school.my.dormitory.movements'), 'Route /api/school/v1/my terdaftar');
        $this->cek(defined(PushOutbox::class . '::KINDS_PEGAWAI') && method_exists(GuardianPushService::class, 'antreUntukPegawai'),
            'Kotak keluar notifikasi mendukung penerima pegawai');
        $this->cek(Event::hasListeners(LeaveRequestSubmitted::class) && Event::hasListeners(\App\Events\School\BoardingLeaveSubmitted::class),
            'Listener notifikasi pegawai terpasang');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));
        $this->pasangPengirimPalsu();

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
            app()->forgetInstance(GuardianPushSender::class);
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
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', 'Asia/Jakarta')); // Selasa
        $hariIni = '2026-12-15';

        $paket = SubscriptionPlan::create([
            'name' => 'UJI S4d Paket', 'slug' => 'uji-s4d-' . Str::lower(Str::random(8)), 'description' => 'Paket uji S4d',
            'duration_days' => 30, 'price' => 100000, 'is_free' => false, 'company_type' => 'school', 'is_popular' => false, 'is_active' => true, 'sort_order' => 254,
        ]);
        $a = $this->lembaga('UJI S4d Sekolah A');
        CompanySubscription::create(['company_id' => $a->id, 'plan_id' => $paket->id, 'status' => 'active',
            'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => false]);
        $unit = (int) SchoolUnit::forSchool($a->id)->value('id');
        DB::table('school_units')->where('id', $unit)->update(['timezone' => 'Asia/Jakarta']);

        $admin = $this->buatUser($a->id, 'admin', 'Admin S4d');
        $kepsek = $this->buatUser($a->id, 'kepsek', 'Kepsek S4d');
        $guruWali = $this->buatUser($a->id, 'guru', 'Guru Wali Kelas S4d');
        $guruMapel = $this->buatUser($a->id, 'guru', 'Guru Matematika S4d');
        $guruLain = $this->buatUser($a->id, 'guru', 'Guru Pembina S4d');
        $musyrif = $this->buatUser($a->id, 'musyrif', 'Musyrif S4d');
        $pengasuh = $this->buatUser($a->id, 'staf', 'Pengasuh Asrama S4d');

        [$k7A, $k7B, $s1, $s2, $s3, $jadwal, $pramuka, $asrama, $seragam, $gS2] = SchoolContext::run($a->id, function () use ($unit, $guruWali, $guruMapel, $guruLain, $pengasuh) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => false])->save();
            $tahun->activate();
            $sem = new Semester();
            $sem->forceFill(['academic_year_id' => $tahun->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-31', 'is_active' => false])->save();
            $sem->activate();
            $kelas = [];
            foreach ([['7A', $guruWali->id], ['7B', null]] as [$nama, $wali]) {
                $k = new SchoolClass();
                $k->forceFill(['school_unit_id' => $unit, 'academic_year_id' => $tahun->id, 'name' => $nama, 'grade_level' => 7, 'is_active' => true, 'homeroom_user_id' => $wali])->save();
                $kelas[] = $k;
            }
            $siswa = [];
            foreach ([['S4D-01', 'Ahmad Uji', 0], ['S4D-02', 'Budi Uji', 0], ['S4D-03', 'Candra Uji', 1]] as [$nis, $nama, $ki]) {
                $s = Student::create(['school_unit_id' => $unit, 'nis' => $nis, 'name' => $nama, 'gender' => 'L']);
                $s->assignToClass($kelas[$ki], 'masuk', Carbon::parse('2026-07-13'));
                $siswa[] = $s->fresh();
            }
            $mtk = Subject::create(['school_unit_id' => $unit, 'code' => 'MTK-S4D', 'name' => 'Matematika']);
            $j = ClassSchedule::create(['semester_id' => $sem->id, 'school_class_id' => $kelas[0]->id, 'subject_id' => $mtk->id,
                'teacher_user_id' => $guruMapel->id, 'day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:30']);

            $p = SchoolActivity::create(['name' => 'Pramuka S4d', 'category' => 'ekskul', 'supervisor_user_id' => $guruLain->id])->fresh();
            ActivitySchedule::create(['school_activity_id' => $p->id, 'day_of_week' => 2, 'start_time' => '14:00', 'end_time' => '16:00']);
            app(ActivityService::class)->addMember($p, $siswa[1], '2026-07-13');
            app(ActivityService::class)->addMember($p, $siswa[2], '2026-07-13');

            $d = Dormitory::create(['name' => 'Asrama Putra S4d', 'gender' => 'L', 'supervisor_user_id' => $pengasuh->id])->fresh();
            app(DormitoryService::class)->assign($siswa[0], $d, null, '2026-07-13');

            $v = ViolationType::create(['name' => 'Tidak memakai seragam S4d', 'category' => 'pelanggaran', 'points' => 10]);

            $g = new Guardian();
            $g->fill(['name' => 'Wali Budi S4d', 'phone' => '081234500601'])->save();
            $g->linkStudent($siswa[1], 'ayah', true, true);

            return [$kelas[0], $kelas[1], $siswa[0]->fresh(), $siswa[1], $siswa[2], $j, $p, $d, $v, $g];
        });
        $aktivasi = app(GuardianActivationService::class);
        $kode = SchoolContext::run($a->id, fn () => $aktivasi->issueCode($gS2));
        $akunWali = $aktivasi->activate('081234500601', $kode, 'rahasia-wali-s4d');
        $push = app(GuardianPushService::class);
        $outbox = fn (string $jenis, ?int $userId = null) => PushOutbox::where('kind', $jenis)->when($userId, fn ($q) => $q->where('user_id', $userId))->count();

        // ---------- 1. Profil & akses ----------
        $this->line('<comment>-- 1. Profil & akses --</comment>');
        [$k, $j] = $this->my($guruWali, 'GET', 'profile');
        $this->cek($k === 200 && ($j['data']['homeroom'][0]['name'] ?? '') === '7A' && ($j['data']['menus']['homeroom'] ?? false) === true
            && ($j['data']['menus']['teaching'] ?? true) === false, '1.1 Wali kelas: profil menampilkan kelas perwalian 7A, menu mengajar tidak tampil', (string) $k);
        [$k, $j] = $this->my($guruMapel, 'GET', 'profile');
        [$k2, $j2] = $this->my($pengasuh, 'GET', 'profile');
        $this->cek($k === 200 && ($j['data']['menus']['teaching'] ?? false) === true && $k2 === 200 && ($j2['data']['menus']['boarding'] ?? false) === true,
            '1.2 Guru mapel: menu mengajar; pengasuh: menu asrama', "{$k}/{$k2}");
        $tokWali = $akunWali->createToken('uji-s4d')->plainTextToken;
        [$k1] = $this->http($tokWali, 'GET', '/api/school/v1/my/profile');
        [$k2] = $this->http(null, 'GET', '/api/school/v1/my/profile');
        $this->cek($k1 === 403 && $k2 === 401, '1.3 Akun wali murid tidak bisa memakai API pegawai (403); tanpa token 401', "{$k1}/{$k2}");
        [$k4] = $this->http($this->tok($guruWali), 'GET', '/api/school/v1/students');
        $this->cek($k4 === 403, '1.4 Guru tetap tidak bisa membuka API admin sekolah (403)', (string) $k4);

        // ---------- 2. Absen pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 2. Absen pegawai --</comment>');
        SchoolContext::run($a->id, function () use ($a, $unit, $guruMapel, $hariIni) {
            $x = new StaffAttendance();
            $x->forceFill(['company_id' => $a->id, 'school_unit_id' => $unit, 'user_id' => $guruMapel->id, 'date' => $hariIni,
                'status' => 'hadir', 'check_in_at' => "{$hariIni} 06:45:00", 'source' => 'rfid'])->save();
        });
        [$k1, $j1] = $this->my($guruMapel, 'GET', 'attendance/today');
        [$k2, $j2] = $this->my($guruMapel, 'GET', 'attendance', ['month' => '2026-12']);
        [$k3, $j3] = $this->my($guruLain, 'GET', 'attendance/today');
        $this->cek($k1 === 200 && ($j1['data']['attendance']['check_in'] ?? '') === '06:45' && (int) ($j2['data']['summary']['hadir'] ?? 0) === 1
            && $k3 === 200 && array_key_exists('attendance', $j3['data'] ?? []) && $j3['data']['attendance'] === null,
            '2.1 Absen hari ini & rekap bulanan milik sendiri; yang belum tap: kosong', "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Izin pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 3. Izin pegawai --</comment>');
        [$k, $j] = $this->my($guruLain, 'POST', 'leaves', ['type' => 'dinas', 'start_date' => '2026-12-17', 'end_date' => '2026-12-17', 'reason' => 'Pelatihan kurikulum']);
        $izinDinas = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['status'] ?? '') === 'menunggu' && $outbox('izin_pegawai_baru', $admin->id) === 1 && $outbox('izin_pegawai_baru', $kepsek->id) === 1,
            '3.1 Guru mengajukan izin dinas: admin & kepala sekolah diberi tahu', "{$k} " . ($j['message'] ?? ''));
        SchoolContext::run($a->id, fn () => app(LeaveRequestService::class)->decideStaffLeave($admin, StaffLeaveRequest::find($izinDinas), true, 'Silakan'));
        $this->cek($outbox('izin_pegawai', $guruLain->id) === 1, '3.2 Izin disetujui admin: guru yang mengajukan diberi tahu');
        [, $j] = $this->my($guruLain, 'POST', 'leaves', ['type' => 'izin', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'reason' => 'Keperluan keluarga']);
        $izin2 = (int) ($j['data']['id'] ?? 0);
        [$k1] = $this->my($guruMapel, 'POST', "leaves/{$izin2}/cancel");
        [$k2, $j2] = $this->my($guruLain, 'POST', "leaves/{$izin2}/cancel");
        [$k3, $j3] = $this->my($guruLain, 'GET', 'leaves');
        $this->cek($k1 === 404 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'dibatalkan' && $outbox('izin_pegawai', $guruLain->id) === 1
            && $k3 === 200 && count($j3['data'] ?? []) === 2, '3.3 Izin hanya dibatalkan pemiliknya; batal sendiri tidak memicu notifikasi; daftar izin', "{$k1}/{$k2}/{$k3}");

        // ---------- 4. Mengajar ----------
        $this->newLine();
        $this->line('<comment>-- 4. Mengajar --</comment>');
        [$k, $j] = $this->my($guruMapel, 'GET', 'schedule');
        $this->cek($k === 200 && count($j['data']['items'] ?? []) === 1 && ($j['data']['items'][0]['subject'] ?? '') === 'Matematika' && array_key_exists('session', $j['data']['items'][0] ?? []) && $j['data']['items'][0]['session'] === null,
            '4.1 Jadwal mengajar hari ini: 1 jam pelajaran, belum dibuka', (string) $k);
        [$k1] = $this->my($guruLain, 'POST', 'lessons/open', ['schedule_id' => $jadwal->id]);
        [$k2, $j2] = $this->my($guruMapel, 'POST', 'lessons/open', ['schedule_id' => $jadwal->id]);
        [$k3] = $this->my($guruMapel, 'POST', 'lessons/open', ['schedule_id' => $jadwal->id, 'date' => '2026-12-22']);
        $sesi = (int) ($j2['data']['id'] ?? 0);
        $this->cek($k1 === 422 && $k2 === 200 && count($j2['data']['students'] ?? []) === 2 && $k3 === 422,
            '4.2 Buka pertemuan: guru lain ditolak, guru pengampu dapat daftar 2 siswa, tanggal mendatang ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1, $j1] = $this->my($guruMapel, 'PUT', "lessons/{$sesi}/attendance", ['items' => [['student_id' => $s2->id, 'status' => 'alpa', 'notes' => 'Tidak masuk kelas']]]);
        [$k2] = $this->my($guruMapel, 'PUT', "lessons/{$sesi}/attendance", ['items' => [['student_id' => $s3->id, 'status' => 'hadir']]]);
        $this->cek($k1 === 200 && (int) ($j1['data']['summary']['alpa'] ?? 0) === 1 && $k2 === 422,
            '4.3 Daftar hadir per jam: Budi alpa tersimpan; siswa kelas lain ditolak', "{$k1}/{$k2}");
        [$k1, $j1] = $this->my($guruMapel, 'PUT', "lessons/{$sesi}/journal", ['topic' => 'Pecahan senilai', 'notes' => 'Latihan halaman 40']);
        [$k2, $j2] = $this->my($guruMapel, 'GET', 'lessons');
        [$k3] = $this->my($guruLain, 'GET', "lessons/{$sesi}");
        [$k4, $j4] = $this->my($guruMapel, 'GET', 'schedule');
        $this->cek($k1 === 200 && ($j1['data']['topic'] ?? '') === 'Pecahan senilai' && $k2 === 200 && count($j2['data'] ?? []) === 1
            && $k3 === 404 && ($j4['data']['items'][0]['session']['id'] ?? 0) === $sesi,
            '4.4 Jurnal tersimpan, muncul di riwayat mengajar; guru lain tidak bisa membuka (404)', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 5. Wali kelas, izin siswa, poin ----------
        $this->newLine();
        $this->line('<comment>-- 5. Wali kelas, izin siswa, poin --</comment>');
        [$k, $j] = $this->my($guruWali, 'GET', 'homeroom');
        $this->cek($k === 200 && count($j['data'] ?? []) === 1 && (int) ($j['data'][0]['students'] ?? 0) === 2, '5.1 Kelas perwalian 7A: 2 siswa', (string) $k);
        [$k1, $j1] = $this->my($guruWali, 'GET', "classes/{$k7A->id}/attendance");
        [$k2] = $this->my($guruLain, 'GET', "classes/{$k7A->id}/attendance");
        [$k3] = $this->my($guruMapel, 'GET', "classes/{$k7A->id}/attendance");
        $this->cek($k1 === 200 && count($j1['data']['students'] ?? []) === 2 && $k2 === 422 && $k3 === 200,
            '5.2 Absensi harian kelas: wali kelas & guru pengampu boleh, guru lain ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->my($guruWali, 'GET', "students/{$s1->id}");
        [$k2] = $this->my($guruLain, 'GET', "students/{$s1->id}");
        [$k3] = $this->my($pengasuh, 'GET', "students/{$s1->id}");
        [$k4] = $this->my($guruWali, 'GET', "students/{$s3->id}");
        $this->cek($k1 === 200 && $k2 === 422 && $k3 === 200 && $k4 === 422, '5.3 Data siswa hanya untuk wali kelas / pengajar / pengasuh asramanya', "{$k1}/{$k2}/{$k3}/{$k4}");

        $izinWali = SchoolContext::run($a->id, fn () => app(LeaveRequestService::class)->submitStudentLeave($akunWali, $s2, 'sakit', '2026-12-16', '2026-12-16', 'Demam'));
        $izinTanpaWaliKelas = SchoolContext::run($a->id, fn () => app(LeaveRequestService::class)->submitStudentLeave($guruLain, $s3, 'izin', '2026-12-16', '2026-12-16', 'Lomba'));
        $this->cek($outbox('izin_siswa_baru', $guruWali->id) === 1 && $outbox('izin_siswa_baru', $admin->id) === 1 && $outbox('izin_siswa_baru', $kepsek->id) === 1,
            '5.4 Izin siswa baru: wali kelasnya diberi tahu; kelas tanpa wali kelas -> admin & kepala sekolah');
        [$k1, $j1] = $this->my($guruWali, 'GET', 'student-leaves');
        [$k2, $j2] = $this->my($admin, 'GET', 'student-leaves');
        $this->cek($k1 === 200 && count($j1['data'] ?? []) === 1 && (int) ($j1['data'][0]['id'] ?? 0) === $izinWali->id && $k2 === 200 && count($j2['data'] ?? []) === 2,
            '5.5 Daftar izin menunggu: wali kelas hanya kelasnya, admin semua', "{$k1}/{$k2}");
        [$k1] = $this->my($guruMapel, 'POST', "student-leaves/{$izinWali->id}/decide", ['approve' => true]);
        $sebelumWali = $outbox('izin', $akunWali->id);
        [$k2, $j2] = $this->my($guruWali, 'POST', "student-leaves/{$izinWali->id}/decide", ['approve' => true, 'note' => 'Lekas sembuh']);
        $this->cek($k1 === 422 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'disetujui' && $outbox('izin', $akunWali->id) === $sebelumWali + 1,
            '5.6 Hanya wali kelas yang menyetujui; wali murid langsung diberi tahu', "{$k1}/{$k2}");
        [$k1, $j1] = $this->my($guruMapel, 'POST', "students/{$s1->id}/leaves", ['type' => 'izin', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'reason' => 'Lomba olimpiade']);
        [$k2, $j2] = $this->my($guruWali, 'POST', "students/{$s2->id}/leaves", ['type' => 'izin', 'start_date' => '2026-12-21', 'end_date' => '2026-12-21', 'reason' => 'Acara keluarga']);
        $this->cek($k1 === 201 && ($j1['data']['status'] ?? '') === 'menunggu' && $outbox('izin_siswa_baru', $guruWali->id) === 2
            && $k2 === 201 && ($j2['data']['status'] ?? '') === 'disetujui',
            '5.7 Guru pengampu mencatat izin (menunggu wali kelas); wali kelas mencatat (langsung disetujui)', "{$k1}/{$k2}");
        [$k1, $j1] = $this->my($guruMapel, 'GET', 'violation-types');
        [$k2, $j2] = $this->my($guruMapel, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam->id, 'notes' => 'Tanpa dasi']);
        [$k3] = $this->my($guruLain, 'POST', "students/{$s1->id}/points", ['violation_type_id' => $seragam->id]);
        $this->cek($k1 === 200 && collect($j1['data'] ?? [])->contains('id', $seragam->id) && $k2 === 201 && (int) ($j2['data']['summary']['total'] ?? 0) === 10 && $k3 === 422,
            '5.8 Guru pengampu mencatat poin (total 10); guru yang tidak mengajar ditolak', "{$k1}/{$k2}/{$k3}");

        // ---------- 6. Kegiatan ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pembina kegiatan --</comment>');
        [$k1, $j1] = $this->my($guruLain, 'GET', 'activities');
        [$k2, $j2] = $this->my($guruMapel, 'GET', 'activities');
        $this->cek($k1 === 200 && count($j1['data'] ?? []) === 1 && $k2 === 200 && count($j2['data'] ?? []) === 0, '6.1 Kegiatan binaan hanya milik pembinanya', "{$k1}/{$k2}");
        [$k, $j] = $this->my($guruLain, 'GET', "activities/{$pramuka->id}/attendance");
        $jadwalP = (int) ($j['data']['schedules'][0]['schedule_id'] ?? 0);
        $this->cek($k === 200 && count($j['data']['schedules'] ?? []) === 1 && count($j['data']['schedules'][0]['students'] ?? []) === 2,
            '6.2 Daftar hadir kegiatan hari ini: 2 anggota', (string) $k);
        [$k1] = $this->my($guruLain, 'PUT', "activities/{$pramuka->id}/attendance", ['schedule_id' => $jadwalP,
            'items' => [['student_id' => $s2->id, 'status' => 'hadir'], ['student_id' => $s3->id, 'status' => 'izin', 'notes' => 'Lomba']]]);
        [$k2] = $this->my($guruLain, 'PUT', "activities/{$pramuka->id}/attendance", ['schedule_id' => $jadwalP,
            'items' => [['student_id' => $s2->id, 'status' => 'alpa'], ['student_id' => $s1->id, 'status' => 'hadir']]]);
        [$k3] = $this->my($guruMapel, 'PUT', "activities/{$pramuka->id}/attendance", ['schedule_id' => $jadwalP, 'items' => [['student_id' => $s2->id, 'status' => 'hadir']]]);
        [, $j4] = $this->my($guruLain, 'GET', "activities/{$pramuka->id}/attendance");
        $st = collect($j4['data']['schedules'][0]['students'] ?? [])->pluck('status', 'student_id');
        $this->cek($k1 === 200 && $k2 === 422 && $k3 === 422 && ($st[$s2->id] ?? '') === 'hadir' && ($st[$s3->id] ?? '') === 'izin',
            '6.3 Kehadiran kegiatan disimpan; bukan anggota -> seluruh isian dibatalkan; bukan pembina ditolak', "{$k1}/{$k2}/{$k3}");

        // ---------- 7. Asrama ----------
        $this->newLine();
        $this->line('<comment>-- 7. Pengasuh asrama --</comment>');
        $izinAsrama = SchoolContext::run($a->id, fn () => app(BoardingService::class)->submit($guruMapel, $s1, 'pulang', '2026-12-19 08:00', '2026-12-20 17:00', 'Pulang akhir pekan'));
        $this->cek($izinAsrama->status === 'menunggu' && $outbox('izin_asrama_baru', $pengasuh->id) === 1 && $outbox('izin_asrama_baru', $musyrif->id) === 0,
            '7.1 Izin asrama baru: pengasuh asramanya diberi tahu');
        [$k1, $j1] = $this->my($pengasuh, 'GET', 'boarding-leaves');
        [$k2, $j2] = $this->my($guruWali, 'GET', 'boarding-leaves');
        [$k3, $j3] = $this->my($musyrif, 'GET', 'boarding-leaves');
        $this->cek($k1 === 200 && count($j1['data'] ?? []) === 1 && $k2 === 200 && count($j2['data'] ?? []) === 0 && $k3 === 200 && count($j3['data'] ?? []) === 1,
            '7.2 Daftar izin asrama: pengasuh & musyrif melihat, guru lain tidak', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->my($guruWali, 'POST', "boarding-leaves/{$izinAsrama->id}/decide", ['approve' => true]);
        [$k2, $j2] = $this->my($pengasuh, 'POST', "boarding-leaves/{$izinAsrama->id}/decide", ['approve' => true]);
        $this->cek($k1 === 422 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'disetujui', '7.3 Izin asrama diputuskan pengasuh; guru lain ditolak', "{$k1}/{$k2}");

        Carbon::setTestNow(Carbon::parse('2026-12-19 08:05', 'Asia/Jakarta'));
        [$k1, $j1] = $this->my($pengasuh, 'POST', 'dormitory/movements', ['student_id' => $s1->id, 'direction' => 'keluar']);
        [$k2, $j2] = $this->my($pengasuh, 'GET', 'dormitory/outside');
        [$k3] = $this->my($pengasuh, 'POST', 'dormitory/movements', ['student_id' => $s3->id, 'direction' => 'keluar']);
        $this->cek($k1 === 201 && $k2 === 200 && count($j2['data'] ?? []) === 1 && (int) ($j2['data'][0]['student_id'] ?? 0) === $s1->id && $k3 === 422,
            '7.4 Catat santri keluar; daftar santri di luar; santri bukan asuhannya ditolak', "{$k1}/{$k2}/{$k3} " . ($j1['message'] ?? ''));
        Carbon::setTestNow(Carbon::parse('2026-12-20 18:00', 'Asia/Jakarta'));
        app(BoardingService::class)->markOverdue(null, $a->id);
        $this->cek($outbox('asrama_terlambat_pegawai', $pengasuh->id) === 1, '7.5 Santri belum kembali melewati batas: pengasuh diberi tahu');

        // ---------- 8. Pengiriman ----------
        $this->newLine();
        $this->line('<comment>-- 8. Pengiriman ke HP pegawai (FCM palsu) --</comment>');
        DB::table('users')->where('id', $pengasuh->id)->update(['fcm_token' => 'hp-pengasuh-s4d']);
        DB::table('users')->where('id', $guruWali->id)->update(['fcm_token' => 'hp-walikelas-s4d']);
        $this->palsu->tidakBerlaku = ['hp-walikelas-s4d'];
        $h = $push->kirim(500);
        $kePengasuh = collect($this->palsu->terkirim)->where('token', 'hp-pengasuh-s4d');
        $notif = AppNotification::where('user_id', $pengasuh->id)->where('category', 'school')->get();
        $this->cek($kePengasuh->count() === 2 && $notif->count() === 2 && $notif->every(fn ($n) => $n->push_status === 'sent')
            && DB::table('users')->where('id', $guruWali->id)->value('fcm_token') === null && $h['token_dibuang'] >= 1
            && PushOutbox::where('status', 'menunggu')->doesntExist(),
            '8.1 Terkirim ke HP pengasuh (token login company yang sama); token tidak berlaku dikosongkan; antrean habis', json_encode($h));
        $data = $kePengasuh->first()['data'] ?? [];
        $this->cek(($data['category'] ?? '') === 'school' && (int) ($data['notification_id'] ?? 0) > 0 && in_array($data['action'] ?? '', ['school_boarding_leave_review'], true),
            '8.2 Data push memakai format notifikasi aplikasi', json_encode($data));
        [$k, $j] = $this->http($this->tok($pengasuh), 'GET', '/api/notifications', ['category' => 'school']);
        $this->cek($k === 200 && count($j['data']['data'] ?? []) === 2, '8.3 Kotak masuk pengasuh (GET /api/notifications) berisi 2 notifikasi sekolah', (string) $k);

        DB::table('companies')->where('id', $a->id)->update(['is_active' => false]);
        [$k] = $this->my($guruWali, 'GET', 'profile');
        DB::table('companies')->where('id', $a->id)->update(['is_active' => true]);
        $this->cek($k === 403, '8.4 Sekolah dinonaktifkan: API pegawai terkunci (403)', (string) $k);
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function pasangPengirimPalsu(): void
    {
        $this->palsu = new class(app(FcmService::class)) extends GuardianPushSender {
            public array $terkirim = [];
            public array $tidakBerlaku = [];

            public function siap(): bool
            {
                return true;
            }

            public function kirim(string $token, string $judul, string $isi, array $data): array
            {
                if (in_array($token, $this->tidakBerlaku, true)) {
                    return ['ok' => false, 'invalid_token' => true, 'error' => 'UNREGISTERED'];
                }
                $this->terkirim[] = ['token' => $token, 'judul' => $judul, 'data' => $data];

                return ['ok' => true, 'invalid_token' => false, 'error' => null];
            }
        };
        app()->instance(GuardianPushSender::class, $this->palsu);
    }

    private function tok(User $u): string
    {
        return $this->token[$u->id] ??= $u->createToken('uji-s4d')->plainTextToken;
    }

    /** @return array{0: int, 1: array} */
    private function my(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->http($this->tok($u), $metode, '/api/school/v1/my/' . ltrim($url, '/'), $isi);
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.6'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $req = Request::create($url, $metode, $isi, [], [], $server);
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        SchoolContext::clear();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function lembaga(string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-s4d-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S4d',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '07:00',
            'time_out'    => '15:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => 'school',
            'is_boarding' => true,
            'is_active'   => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s4d-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-s4d'),
        ])->save();

        return $user->fresh();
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
