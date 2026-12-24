<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\GuardianActivationService;
use App\Support\SchoolContext;
use App\Support\Web\TenantHome;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C11: uji web wali murid - masuk & aktivasi dengan nomor HP (tanpa token aplikasi), anak saya, kehadiran,
 * poin, izin sekolah (lampiran, bentrok, batal), izin asrama (aturan API), pengumuman, ganti password,
 * sekolah terkunci per anak, pemisahan data & peran.
 *
 *   php artisan company:test-c11        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; lampiran uji dihapus.
 */
class CompanyTestC11 extends Command
{
    protected $signature = 'company:test-c11';

    protected $description = 'Tahap C11: uji web wali murid (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'semesters', 'school_classes',
        'students', 'student_class_histories', 'guardians', 'guardian_student', 'student_attendances', 'student_leave_requests', 'school_violation_types',
        'school_student_points', 'school_point_threshold_hits', 'school_announcements', 'school_announcement_recipients', 'personal_access_tokens',
        'school_audit_logs', 'audit_logs'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    /** @var array<int, string> */
    private array $berkasLokal = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C11: web wali murid ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['wali.web.login.form', 'wali.web.login', 'wali.web.activate.form', 'wali.web.activate', 'wali.web.home', 'wali.web.child', 'wali.web.child.points',
            'wali.web.child.leaves', 'wali.web.child.leaves.store', 'wali.web.child.leaves.cancel', 'wali.web.child.boarding', 'wali.web.child.boarding.store',
            'wali.web.child.boarding.cancel', 'wali.web.announcements', 'wali.web.announcements.read', 'wali.web.account', 'wali.web.account.password', 'wali.web.logout'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web C11 terdaftar (18: masuk, aktivasi, anak, poin, izin, izin asrama, pengumuman, akun, keluar)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('wali.web.home')?->gatherMiddleware() ?? [];
        $mwMasuk = Route::getRoutes()->getByName('wali.web.login')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\WaliWeb::class, $mw, true) && in_array('web', $mw, true) && in_array('throttle:10,1', $mwMasuk, true),
            'Halaman wali memakai penjaga WaliWeb; masuk & aktivasi dibatasi 10x / menit', implode(', ', $mw));
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfig = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));
        app()->instance(\App\Http\Middleware\VerifyCsrfToken::class, new class(app(), app('encrypter')) extends \App\Http\Middleware\VerifyCsrfToken {
            public function handle($request, \Closure $next)
            {
                return $next($request);
            }
        });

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
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach ($this->sementara as $f) {
                @unlink($f);
            }
            foreach ($this->berkasLokal as $f) {
                Storage::disk('local')->delete($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_values(array_filter($this->berkasLokal, fn ($f) => Storage::disk('local')->exists($f)));
        $this->cek(! $sisa, 'Lampiran izin uji sudah dihapus dari storage', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Jakarta')->setTimezone($tz)); // Senin

        $plan = SubscriptionPlan::create([
            'name' => 'UJI C11 Sekolah', 'slug' => 'uji-c11-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C11', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI C11 SD Wali', 'school');
        $y = $this->lembaga('UJI C11 SD Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin C11');
        $guru = $this->buatUser($x->id, 'guru', 'Pak Guru Rahasia C11');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        [$sA, $sB, $jenis, $gX, $kode] = SchoolContext::run($x->id, function () use ($unitX, $guru) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $sm = new Semester();
            $sm->forceFill(['academic_year_id' => $t->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true])->save();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru->id, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['C11-001', 'Andi Asrama C11', true], ['C11-002', 'Budi Harian C11', false]] as [$nis, $nm, $asrama]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nm, 'gender' => 'L', 'status' => 'aktif', 'is_boarding' => $asrama])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
                $siswa[] = $s->fresh();
            }
            $v = new ViolationType();
            $v->forceFill(['school_unit_id' => $unitX->id, 'name' => 'Tidak bawa buku C11', 'category' => 'pelanggaran', 'points' => 5, 'is_active' => true])->save();
            foreach ([['2026-12-21', 'terlambat', 12, '2026-12-21 07:12:00'], ['2026-12-18', 'hadir', 0, '2026-12-18 06:50:00']] as [$tgl, $st, $mnt, $jam]) {
                $a = new StudentAttendance();
                $a->forceFill(['school_unit_id' => $unitX->id, 'student_id' => $siswa[0]->id, 'school_class_id' => $k->id, 'date' => $tgl,
                    'status' => $st, 'late_minutes' => $mnt, 'check_in_at' => $jam, 'source' => 'manual'])->save();
            }
            $g = new Guardian();
            $g->fill(['name' => 'Bu Wali C11', 'phone' => '0812-9999-0101'])->save();
            $g->linkStudent($siswa[0], 'ibu', true, true);
            $g->linkStudent($siswa[1], 'ibu', false, true);
            $kode = app(GuardianActivationService::class)->issueCode($g);

            return [$siswa[0], $siswa[1], $v, $g->fresh(), $kode];
        });
        $sC = SchoolContext::run($y->id, function () use ($y) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'C11Y-001', 'name' => 'Citra Orang Lain C11', 'gender' => 'P', 'status' => 'aktif'])->save();
            $g = new Guardian();
            $g->fill(['name' => 'Wali Lain C11', 'phone' => '0812-9999-0202'])->save();
            $g->linkStudent($s, 'ayah', true, true);

            return $s;
        });
        $this->web($guru, 'POST', '/sekolah/saya/siswa/' . $sA->id . '/poin', ['violation_type_id' => $jenis->id, 'date' => '', 'notes' => '']);
        $okPoinGuru = (string) $this->flash('success');
        $p1 = DB::table('school_announcements')->insertGetId(['company_id' => $x->id, 'title' => 'Libur Natal C11', 'body' => "Sekolah libur 24-26 Desember.\nMasuk lagi 29 Desember.",
            'audience' => 'semua', 'publish_at' => now()->subHour(), 'status' => 'terbit', 'published_at' => now()->subHour(), 'created_by' => $adm->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('school_announcements')->insert(['company_id' => $x->id, 'title' => 'Rapat Guru C11', 'body' => 'Khusus guru.', 'audience' => 'semua',
            'publish_at' => now()->subHour(), 'status' => 'terbit', 'published_at' => now()->subHour(), 'created_by' => $adm->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('school_announcement_recipients')->insert(['company_id' => $x->id, 'announcement_id' => $p1, 'guardian_id' => $gX->id, 'student_id' => $sA->id,
            'notify_status' => 'lewati', 'created_at' => now(), 'updated_at' => now()]);

        // ---------- 1. Masuk & aktivasi ----------
        $this->line('<comment>-- 1. Masuk & aktivasi wali (nomor HP) --</comment>');
        [$k1, , $l1] = $this->tamu('GET', '/wali');
        [$k2, $h2] = $this->tamu('GET', '/wali/masuk');
        [$k3, $h3] = $this->tamu('GET', '/login');
        [$k4, $h4] = $this->tamu('GET', '/wali/aktivasi');
        $this->cek($k1 === 302 && str_ends_with($l1, '/wali/masuk') && $k2 === 200 && str_contains($h2, 'Nomor HP') && str_contains($h2, route('wali.web.activate.form'))
            && $k3 === 200 && str_contains($h3, route('wali.web.login.form')) && $k4 === 200 && str_contains($h4, 'Kode aktivasi'),
            '1.1 Tamu diarahkan ke halaman masuk wali; halaman login biasa menautkan "Masuk dengan nomor HP"; halaman aktivasi tampil', "{$k1}/{$k2}/{$k3}/{$k4}");

        $token0 = DB::table('personal_access_tokens')->count();
        [, , , $id1] = $this->tamu('POST', '/wali/aktivasi', ['phone' => '081299990101', 'code' => 'ZZZZZZZZ', 'password' => 'rahasia-c11-ok', 'password_confirmation' => 'rahasia-c11-ok']);
        $errKode = (string) $this->flash('error');
        [, , , $id2] = $this->tamu('POST', '/wali/aktivasi', ['phone' => '081299990101', 'code' => $kode, 'password' => 'pendek', 'password_confirmation' => 'pendek']);
        $errPendek = $this->flash('errors');
        [$k3, , $l3, $id3] = $this->tamu('POST', '/wali/aktivasi', ['phone' => '0812 9999 0101', 'code' => strtolower(substr($kode, 0, 4) . '-' . substr($kode, 4)),
            'password' => 'rahasia-c11-ok', 'password_confirmation' => 'rahasia-c11-ok']);
        $okAktif = (string) $this->flash('success');
        $wali = User::where('role', 'wali')->whereNull('company_id')->where('phone', '6281299990101')->first();
        $gBaru = Guardian::withoutGlobalScope('school')->find($gX->id);
        $this->cek($id1 === null && str_contains($errKode, 'kode aktivasi salah') && $id2 === null && $errPendek !== null && $errPendek->has('password')
            && $k3 === 302 && str_ends_with(rtrim($l3, '/'), '/wali') && $wali && (int) $id3 === (int) $wali->id && str_contains($okAktif, 'Aktivasi berhasil')
            && (int) $gBaru?->user_id === (int) $wali->id && $gBaru->activation_code_hash === null && DB::table('personal_access_tokens')->count() === $token0,
            '1.2 Aktivasi web: kode salah ditolak, password < 8 ditolak, kode benar (format bebas) membuat akun wali global & langsung masuk tanpa token aplikasi',
            "{$errKode} | id={$id3} | {$l3}");

        [, , , $id1] = $this->tamu('POST', '/wali/masuk', ['phone' => '081299990101', 'password' => 'salah-sekali']);
        $errMasuk = (string) $this->flash('error');
        [$k2, , $l2, $id2] = $this->tamu('POST', '/wali/masuk', ['phone' => '+62 812-9999-0101', 'password' => 'rahasia-c11-ok']);
        $wali->forceFill(['is_active' => false])->save();
        [, , , $id3] = $this->tamu('POST', '/wali/masuk', ['phone' => '081299990101', 'password' => 'rahasia-c11-ok']);
        $errNonaktif = (string) $this->flash('error');
        [$k4, , $l4] = $this->web($wali, 'GET', '/wali');
        $wali->forceFill(['is_active' => true])->save();
        [$k5, , $l5] = $this->web($wali, 'GET', '/wali/masuk');
        $this->cek($id1 === null && str_contains($errMasuk, 'Nomor HP atau password salah') && $k2 === 302 && str_ends_with(rtrim($l2, '/'), '/wali') && (int) $id2 === (int) $wali->id
            && $id3 === null && str_contains($errNonaktif, 'dinonaktifkan') && $k4 === 302 && str_ends_with($l4, '/wali/masuk')
            && $k5 === 302 && str_ends_with(rtrim($l5, '/'), '/wali') && TenantHome::rumah($wali->fresh()) === route('wali.web.home'),
            '1.3 Masuk nomor HP + password (format +62 juga); password salah & akun nonaktif ditolak; halaman awal akun wali = web wali', "{$errMasuk} | {$errNonaktif} | id salah=" . var_export($id1, true) . " id benar={$id2}/{$wali->id} {$k2} {$l2} | id nonaktif=" . var_export($id3, true) . " | {$k4} {$l4} | {$k5} {$l5} | rumah=" . TenantHome::rumah($wali->fresh()));

        // ---------- 2. Anak saya, kehadiran, poin ----------
        $this->newLine();
        $this->line('<comment>-- 2. Anak saya, kehadiran, poin --</comment>');
        [$k1, $h1] = $this->web($wali, 'GET', '/wali');
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Asrama C11') && str_contains($h1, 'Budi Harian C11') && str_contains($h1, 'UJI C11 SD Wali')
            && str_contains($h1, 'terlambat 12 menit') && str_contains($h1, '07:12') && str_contains($h1, 'Belum ada catatan absen hari ini.')
            && ! str_contains($h1, 'Citra Orang Lain C11') && str_contains($h1, 'Libur Natal C11') && str_contains($h1, '1 belum dibaca'),
            '2.1 Anak Saya: kedua anak + absen hari ini (terlambat 12 menit, masuk 07:12 / belum absen) + pengumuman terbaru; anak orang lain tidak tampil', (string) $k1);

        [$k1, $h1] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id);
        [$k2, $h2] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id . '?bulan=2026-11');
        [$k3] = $this->web($wali, 'GET', '/wali/anak/' . $sC->id);
        [$k4, $h4] = $this->web($wali, 'GET', '/wali/anak/' . $sB->id);
        $this->cek($k1 === 200 && str_contains($h1, '21/12/2026') && str_contains($h1, '18/12/2026') && str_contains($h1, 'terlambat 12 menit') && str_contains($h1, '12 menit</td>')
            && str_contains($h1, 'Izin Asrama') && $k2 === 200 && str_contains($h2, 'Belum ada catatan absen di bulan ini.') && $k3 === 404
            && $k4 === 200 && ! str_contains($h4, 'Izin Asrama'),
            '2.2 Kehadiran per bulan (riwayat & rekap); bulan lain kosong; anak orang lain 404; tab Izin Asrama hanya untuk anak asrama', "{$k1}/{$k2}/{$k3}/{$k4}");

        [$k1, $h1] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id . '/poin');
        [$k2] = $this->web($wali, 'GET', '/wali/anak/' . $sC->id . '/poin');
        $this->cek(str_contains($okPoinGuru, 'Poin dicatat') && $k1 === 200 && str_contains($h1, 'Tidak bawa buku C11') && str_contains($h1, 'id="totalPoin">5<')
            && ! str_contains($h1, 'Pak Guru Rahasia C11') && $k2 === 404,
            '2.3 Poin anak (total & riwayat, nama pencatat tidak ditampilkan seperti di aplikasi); anak orang lain 404', "{$okPoinGuru} | {$k1}/{$k2}");

        // ---------- 3. Izin ----------
        $this->newLine();
        $this->line('<comment>-- 3. Izin sekolah & izin asrama --</comment>');
        [, , $l1] = $this->webFile($wali, 'POST', '/wali/anak/' . $sA->id . '/izin', ['type' => 'sakit', 'start_date' => '2026-12-22', 'end_date' => '', 'reason' => 'Demam C11'],
            ['attachment' => $this->gambar()]);
        $okIzin = (string) $this->flash('success');
        $iz = StudentLeaveRequest::withoutGlobalScope('school')->where('student_id', $sA->id)->first();
        if ($iz?->attachment_path) {
            $this->berkasLokal[] = $iz->attachment_path;
        }
        $adaLampiran = $iz?->attachment_path && Storage::disk('local')->exists($iz->attachment_path);
        $this->web($wali, 'POST', '/wali/anak/' . $sA->id . '/izin', ['type' => 'izin', 'start_date' => '2026-12-22', 'reason' => 'Dobel C11']);
        $errBentrok = (string) $this->flash('error');
        $this->web($wali, 'POST', '/wali/anak/' . $sA->id . '/izin', ['type' => 'cuti', 'start_date' => '2026-12-23', 'reason' => 'Jenis salah C11']);
        $errJenis = $this->flash('errors');
        [$kC] = $this->web($wali, 'POST', '/wali/anak/' . $sC->id . '/izin', ['type' => 'izin', 'start_date' => '2026-12-23', 'reason' => 'Anak orang C11']);
        [$k2, $h2] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id . '/izin');
        $this->web($wali, 'POST', '/wali/anak/' . $sA->id . '/izin/' . $iz?->id . '/batal');
        $okBatal = (string) $this->flash('success');
        $this->cek($iz && $iz->status === 'menunggu' && $iz->type === 'sakit' && $iz->end_date?->toDateString() === '2026-12-22' && (int) $iz->submitted_by === (int) $wali->id
            && str_contains($okIzin, 'menunggu persetujuan') && str_ends_with($l1, '/wali/anak/' . $sA->id . '/izin') && $adaLampiran
            && str_contains($errBentrok, 'bertabrakan') && $errJenis !== null && $errJenis->has('type') && $kC === 404
            && StudentLeaveRequest::withoutGlobalScope('school')->whereIn('student_id', [$sA->id, $sC->id])->count() === 1
            && $k2 === 200 && str_contains($h2, 'Demam C11') && str_contains($h2, 'Batalkan') && $iz->fresh()->status === 'dibatalkan' && str_contains($okBatal, 'dibatalkan'),
            '3.1 Ajukan izin sakit + lampiran (tanggal selesai kosong = 1 hari); bentrok & jenis tak dikenal ditolak; anak orang lain 404; batalkan izin sendiri',
            "{$okIzin} | {$errBentrok} | {$okBatal} | lampiran=" . ($adaLampiran ? 'ya' : 'tidak'));

        [$k1, $h1] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id . '/izin-asrama');
        $this->web($wali, 'POST', '/wali/anak/' . $sA->id . '/izin-asrama', ['type' => 'pulang', 'depart_at' => '2026-12-23T08:00', 'return_due_at' => '2026-12-26T17:00',
            'reason' => 'Libur Natal C11', 'pickup_name' => 'Bu Wali C11']);
        $errAsrama = (string) $this->flash('error');
        $this->cek($k1 === 200 && str_contains($h1, 'Ajukan izin asrama') && str_contains($errAsrama, 'bukan penghuni asrama')
            && DB::table('guardians')->where('id', $gX->id)->exists(),
            '3.2 Izin asrama: halaman tampil; aturan API dipakai (anak yang belum punya kamar ditolak dengan pesan yang sama dengan aplikasi)', $errAsrama);

        // ---------- 4. Pengumuman & akun ----------
        $this->newLine();
        $this->line('<comment>-- 4. Pengumuman & akun --</comment>');
        [$k1, $h1] = $this->web($wali, 'GET', '/wali/pengumuman');
        $this->web($wali, 'POST', '/wali/pengumuman/' . $p1 . '/baca');
        $okBaca = (string) $this->flash('success');
        [, $h2] = $this->web($wali, 'GET', '/wali/pengumuman');
        $dibaca = DB::table('school_announcement_recipients')->where('announcement_id', $p1)->where('guardian_id', $gX->id)->value('read_at');
        $this->cek($k1 === 200 && str_contains($h1, 'Libur Natal C11') && str_contains($h1, 'Masuk lagi 29 Desember') && str_contains($h1, 'Belum dibaca')
            && ! str_contains($h1, 'Rapat Guru C11') && str_contains($okBaca, 'dibaca') && $dibaca !== null && str_contains($h2, 'Sudah dibaca'),
            '4.1 Pengumuman untuk wali tampil (yang bukan untuk wali tidak); tandai dibaca tersimpan', "{$k1} | {$okBaca}");

        $wali->createToken('wali:uji-c11');
        [$k1, $h1] = $this->web($wali, 'GET', '/wali/akun');
        $this->web($wali, 'POST', '/wali/akun/password', ['current_password' => 'salah-c11', 'password' => 'rahasia-baru-c11', 'password_confirmation' => 'rahasia-baru-c11']);
        $errLama = (string) $this->flash('error');
        $this->web($wali, 'POST', '/wali/akun/password', ['current_password' => 'rahasia-c11-ok', 'password' => 'rahasia-baru-c11', 'password_confirmation' => 'rahasia-baru-c11',
            'logout_other_devices' => '1']);
        $okSandi = (string) $this->flash('success');
        $this->cek($k1 === 200 && str_contains($h1, '6281299990101') && str_contains($h1, 'Andi Asrama C11') && str_contains($errLama, 'Password lama tidak sesuai')
            && str_contains($okSandi, 'Password berhasil diganti') && str_contains($okSandi, '1 sesi') && Hash::check('rahasia-baru-c11', (string) $wali->fresh()->password)
            && $wali->tokens()->count() === 0,
            '4.2 Akun: profil & anak terhubung; password lama salah ditolak; ganti password + keluarkan semua HP', "{$errLama} | {$okSandi}");

        // ---------- 5. Langganan, peran, keluar ----------
        $this->newLine();
        $this->line('<comment>-- 5. Sekolah terkunci, peran lain, keluar --</comment>');
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1, $h1] = $this->web($wali, 'GET', '/wali');
        [$k2, $h2] = $this->web($wali, 'GET', '/wali/anak/' . $sA->id);
        $this->web($wali, 'POST', '/wali/anak/' . $sB->id . '/izin', ['type' => 'izin', 'start_date' => '2026-12-28', 'reason' => 'Terkunci C11']);
        $errKunci = (string) $this->flash('error');
        [, $h3] = $this->web($wali, 'GET', '/wali/pengumuman');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $this->cek($k1 === 200 && str_contains($h1, 'Langganan sekolah sudah berakhir') && $k2 === 200 && str_contains($h2, 'Langganan sekolah sudah berakhir') && ! str_contains($h2, '18/12/2026')
            && str_contains($errKunci, 'Langganan sekolah sudah berakhir') && StudentLeaveRequest::withoutGlobalScope('school')->where('reason', 'Terkunci C11')->doesntExist()
            && ! str_contains($h3, 'Libur Natal C11'),
            '5.1 Sekolah anak yang langganannya habis: data & pengajuan dikunci per anak (pesan sama dengan aplikasi), pengumumannya disembunyikan', "{$k1}/{$k2} | {$errKunci}");

        [$k1, , $l1] = $this->web($guru, 'GET', '/wali');
        [$k2, , $l2] = $this->web($wali, 'GET', '/sekolah');
        [$k3, , $l3] = $this->web($wali, 'POST', '/wali/keluar');
        $okKeluar = (string) $this->flash('success');
        $this->cek($k1 === 302 && str_ends_with(rtrim($l1, '/'), '/sekolah') && $k2 === 302 && str_ends_with(rtrim($l2, '/'), '/wali')
            && $k3 === 302 && str_ends_with($l3, '/wali/masuk') && str_contains($okKeluar, 'sudah keluar'),
            '5.2 Guru tidak bisa membuka web wali; wali diarahkan dari web sekolah ke web wali; keluar kembali ke halaman masuk wali', "{$k1}/{$k2}/{$k3}");
    }

    // ---------------------------------------------------------------- pembantu

    private function gambar(): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'c11uji');
        file_put_contents($f, base64_decode(self::PNG));
        $this->sementara[] = $f;

        return new UploadedFile($f, 'surat_dokter_c11.png', 'image/png', null, true);
    }

    /** Pesan flash / galat validasi dari permintaan TERAKHIR. */
    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** Permintaan tanpa login. @return array{0: int, 1: string, 2: string, 3: ?int} status, html, alamat redirect, id akun yang masuk */
    private function tamu(string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        // Sesi di perintah artisan dipakai ulang antar-permintaan (isi lama ikut tergabung); tamu = sesi kosong.
        app('session.store')->flush();
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/wali/masuk')]));
        $id = app('auth')->guard('web')->id();
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', ''), $id === null ? null : (int) $id];
    }

    /** POST multipart dengan berkas. @return array{0: int, 1: string, 2: string} */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/wali')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->webFile($u, $metode, $url, $isi, []);
    }

    private function langganan(Company $c, SubscriptionPlan $plan): CompanySubscription
    {
        return CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c11-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C11',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c11-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c11'),
        ])->save();

        return $u->fresh();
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
