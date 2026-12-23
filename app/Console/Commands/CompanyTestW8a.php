<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffSchedule;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\SchoolContext;
use App\Support\Web\TenantMenu;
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
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

/**
 * Tahap W8a: uji web sekolah guru & staf - tambah (password awal sekali tampil), ubah biodata & peran, aturan admin,
 * nonaktif / aktif / reset password (sesi dicabut), kartu RFID pegawai, jadwal kerja, daftar & Excel, akses kepala sekolah / guru,
 * pemisahan data antar sekolah.
 *
 *   php artisan company:test-w8a        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW8a extends Command
{
    protected $signature = 'company:test-w8a';

    protected $description = 'Tahap W8a: uji web sekolah guru & staf (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'school_classes',
        'school_staff', 'staff_schedules', 'rfid_cards', 'personal_access_tokens', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W8a: web sekolah guru & staf ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.staff.index', 'school.web.staff.export', 'school.web.staff.create', 'school.web.staff.store', 'school.web.staff.show',
            'school.web.staff.edit', 'school.web.staff.update', 'school.web.staff.deactivate', 'school.web.staff.activate', 'school.web.staff.reset-password',
            'school.web.staff.card', 'school.web.staff.schedule'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W8a terdaftar (guru & staf)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.staff.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman guru & staf memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->fileImpor();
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
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_values(array_diff($this->fileImpor(), $fileAwal));
        $this->cek(! $sisa, 'Tidak ada file impor / unduhan uji yang tertinggal di storage/app/tmp_import', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Jakarta')->setTimezone($tz)); // Senin

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W8a Sekolah', 'slug' => 'uji-w8a-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W8a', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W8a SMP Pegawai', 'school');
        $y = $this->lembaga('UJI W8a SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Pegawai W8a');
        $adm2 = $this->buatUser($x->id, 'admin', 'Admin Kedua W8a');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Pegawai W8a');
        $guru1 = $this->buatUser($x->id, 'guru', 'Pak Wali Kelas W8a');
        $guruY = $this->buatUser($y->id, 'guru', 'Guru Sekolah Lain W8a');
        $unitX = SchoolUnit::forSchool($x->id)->first();
        SchoolContext::run($x->id, function () use ($unitX, $guru1) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru1->id, 'is_active' => true])->save();
        });

        // ---------- 1. Tambah & ubah pegawai ----------
        $this->line('<comment>-- 1. Tambah & ubah pegawai --</comment>');
        $email = 'siti.w8a.' . Str::lower(Str::random(6)) . '@uji.test';
        $nik = '3201' . random_int(100000000000, 999999999999);
        $isi = ['name' => 'Bu Siti Baru W8a', 'email' => $email, 'phone' => '', 'role' => 'guru', 'school_unit_id' => '', 'nip' => '1987001W8A', 'nik' => $nik,
            'nuptk' => '', 'gender' => 'P', 'birth_place' => 'Bandung', 'birth_date' => '1990-05-01', 'religion' => 'islam', 'education_level' => 's1',
            'position' => 'Guru IPA', 'employment_status' => 'GTY', 'joined_at' => '2026-07-15'];
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/guru-staf', $isi);
        $sandi = $this->flash('sandi_sekali');
        $baru = User::where('email', $email)->first();
        $sb = $baru ? SchoolStaff::forSchool($x->id)->where('user_id', $baru->id)->first() : null;
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/guru-staf/' . $baru?->id);
        [, $h1b] = $this->web($adm, 'GET', '/sekolah/guru-staf/' . $baru?->id);
        $this->web($adm, 'POST', '/sekolah/guru-staf', ['email' => $email, 'name' => 'Kembar W8a'] + $isi);
        $errEmail = $this->flash('errors');
        $email2 = 'nik.w8a.' . Str::lower(Str::random(6)) . '@uji.test';
        $this->web($adm, 'POST', '/sekolah/guru-staf', ['email' => $email2, 'nik' => '12345', 'nip' => ''] + $isi);
        $errNik = (string) $this->flash('error');
        $this->cek($baru && $baru->role === 'guru' && (int) $baru->company_id === $x->id && $baru->is_active && $sandi && Hash::check($sandi['sandi'], $baru->password)
            && str_ends_with($l1, '/sekolah/guru-staf/' . $baru->id) && $sb && $sb->nip === '1987001W8A' && $sb->nik === $nik && $sb->religion === 'islam'
            && $sb->education_level === 's1' && $sb->position === 'Guru IPA' && $sb->joined_at?->toDateString() === '2026-07-15' && $sb->nuptk === null
            && $k1 === 200 && str_contains($h1, $sandi['sandi']) && str_contains($h1, 'hanya ditampilkan sekali') && ! str_contains($h1b, $sandi['sandi']) && ! str_contains($h1, $nik)
            && $errEmail !== null && $errEmail->has('email') && $errNik !== '' && ! User::where('email', $email2)->exists() && User::where('email', $email)->count() === 1,
            '1.1 Tambah guru (akun + biodata); password awal tampil sekali & cocok; NIK tersamar; email dobel & NIK salah ditolak (tidak tersimpan)', $errNik);

        $this->web($adm, 'PUT', '/sekolah/guru-staf/' . $baru?->id, ['name' => 'Bu Siti Baru W8a', 'email' => $email, 'phone' => '081233330001', 'role' => 'staf',
            'nik' => '', 'nip' => '1987001W8A', 'religion' => '', 'position' => 'Kepala TU', 'gender' => 'P']);
        $sb2 = SchoolStaff::forSchool($x->id)->where('user_id', $baru?->id)->first();
        [$kY] = $this->web($adm, 'PUT', '/sekolah/guru-staf/' . $guruY->id, ['name' => 'Dibajak', 'email' => $guruY->email, 'role' => 'guru']);
        $this->web($adm, 'PUT', '/sekolah/guru-staf/' . $adm->id, ['name' => $adm->name, 'email' => $adm->email, 'role' => 'guru']);
        $errTurun = (string) $this->flash('error');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/guru-staf?q=1987001W8A');
        [$k3, $h3] = $this->web($adm, 'GET', '/sekolah/guru-staf/' . $guru1->id);
        $this->cek($baru?->fresh()->role === 'staf' && $baru->fresh()->phone === '081233330001' && $sb2 && $sb2->nik === $nik && $sb2->religion === null && $sb2->position === 'Kepala TU'
            && $sb2->birth_date === null && $kY === 404 && $guruY->fresh()->name === 'Guru Sekolah Lain W8a' && str_contains($errTurun, 'sendiri') && $adm->fresh()->role === 'admin'
            && $k2 === 200 && str_contains($h2, 'Bu Siti Baru W8a') && ! str_contains($h2, 'Pak Wali Kelas W8a') && $k3 === 200 && str_contains($h3, 'Wali kelas: 7A'),
            '1.2 Ubah peran & biodata (NIK kosong = tetap, isian kosong dihapus); pegawai sekolah lain 404; admin tidak bisa menurunkan perannya sendiri; cari NIP; tugas wali kelas tampil',
            "{$errTurun} | {$kY}/{$k2}/{$k3}");

        // ---------- 2. Akun: nonaktif, aktif, reset password ----------
        $this->newLine();
        $this->line('<comment>-- 2. Nonaktif, aktif, reset password --</comment>');
        $adm2->createToken('uji-w8a');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $adm2->id . '/nonaktifkan');
        $mati = ! $adm2->fresh()->is_active && $adm2->tokens()->count() === 0;
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $adm->id . '/nonaktifkan');
        $errDiri = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $adm2->id . '/aktifkan');
        $hidup = $adm2->fresh()->is_active;
        $baru?->createToken('uji-w8a');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $baru?->id . '/reset-password');
        $sandi2 = $this->flash('sandi_sekali');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $adm->id . '/reset-password');
        $errResetDiri = (string) $this->flash('error');
        [$kY2] = $this->web($adm, 'POST', '/sekolah/guru-staf/' . $guruY->id . '/reset-password');
        $this->cek($mati && str_contains($errDiri, 'sendiri') && $adm->fresh()->is_active && $hidup && $sandi2 && Hash::check($sandi2['sandi'], $baru->fresh()->password)
            && ! Hash::check($sandi['sandi'], $baru->fresh()->password) && $baru->tokens()->count() === 0 && str_contains($errResetDiri, 'profil') && $kY2 === 404,
            '2.1 Nonaktifkan (sesi aplikasi dicabut) & aktifkan; akun sendiri tidak bisa dinonaktifkan / di-reset; reset password baru tampil sekali, sesi lama dicabut; sekolah lain 404',
            "{$errDiri} | {$errResetDiri} | {$kY2}");

        // ---------- 3. Kartu & jadwal kerja ----------
        $this->newLine();
        $this->line('<comment>-- 3. Kartu RFID pegawai & jadwal kerja --</comment>');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $baru?->id . '/kartu', ['uid' => '04 a1 b2 c3']);
        $k1Kartu = RfidCard::forSchool($x->id)->where('cardable_type', $baru?->getMorphClass())->where('cardable_id', $baru?->id)->first();
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $guru1->id . '/kartu', ['uid' => '04A1B2C3']);
        $errDipakai = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/guru-staf/' . $baru?->id . '/kartu', ['uid' => '04A1B2C4']);
        [$kY3] = $this->web($adm, 'POST', '/sekolah/guru-staf/' . $guruY->id . '/kartu', ['uid' => '0A0B0C0D']);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kartu?jenis=pegawai');
        $this->cek($k1Kartu && $k1Kartu->uid === '04A1B2C3' && $k1Kartu->fresh()->status === 'nonaktif' && $k1Kartu->fresh()->deactivated_reason === 'diganti'
            && str_contains($errDipakai, 'masih aktif dipakai') && RfidCard::forSchool($x->id)->where('active_uid', '04A1B2C4')->where('cardable_id', $baru?->id)->exists()
            && $kY3 === 404 && $k1 === 200 && str_contains($h1, 'Bu Siti Baru W8a') && str_contains($h1, '04A1B2C4'),
            '3.1 Kartu pegawai dipasang (UID dirapikan) & diganti (lama nonaktif "diganti"); UID milik pegawai lain ditolak; pegawai sekolah lain 404', $errDipakai);

        $url = '/sekolah/guru-staf/' . $baru?->id . '/jadwal-kerja';
        $this->web($adm, 'PUT', $url, ['hari' => [
            1 => ['masuk' => 1, 'check_in_time' => '07:00', 'late_after' => '07:15', 'check_out_earliest' => '14:00', 'check_out_time' => '15:00'],
            2 => ['check_in_time' => '08:00'],
            3 => ['masuk' => 1, 'check_in_time' => '', 'late_after' => '', 'check_out_earliest' => '', 'check_out_time' => ''],
        ]]);
        $jk = StaffSchedule::forSchool($x->id)->where('user_id', $baru?->id)->orderBy('day_of_week')->get();
        $this->web($adm, 'PUT', $url, ['hari' => [1 => ['masuk' => 1, 'check_in_time' => '07:30', 'late_after' => '07:00']]]);
        $errJam = (string) $this->flash('error');
        $tetap = StaffSchedule::forSchool($x->id)->where('user_id', $baru?->id)->count();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/guru-staf/' . $baru?->id);
        $this->web($adm, 'PUT', $url, []);
        $okKosong = (string) $this->flash('success');
        $this->cek($jk->count() === 2 && $jk->first()->day_of_week === 1 && substr((string) $jk->first()->late_after, 0, 5) === '07:15' && $jk->last()->day_of_week === 3
            && $jk->last()->check_in_time === null && str_contains($errJam, 'Batas terlambat') && $tetap === 2 && $k1 === 200 && str_contains($h1, 'value="07:15"')
            && str_contains($okKosong, 'jam bawaan unit') && ! StaffSchedule::forSchool($x->id)->where('user_id', $baru?->id)->exists(),
            '3.2 Jadwal kerja: Senin dengan jam sendiri, Rabu jam bawaan, Selasa tanpa centang diabaikan; batas terlambat sebelum jam masuk ditolak; dikosongkan = jam bawaan unit',
            "{$errJam} | {$okKosong}");

        // ---------- 4. Daftar, Excel, akses ----------
        $this->newLine();
        $this->line('<comment>-- 4. Daftar, Excel, akses & menu --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/guru-staf');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/guru-staf?peran=kepsek');
        $res = $this->webRaw($adm, 'GET', '/sekolah/guru-staf/unduh?status=semua');
        $isiX = $this->isiUnduhan($res);
        [$k3, $h3] = $this->web($kepsek, 'GET', '/sekolah/guru-staf');
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/guru-staf', ['email' => 'kepsek.w8a.' . Str::lower(Str::random(6)) . '@uji.test'] + $isi);
        [$k5, $h5] = $this->web($kepsek, 'GET', '/sekolah/guru-staf/' . $baru?->id);
        [$k6] = $this->web($kepsek, 'GET', '/sekolah/guru-staf/tambah');
        [$k7, , $l7] = $this->web($guru1, 'GET', '/sekolah/guru-staf');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k8] = $this->web($adm, 'GET', '/sekolah/guru-staf');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $audit = DB::table('school_audit_logs')->where('auditable_type', (new SchoolStaff())->getMorphClass())->where('auditable_id', $sb?->id)->get();
        $this->cek($k1 === 200 && str_contains($h1, 'Bu Siti Baru W8a') && str_contains($h1, 'Pak Wali Kelas W8a') && ! str_contains($h1, 'Sekolah Lain') && $k2 === 200
            && str_contains($h2, 'Kepsek Pegawai W8a') && ! str_contains($h2, 'Pak Wali Kelas W8a') && $res->getStatusCode() === 200 && str_contains($isiX, 'Kepala TU')
            && str_contains($isiX, 'Bu Siti Baru W8a') && ! str_contains($isiX, $nik) && ! str_contains($isiX, 'Sekolah Lain')
            && $k3 === 200 && ! str_contains($h3, 'Tambah pegawai') && $k4 === 403 && $k5 === 200 && ! str_contains($h5, 'Reset password') && ! str_contains($h5, 'Simpan jadwal kerja') && $k6 === 403
            && $k7 === 302 && str_ends_with(rtrim($l7, '/'), '/sekolah') && $k8 === 402 && in_array('Guru & Staf', $label, true)
            && $audit->isNotEmpty() && $audit->every(fn ($a) => $a->source === 'web') && ! $audit->contains(fn ($a) => str_contains((string) $a->new_values . (string) $a->old_values, $nik)),
            '4.1 Daftar & filter peran; Excel tanpa NIK; kepsek hanya melihat (tambah 403, tombol tersembunyi); guru dialihkan; langganan habis 402; menu Guru & Staf; audit "web" tanpa NIK utuh',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}/{$k8}");
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w8auji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'pegawai_w8auji.csv', 'text/csv', null, true);
    }

    /** Pesan flash / galat validasi dari permintaan TERAKHIR (umur flash: hanya sampai permintaan berikutnya selesai). */
    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** POST multipart dengan berkas. @return array{0: int, 1: string, 2: string} */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/sekolah')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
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
            'name' => $nama, 'email' => 'uji-w8a-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W8a',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w8a-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w8a'),
        ])->save();

        return $u->fresh();
    }

    private function webRaw(User $u, string $metode, string $url, array $isi = []): Response
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/sekolah')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return $res;
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        $res = $this->webRaw($u, $metode, $url, $isi);

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
    }

    /** Isi teks unduhan: xlsx -> isi lembar, csv -> apa adanya. */
    private function isiUnduhan(Response $res): string
    {
        if ($res instanceof BinaryFileResponse) {
            $f = $res->getFile()->getPathname();
            $this->sementara[] = $f;
            $zip = new ZipArchive();
            if (str_contains((string) $res->headers->get('Content-Disposition'), '.xlsx') && $zip->open($f) === true) {
                $isi = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
                $zip->close();

                return html_entity_decode($isi, ENT_QUOTES | ENT_XML1, 'UTF-8');
            }

            return (string) file_get_contents($f);
        }
        ob_start();
        $res->sendContent();

        return (string) ob_get_clean();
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
