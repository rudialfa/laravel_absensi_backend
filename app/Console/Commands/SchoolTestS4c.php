<?php

namespace App\Console\Commands;

use App\Events\School\AttendanceRecorded;
use App\Models\AppNotification;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\GuardianDevice;
use App\Models\School\PushOutbox;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\FcmService;
use App\Services\School\AnnouncementService;
use App\Services\School\AttendanceService;
use App\Services\School\GuardianActivationService;
use App\Services\School\GuardianPushSender;
use App\Services\School\GuardianPushService;
use App\Services\School\LeaveRequestService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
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
 * Tahap S4c: uji API wali murid + notifikasi push wali, lewat HTTP sungguhan dengan token Sanctum asli.
 * Push FCM diganti pengirim PALSU (tidak ada notifikasi sungguhan yang terkirim ke HP mana pun).
 *
 *   php artisan school:test-s4c        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS4c extends Command
{
    protected $signature = 'school:test-s4c';

    protected $description = 'Tahap S4c: uji API wali murid & notifikasi push wali (FCM palsu) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units',
        'academic_years', 'semesters', 'school_classes', 'students', 'student_class_histories', 'guardians', 'guardian_student',
        'student_attendances', 'student_leave_requests', 'boarding_leaves', 'school_announcements', 'school_announcement_recipients',
        'school_point_thresholds', 'school_point_threshold_hits', 'app_notifications', 'school_guardian_devices', 'school_push_outbox',
        'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    private ?object $palsu = null;

    public function handle(): int
    {
        $this->info('=== Uji tahap S4c: API wali murid & notifikasi push ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Push memakai pengirim palsu.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasTable('school_guardian_devices') && Schema::hasTable('school_push_outbox'), 'Tabel school_guardian_devices & school_push_outbox ada (migrasi S4c)');
        $this->cek(Route::has('wali.login') && Route::has('wali.activate') && Route::has('wali.child.leaves.store') && Route::has('wali.announcements.read'),
            'Route /api/wali/v1 terdaftar');
        $this->cek(Event::hasListeners(AttendanceRecorded::class) && Event::hasListeners(\App\Events\School\LeaveRequestDecided::class)
            && Event::hasListeners(\App\Events\School\BoardingLeaveOverdue::class), 'Listener notifikasi wali terpasang');
        $terjadwal = collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'school:push'));
        $this->cek($terjadwal, 'school:push terjadwal tiap menit');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        // Pembatas login memakai cache array selama uji (batas yang sudah terdaftar, mis. "wali-auth", tetap dipakai)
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
        Carbon::setTestNow(Carbon::parse('2026-12-15 07:30', 'Asia/Jakarta'));
        $hariIni = '2026-12-15';

        $paket = SubscriptionPlan::create([
            'name' => 'UJI S4c Paket', 'slug' => 'uji-s4c-' . Str::lower(Str::random(8)), 'description' => 'Paket uji S4c',
            'duration_days' => 30, 'price' => 100000, 'is_free' => false, 'company_type' => 'school', 'is_popular' => false, 'is_active' => true, 'sort_order' => 254,
        ]);
        $a = $this->lembaga('UJI S4c Sekolah A');
        $b = $this->lembaga('UJI S4c Sekolah B');
        $c = $this->lembaga('UJI S4c Sekolah C (belum langganan)');
        foreach ([$a, $b] as $s) {
            CompanySubscription::create(['company_id' => $s->id, 'plan_id' => $paket->id, 'status' => 'active',
                'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => false]);
        }
        $adminA = $this->buatUser($a->id, 'admin', 'Admin A S4c');
        $unitA = (int) SchoolUnit::forSchool($a->id)->value('id');
        $unitB = (int) SchoolUnit::forSchool($b->id)->value('id');
        $unitC = (int) SchoolUnit::forSchool($c->id)->value('id');
        DB::table('school_units')->whereIn('id', [$unitA, $unitB, $unitC])->update(['timezone' => 'Asia/Jakarta',
            'notify_guardian_check_in' => true, 'notify_guardian_check_out' => true, 'notify_guardian_late' => true, 'notify_guardian_absent' => true]);

        $hpAyah = '081234500401';
        $hpIbu = '081234500402';
        [$s1, $s2, $s3, $s4, $gAyahA, $gIbuA, $gLain] = SchoolContext::run($a->id, function () use ($unitA, $hpAyah, $hpIbu) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => false])->save();
            $tahun->activate();
            $sem = new Semester();
            $sem->forceFill(['academic_year_id' => $tahun->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-31', 'is_active' => false])->save();
            $sem->activate();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unitA, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['S4C-01', 'Ahmad Uji', 'L'], ['S4C-02', 'Budi Uji', 'L'], ['S4C-03', 'Citra Uji', 'P'], ['S4C-04', 'Dewi Uji', 'P']] as [$nis, $nama, $jk]) {
                $s = Student::create(['school_unit_id' => $unitA, 'nis' => $nis, 'name' => $nama, 'gender' => $jk]);
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-07-13'));
                $siswa[] = $s->fresh();
            }
            $ayah = new Guardian();
            $ayah->fill(['name' => 'Ayah Uji S4c', 'phone' => $hpAyah])->save();
            $ayah->linkStudent($siswa[0], 'ayah', true, true);
            $ayah->linkStudent($siswa[1], 'ayah', false, false); // Budi: notifikasi dimatikan
            $ayah->linkStudent($siswa[2], 'ayah', false, true);
            $ibu = new Guardian();
            $ibu->fill(['name' => 'Ibu Uji S4c', 'phone' => $hpIbu])->save();
            $ibu->linkStudent($siswa[0], 'ibu', false, true);
            $lain = new Guardian(); // wali Dewi, belum aktivasi
            $lain->fill(['name' => 'Wali Dewi S4c', 'phone' => '081234500409'])->save();
            $lain->linkStudent($siswa[3], 'wali', true, true);

            return [...$siswa, $ayah, $ibu, $lain];
        });
        [$sB, $gB] = SchoolContext::run($b->id, function () use ($unitB) {
            $s = Student::create(['school_unit_id' => $unitB, 'nis' => 'S4C-B01', 'name' => 'Siswa Sekolah B', 'gender' => 'L']);
            $g = new Guardian();
            $g->fill(['name' => 'Wali B S4c', 'phone' => '081234500499'])->save();
            $g->linkStudent($s, 'ayah', true, true);

            return [$s, $g];
        });
        [$sC, $gAyahC] = SchoolContext::run($c->id, function () use ($unitC, $hpAyah) {
            $s = Student::create(['school_unit_id' => $unitC, 'nis' => 'S4C-C01', 'name' => 'Eka Uji (Sekolah C)', 'gender' => 'L']);
            $g = new Guardian();
            $g->fill(['name' => 'Ayah Uji S4c', 'phone' => $hpAyah])->save();
            $g->linkStudent($s, 'ayah', true, true);

            return [$s, $g];
        });
        $aktivasi = app(GuardianActivationService::class);

        // ---------- 1. Aktivasi & login ----------
        $this->line('<comment>-- 1. Aktivasi & login wali --</comment>');
        $kode = SchoolContext::run($a->id, fn () => $aktivasi->issueCode($gAyahA));
        [$k1] = $this->wali(null, 'POST', 'activate', ['phone' => $hpAyah, 'code' => 'SALAH123', 'password' => 'rahasia-ayah-1', 'password_confirmation' => 'rahasia-ayah-1']);
        [$k2] = $this->wali(null, 'POST', 'activate', ['phone' => $hpAyah, 'code' => $kode, 'password' => 'pendek', 'password_confirmation' => 'pendek']);
        $this->cek($k1 === 422 && $k2 === 422 && Guardian::withoutGlobalScope('school')->find($gAyahA->id)->user_id === null,
            '1.1 Kode salah / password terlalu pendek: ditolak, wali belum aktif', "{$k1}/{$k2}");
        [$k, $j] = $this->wali(null, 'POST', 'activate', ['phone' => '0812-3450-0401', 'code' => strtolower($kode), 'password' => 'rahasia-ayah-1',
            'password_confirmation' => 'rahasia-ayah-1', 'device_name' => 'HP Ayah']);
        $tokAyah1 = (string) ($j['data']['token'] ?? '');
        $ayah = User::where('phone', '6281234500401')->where('role', 'wali')->whereNull('company_id')->first();
        $this->cek($k === 201 && $tokAyah1 !== '' && $ayah && count($j['data']['children'] ?? []) === 3 && ($j['data']['context']['dashboard'] ?? '') === 'school.wali',
            '1.2 Aktivasi berhasil: akun wali global dibuat, token diberikan, 3 anak terlihat', "{$k} " . ($j['message'] ?? ''));
        $this->cek(!isset($j['data']['user']['email']) && !isset($j['data']['user']['password']), '1.3 Data akun yang dikirim tidak memuat email/password');

        $kodeC = SchoolContext::run($c->id, fn () => $aktivasi->issueCode($gAyahC));
        [$k1, $j1] = $this->wali(null, 'POST', 'activate', ['phone' => $hpAyah, 'code' => $kodeC, 'password' => 'password-baru-lain', 'password_confirmation' => 'password-baru-lain']);
        [$k2, $j2] = $this->wali(null, 'POST', 'activate', ['phone' => $hpAyah, 'code' => $kodeC, 'password' => 'rahasia-ayah-1']);
        $anakC = collect($j2['data']['children'] ?? [])->firstWhere('id', $sC->id);
        $this->cek($k1 === 422 && ($j1['code'] ?? '') === 'AKUN_SUDAH_ADA' && $k2 === 201 && count($j2['data']['children'] ?? []) === 4
            && ($anakC['locked'] ?? false) === true && User::where('phone', '6281234500401')->where('role', 'wali')->count() === 1,
            '1.4 Anak di sekolah lain: memakai akun yang sama (password lama wajib), sekolah C tampil terkunci', "{$k1}/{$k2}");
        $tokAyah1b = (string) ($j2['data']['token'] ?? '');

        [$k1] = $this->wali(null, 'POST', 'login', ['phone' => $hpAyah, 'password' => 'salah-sekali']);
        [$k2, $j2] = $this->wali(null, 'POST', 'login', ['phone' => '+62 812-3450-0401', 'password' => 'rahasia-ayah-1', 'device_name' => 'Tablet']);
        $tokAyah2 = (string) ($j2['data']['token'] ?? '');
        [$k3] = $this->wali($tokAyah1, 'GET', 'me');
        $this->cek($k1 === 401 && $k2 === 200 && $tokAyah2 !== '' && $k3 === 200, '1.5 Login dengan nomor HP: password salah ditolak; login HP kedua TIDAK mengeluarkan HP pertama', "{$k1}/{$k2}/{$k3}");

        $tokAdmin = $adminA->createToken('uji-s4c')->plainTextToken;
        [$k1, $j1] = $this->wali($tokAdmin, 'GET', 'me');
        [$k2] = $this->wali(null, 'GET', 'me');
        $this->cek($k1 === 403 && ($j1['code'] ?? '') === 'BUKAN_WALI' && $k2 === 401, '1.6 Akun sekolah/perusahaan tidak bisa memakai API wali; tanpa token 401', "{$k1}/{$k2}");

        $kode429 = 0;
        for ($i = 0; $i < 11; $i++) {
            [$kode429] = $this->wali(null, 'POST', 'login', ['phone' => '081234500777', 'password' => 'coba-' . $i], false);
        }
        Cache::store('array')->flush();
        $this->cek($kode429 === 429, '1.7 Login salah berulang (11x/menit) dibatasi: 429', (string) $kode429);

        $kodeIbu = SchoolContext::run($a->id, fn () => $aktivasi->issueCode($gIbuA));
        [$k, $j] = $this->wali(null, 'POST', 'activate', ['phone' => $hpIbu, 'code' => $kodeIbu, 'password' => 'rahasia-ibu-1', 'password_confirmation' => 'rahasia-ibu-1']);
        $tokIbu = (string) ($j['data']['token'] ?? '');
        $ibu = User::where('phone', '6281234500402')->where('role', 'wali')->first();
        $this->cek($k === 201 && $ibu && count($j['data']['children'] ?? []) === 1, '1.8 Ibu aktivasi akun sendiri: 1 anak (Ahmad)', (string) $k);

        // ---------- 2. Akses data anak ----------
        $this->newLine();
        $this->line('<comment>-- 2. Data anak --</comment>');
        [$k1, $j1] = $this->wali($tokAyah1, 'GET', "children/{$s1->id}/attendance/today");
        [$k2] = $this->wali($tokAyah1, 'GET', "children/{$sB->id}/attendance/today");
        [$k3] = $this->wali($tokIbu, 'GET', "children/{$s3->id}/attendance/today");
        $this->cek($k1 === 200 && is_array($j1['data'] ?? null) && array_key_exists('attendance', $j1['data']) && $j1['data']['attendance'] === null && $k2 === 404 && $k3 === 404,
            '2.1 Absen hari ini anak sendiri terbaca; anak orang lain / sekolah lain: 404', "{$k1}/{$k2}/{$k3}");
        [$k, $j] = $this->wali($tokAyah1, 'GET', "children/{$sC->id}/attendance/today");
        $this->cek($k === 402 && ($j['code'] ?? '') === 'subscription_locked', '2.2 Anak di sekolah yang belum berlangganan: 402 terkunci (hanya anak itu)', (string) $k);

        // ---------- 3. HP terdaftar ----------
        $this->newLine();
        $this->line('<comment>-- 3. HP untuk notifikasi --</comment>');
        [$k1] = $this->wali($tokAyah1, 'POST', 'devices', ['fcm_token' => 'hp-ayah-1', 'platform' => 'android', 'device_name' => 'HP Ayah']);
        [$k2] = $this->wali($tokAyah2, 'POST', 'devices', ['fcm_token' => 'hp-ayah-2', 'platform' => 'android']);
        [$k3] = $this->wali($tokIbu, 'POST', 'devices', ['fcm_token' => 'hp-ibu', 'platform' => 'ios']);
        $this->wali($tokAyah1, 'POST', 'devices', ['fcm_token' => 'hp-bergantian']);
        $this->wali($tokIbu, 'POST', 'devices', ['fcm_token' => 'hp-bergantian']);
        $pindah = GuardianDevice::where('fcm_token', 'hp-bergantian')->get();
        $this->cek($k1 === 200 && $k2 === 200 && $k3 === 200 && GuardianDevice::where('user_id', $ayah->id)->count() === 2
            && $pindah->count() === 1 && (int) $pindah->first()->user_id === (int) $ibu->id,
            '3.1 Ayah 2 HP, ibu 1 HP; satu HP hanya untuk satu akun (pindah ke akun terakhir)', "{$k1}/{$k2}/{$k3}");
        [$k] = $this->wali($tokIbu, 'DELETE', 'devices', ['fcm_token' => 'hp-bergantian']);
        $this->cek($k === 200 && GuardianDevice::where('fcm_token', 'hp-bergantian')->doesntExist(), '3.2 HP dilepas dari notifikasi', (string) $k);

        // ---------- 4. Notifikasi absen ----------
        $this->newLine();
        $this->line('<comment>-- 4. Notifikasi tap masuk / pulang --</comment>');
        $absen = SchoolContext::run($a->id, function () use ($s1, $unitA, $hariIni) {
            $x = new StudentAttendance();
            $x->forceFill(['company_id' => $s1->company_id, 'school_unit_id' => $unitA, 'student_id' => $s1->id, 'school_class_id' => $s1->current_class_id,
                'date' => $hariIni, 'status' => 'terlambat', 'late_minutes' => 12, 'check_in_at' => "{$hariIni} 07:12:00", 'source' => 'rfid'])->save();

            return $x;
        });
        event(new AttendanceRecorded('siswa', $absen->id, 'masuk', false));
        event(new AttendanceRecorded('siswa', $absen->id, 'masuk', false));
        $telat = PushOutbox::where('kind', 'terlambat')->where('student_id', $s1->id)->get();
        $this->cek($telat->count() === 2 && $telat->pluck('user_id')->sort()->values()->all() === collect([$ayah->id, $ibu->id])->sort()->values()->all()
            && str_contains((string) $telat->first()->body, '12 menit'),
            '4.1 Siswa terlambat: ayah & ibu masing-masing 1 notifikasi (kejadian ganda tidak dobel)', (string) $telat->count());

        $absenBudi = SchoolContext::run($a->id, function () use ($s2, $unitA, $hariIni) {
            $x = new StudentAttendance();
            $x->forceFill(['company_id' => $s2->company_id, 'school_unit_id' => $unitA, 'student_id' => $s2->id, 'date' => $hariIni,
                'status' => 'hadir', 'check_in_at' => "{$hariIni} 06:50:00", 'source' => 'rfid'])->save();

            return $x;
        });
        event(new AttendanceRecorded('siswa', $absenBudi->id, 'masuk', false));
        $this->cek(PushOutbox::where('student_id', $s2->id)->doesntExist(), '4.2 Anak yang notifikasinya dimatikan wali: tidak ada notifikasi');

        DB::table('school_units')->where('id', $unitA)->update(['notify_guardian_check_out' => false]);
        $absen->forceFill(['check_out_at' => "{$hariIni} 14:05:00"])->save();
        event(new AttendanceRecorded('siswa', $absen->id, 'pulang', false));
        $mati = PushOutbox::where('kind', 'absen_pulang')->count();
        DB::table('school_units')->where('id', $unitA)->update(['notify_guardian_check_out' => true]);
        event(new AttendanceRecorded('siswa', $absen->id, 'pulang', false));
        $this->cek($mati === 0 && PushOutbox::where('kind', 'absen_pulang')->count() === 2, '4.3 Tap pulang ikut setelan unit (mati: tidak ada; nyala: ayah & ibu)', "{$mati}");

        $kemarin = SchoolContext::run($a->id, function () use ($s3, $unitA) {
            $x = new StudentAttendance();
            $x->forceFill(['company_id' => $s3->company_id, 'school_unit_id' => $unitA, 'student_id' => $s3->id, 'date' => '2026-12-14',
                'status' => 'hadir', 'check_in_at' => '2026-12-14 06:55:00', 'source' => 'rfid', 'check_in_offline' => true])->save();

            return $x;
        });
        event(new AttendanceRecorded('siswa', $kemarin->id, 'masuk', true));
        $this->cek(PushOutbox::where('student_id', $s3->id)->doesntExist(), '4.4 Tap offline tanggal kemarin yang baru tersinkron: tidak dikabarkan');

        // ---------- 5. Pengiriman ----------
        $this->newLine();
        $this->line('<comment>-- 5. Pengiriman push (FCM palsu) --</comment>');
        $push = app(GuardianPushService::class);
        $this->palsu->tidakBerlaku = ['hp-ayah-2'];
        $h = $push->kirim();
        $kirimAyah1 = collect($this->palsu->terkirim)->where('token', 'hp-ayah-1');
        $this->cek($h['diproses'] === 4 && $h['terkirim'] === 4 && $h['token_dibuang'] >= 1 && GuardianDevice::where('fcm_token', 'hp-ayah-2')->doesntExist()
            && $kirimAyah1->count() === 2 && collect($this->palsu->terkirim)->where('token', 'hp-ibu')->count() === 2,
            '5.1 4 notifikasi terkirim ke semua HP; token yang tidak berlaku dibuang otomatis', json_encode($h));
        $data = $kirimAyah1->first()['data'] ?? [];
        $this->cek(($data['category'] ?? '') === 'school' && ($data['action'] ?? '') === 'school_attendance' && (int) ($data['student_id'] ?? 0) === $s1->id
            && (int) ($data['notification_id'] ?? 0) > 0 && str_starts_with((string) ($data['type'] ?? ''), 'school.'),
            '5.2 Isi data push mengikuti format notifikasi aplikasi (type, category, action, notification_id)', json_encode($data));
        [$k, $j] = $this->http($tokAyah1, 'GET', '/api/notifications', ['category' => 'school']);
        $inbox = $j['data']['data'] ?? [];
        $this->cek($k === 200 && count($inbox) === 2 && AppNotification::where('user_id', $ayah->id)->where('push_status', 'sent')->count() === 2,
            '5.3 Kotak masuk wali (GET /api/notifications yang sudah ada) berisi 2 notifikasi sekolah', "{$k} " . count($inbox));

        $this->palsu->error = ['hp-ibu'];
        $o = PushOutbox::create(['company_id' => $a->id, 'user_id' => $ibu->id, 'student_id' => $s1->id, 'kind' => 'absen_masuk', 'dedupe_key' => 'uji-s4c-ulang',
            'title' => 'Uji ulang', 'body' => 'Uji kirim ulang', 'status' => 'menunggu', 'available_at' => now()]);
        $h1 = $push->kirim();
        $o->refresh();
        $tunda = $o->status === 'menunggu' && $o->attempts === 1 && $o->available_at->gt(now());
        $h2 = $push->kirim();
        Carbon::setTestNow(now()->addMinutes(3));
        $this->palsu->error = [];
        $h3 = $push->kirim();
        $o->refresh();
        $this->cek($tunda && $h2['diproses'] === 0 && $h3['terkirim'] === 1 && $o->status === 'terkirim'
            && AppNotification::where('user_id', $ibu->id)->where('title', 'Uji ulang')->count() === 1,
            '5.4 Gagal sementara: dicoba ulang setelah jeda, kotak masuk tidak dobel', json_encode([$h1, $h2, $h3]));

        $this->palsu->siap = false;
        $o2 = PushOutbox::create(['company_id' => $a->id, 'user_id' => $ibu->id, 'kind' => 'absen_masuk', 'dedupe_key' => 'uji-s4c-fcm-mati',
            'title' => 'Uji FCM mati', 'body' => 'x', 'status' => 'menunggu', 'available_at' => now()]);
        $h = $push->kirim();
        $this->palsu->siap = true;
        $this->cek(!$h['fcm_siap'] && $o2->fresh()->status === 'menunggu', '5.5 FCM belum diatur: antrean tetap menunggu (tidak hilang)');
        $push->kirim();

        // ---------- 6. Izin ----------
        $this->newLine();
        $this->line('<comment>-- 6. Izin dari wali --</comment>');
        [$k, $j] = $this->wali($tokAyah1, 'POST', "children/{$s1->id}/leaves", ['type' => 'sakit', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16', 'reason' => 'Demam']);
        $izin1 = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['status'] ?? '') === 'menunggu' && ($j['data']['mine'] ?? false) === true
            && StudentLeaveRequest::withoutGlobalScope('school')->find($izin1)?->submitted_as === 'wali',
            '6.1 Wali mengajukan izin sakit: menunggu persetujuan', "{$k} " . ($j['message'] ?? ''));
        [$k1] = $this->wali($tokAyah1, 'POST', "children/{$sC->id}/leaves", ['type' => 'izin', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16', 'reason' => 'Acara']);
        [$k2] = $this->wali($tokAyah1, 'POST', "children/{$s1->id}/leaves", ['type' => 'izin', 'start_date' => '2026-12-16', 'end_date' => '2026-12-16', 'reason' => 'Bentrok']);
        $this->cek($k1 === 402 && $k2 === 422, '6.2 Ditolak: anak di sekolah terkunci (402), tanggal bertabrakan (422)', "{$k1}/{$k2}");

        $sebelumIzin = PushOutbox::where('kind', 'izin')->count();
        SchoolContext::run($a->id, fn () => app(LeaveRequestService::class)->decideStudentLeave($adminA, StudentLeaveRequest::find($izin1), true, 'Semoga lekas sembuh'));
        $this->cek(PushOutbox::where('kind', 'izin')->count() === $sebelumIzin + 2, '6.3 Izin disetujui sekolah: ayah & ibu diberi tahu');

        [, $j] = $this->wali($tokIbu, 'POST', "children/{$s1->id}/leaves", ['type' => 'izin', 'start_date' => '2026-12-18', 'end_date' => '2026-12-18', 'reason' => 'Acara keluarga']);
        $izinIbu = (int) ($j['data']['id'] ?? 0);
        [$k1] = $this->wali($tokAyah1, 'POST', "children/{$s1->id}/leaves/{$izinIbu}/cancel");
        $sebelumIzin = PushOutbox::where('kind', 'izin')->count();
        [$k2, $j2] = $this->wali($tokIbu, 'POST', "children/{$s1->id}/leaves/{$izinIbu}/cancel");
        $baru = PushOutbox::where('kind', 'izin')->where('dedupe_key', 'like', "izin:{$izinIbu}:dibatalkan%")->get();
        $this->cek($k1 === 422 && $k2 === 200 && ($j2['data']['status'] ?? '') === 'dibatalkan' && $baru->count() === 1 && (int) $baru->first()->user_id === (int) $ayah->id,
            '6.4 Izin hanya dibatalkan oleh pengajunya; yang lain (ayah) diberi tahu, yang membatalkan tidak', "{$k1}/{$k2}/" . $baru->count());
        [$k, $j] = $this->wali($tokAyah1, 'GET', "children/{$s1->id}/leaves");
        $this->cek($k === 200 && count($j['data'] ?? []) === 2, '6.5 Daftar izin anak', (string) $k);
        [$k1] = $this->wali($tokAyah1, 'GET', "children/{$s1->id}/boarding-leaves");
        [$k2, $j2] = $this->wali($tokAyah1, 'POST', "children/{$s1->id}/boarding-leaves", ['type' => 'pulang', 'depart_at' => '2026-12-19 08:00', 'return_due_at' => '2026-12-20 17:00', 'reason' => 'Pulang']);
        $this->cek($k1 === 200 && $k2 === 422, '6.6 Izin asrama: daftar terbaca; anak bukan penghuni asrama ditolak', "{$k1}/{$k2} " . ($j2['message'] ?? ''));

        // ---------- 7. Alpa, pengumuman, ambang poin ----------
        $this->newLine();
        $this->line('<comment>-- 7. Alpa, pengumuman, ambang poin --</comment>');
        $svcAbsen = app(AttendanceService::class);
        SchoolContext::run($a->id, function () use ($svcAbsen, $s3, $s4, $hariIni) {
            $svcAbsen->setStudentStatus($s3, $hariIni, 'alpa');
            $svcAbsen->setStudentStatus($s4, $hariIni, 'alpa'); // wali Dewi belum aktivasi
        });
        DB::table('school_units')->where('id', $unitA)->update(['notify_guardian_absent' => false]);
        $r0 = $push->kumpulkan();
        DB::table('school_units')->where('id', $unitA)->update(['notify_guardian_absent' => true]);
        $r1 = $push->kumpulkan();
        $r2 = $push->kumpulkan();
        $this->cek($r0['alpa'] === 0 && $r1['alpa'] === 1 && $r2['alpa'] === 0 && PushOutbox::where('kind', 'alpa')->where('user_id', $ayah->id)->count() === 1,
            '7.1 Alpa: hanya bila setelan unit menyala, hanya wali yang sudah aktivasi, sekali saja', json_encode([$r0, $r1, $r2]));

        $layanan = app(AnnouncementService::class);
        $p = $layanan->buat($adminA, ['title' => 'Libur akhir semester', 'body' => 'Libur mulai 22 Desember.', 'audience' => 'semua']);
        $layanan->terbitkan($p, $adminA);
        $r = $push->kumpulkan();
        $status = DB::table('school_announcement_recipients')->where('announcement_id', $p->id)->pluck('notify_status', 'guardian_id');
        $this->cek($r['pengumuman'] === 2 && ($status[$gAyahA->id] ?? '') === 'terkirim' && ($status[$gIbuA->id] ?? '') === 'terkirim' && ($status[$gLain->id] ?? '') === 'lewati',
            '7.2 Pengumuman terbit: ayah & ibu diantrekan, wali yang belum aktivasi dilewati', json_encode([$r, $status]));
        [$k1, $j1] = $this->wali($tokAyah1, 'GET', 'announcements');
        [$k2] = $this->wali($tokAyah1, 'POST', "announcements/{$p->id}/read");
        [, $j3] = $this->wali($tokAyah1, 'GET', 'announcements');
        [$k4] = $this->wali($tokAyah1, 'POST', 'announcements/999999999/read');
        $this->cek($k1 === 200 && (int) ($j1['data']['unread'] ?? -1) === 1 && $k2 === 200 && (int) ($j3['data']['unread'] ?? -1) === 0 && $k4 === 404,
            '7.3 Wali membaca pengumuman: belum dibaca 1 -> 0; pengumuman lain 404', "{$k1}/{$k2}/{$k4}");

        $ambang = DB::table('school_point_thresholds')->insertGetId(['company_id' => $a->id, 'points' => 50, 'name' => 'Peringatan uji', 'notify_guardian' => true, 'created_at' => now(), 'updated_at' => now()]);
        $hit = DB::table('school_point_threshold_hits')->insertGetId(['company_id' => $a->id, 'student_id' => $s1->id, 'threshold_id' => $ambang, 'period_key' => 'uji:1',
            'total_points' => 55, 'reached_at' => now(), 'notify_status' => 'menunggu', 'created_at' => now(), 'updated_at' => now()]);
        $r = $push->kumpulkan();
        $this->cek($r['poin'] === 2 && DB::table('school_point_threshold_hits')->where('id', $hit)->value('notify_status') === 'terkirim',
            '7.4 Ambang poin tercapai: ayah & ibu diberi tahu', json_encode($r));
        [$k, $j] = $this->wali($tokAyah1, 'GET', "children/{$s1->id}/points");
        [$k2, $j2] = $this->wali($tokAyah1, 'GET', "children/{$s1->id}/attendance", ['month' => '2026-12']);
        $this->cek($k === 200 && isset($j['data']['summary']['total']) && $k2 === 200 && (int) ($j2['data']['summary']['terlambat'] ?? 0) === 1,
            '7.5 Poin dan rekap absen bulanan anak terbaca', "{$k}/{$k2}");

        $h = $push->kirim();
        $this->cek($h['terkirim'] >= 5 && PushOutbox::where('status', 'menunggu')->doesntExist(), '7.6 Semua antrean terkirim', json_encode($h));

        // ---------- 8. Sekolah terkunci, keluar, ganti password ----------
        $this->newLine();
        $this->line('<comment>-- 8. Sekolah terkunci, logout, ganti password --</comment>');
        $absenC = SchoolContext::run($c->id, function () use ($sC, $unitC, $hariIni) {
            $x = new StudentAttendance();
            $x->forceFill(['company_id' => $sC->company_id, 'school_unit_id' => $unitC, 'student_id' => $sC->id, 'date' => $hariIni,
                'status' => 'hadir', 'check_in_at' => "{$hariIni} 06:45:00", 'source' => 'rfid'])->save();

            return $x;
        });
        event(new AttendanceRecorded('siswa', $absenC->id, 'masuk', false));
        $this->cek(PushOutbox::where('student_id', $sC->id)->doesntExist(), '8.1 Sekolah yang terkunci tidak mengirim notifikasi');

        [$k1] = $this->wali($tokIbu, 'POST', 'logout');
        [$k2] = $this->wali($tokIbu, 'GET', 'me');
        event(new AttendanceRecorded('siswa', $absen->id, 'masuk', false)); // sudah pernah -> tidak antre lagi
        PushOutbox::create(['company_id' => $a->id, 'user_id' => $ibu->id, 'student_id' => $s1->id, 'kind' => 'pengumuman', 'dedupe_key' => 'uji-s4c-tanpa-hp',
            'title' => 'Uji tanpa HP', 'body' => 'x', 'status' => 'menunggu', 'available_at' => now()]);
        $h = $push->kirim();
        $n = AppNotification::where('user_id', $ibu->id)->where('title', 'Uji tanpa HP')->first();
        $this->cek($k1 === 200 && $k2 === 401 && GuardianDevice::where('user_id', $ibu->id)->doesntExist() && $h['tanpa_hp'] === 1 && $n && $n->push_status === 'no_token',
            '8.2 Logout: token & HP ini dilepas; notifikasi tetap masuk kotak masuk walau tanpa HP', "{$k1}/{$k2} " . json_encode($h));

        [$k1] = $this->wali($tokAyah1, 'POST', 'password', ['current_password' => 'salah', 'password' => 'rahasia-ayah-2', 'password_confirmation' => 'rahasia-ayah-2']);
        [$k2, $j2] = $this->wali($tokAyah1, 'POST', 'password', ['current_password' => 'rahasia-ayah-1', 'password' => 'rahasia-ayah-2',
            'password_confirmation' => 'rahasia-ayah-2', 'logout_other_devices' => true]);
        [$k3] = $this->wali($tokAyah2, 'GET', 'me');
        [$k4] = $this->wali($tokAyah1, 'GET', 'me');
        [$k5] = $this->wali(null, 'POST', 'login', ['phone' => $hpAyah, 'password' => 'rahasia-ayah-1']);
        [$k6] = $this->wali(null, 'POST', 'login', ['phone' => $hpAyah, 'password' => 'rahasia-ayah-2']);
        $this->cek($k1 === 422 && $k2 === 200 && (int) ($j2['data']['other_sessions_closed'] ?? 0) >= 2 && $k3 === 401 && $k4 === 200 && $k5 === 401 && $k6 === 200,
            '8.3 Ganti password + keluarkan HP lain: sesi lain tertutup, password lama tidak berlaku', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}");
        $this->cek(GuardianDevice::where('user_id', $ayah->id)->pluck('fcm_token')->all() === ['hp-ayah-1'], '8.4 HP sesi yang ditutup ikut dilepas; HP sesi ini tetap');

        // ---------- 9. Pembersihan kotak keluar ----------
        $this->newLine();
        $this->line('<comment>-- 9. Pembersihan kotak keluar --</comment>');
        $total = PushOutbox::count();
        Carbon::setTestNow(now()->addDays(61));
        $hapus = $push->bersihkan();
        $this->cek($hapus === $total && PushOutbox::count() === 0, '9.1 Kotak keluar lebih dari 60 hari dibersihkan', "{$hapus}/{$total}");
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function pasangPengirimPalsu(): void
    {
        $this->palsu = new class(app(FcmService::class)) extends GuardianPushSender {
            public bool $siap = true;
            public array $terkirim = [];
            public array $tidakBerlaku = [];
            public array $error = [];

            public function siap(): bool
            {
                return $this->siap;
            }

            public function kirim(string $token, string $judul, string $isi, array $data): array
            {
                if (in_array($token, $this->tidakBerlaku, true)) {
                    return ['ok' => false, 'invalid_token' => true, 'error' => 'UNREGISTERED'];
                }
                if (in_array($token, $this->error, true)) {
                    return ['ok' => false, 'invalid_token' => false, 'error' => 'UNAVAILABLE'];
                }
                $this->terkirim[] = ['token' => $token, 'judul' => $judul, 'data' => $data];

                return ['ok' => true, 'invalid_token' => false, 'error' => null];
            }
        };
        app()->instance(GuardianPushSender::class, $this->palsu);
    }

    /** @return array{0: int, 1: array} */
    private function wali(?string $token, string $metode, string $url, array $isi = [], bool $flush = true): array
    {
        return $this->http($token, $metode, '/api/wali/v1/' . ltrim($url, '/'), $isi, $flush);
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = [], bool $flush = true): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.7'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $req = Request::create($url, $metode, $isi, [], [], $server);
        $res = app(HttpKernel::class)->handle($req);
        if ($flush) {
            Cache::store('array')->flush();
        }
        SchoolContext::clear();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function lembaga(string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-s4c-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S4c',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '07:00',
            'time_out'    => '15:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => 'school',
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
            'email'      => 'uji-s4c-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-s4c'),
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
