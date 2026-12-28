<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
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
 * Tahap C19b: catatan aplikasi lama / baru (HR & ustadz) + halaman superadmin Kesiapan wajah.
 *
 *   php artisan company:test-c19b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC19b extends Command
{
    protected $signature = 'company:test-c19b';

    protected $description = 'Tahap C19b: uji catatan aplikasi wajah lama/baru & halaman Kesiapan wajah (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'personal_access_tokens', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C19b: kesiapan mematikan FACE_LEGACY_EMBEDDING ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('users', 'face_app_new_at') && Schema::hasColumn('users', 'face_app_old_at'), 'Kolom users.face_app_new_at & face_app_old_at ada');
        $this->cek(Route::has('superadmin.face.index'), 'Route superadmin.face.index terdaftar');
        $this->cek(in_array(\App\Http\Middleware\CatatAplikasiWajah::class, app('router')->getMiddlewareGroups()['api'] ?? [], true), 'Pencatat aplikasi wajah terpasang di grup api');
        if ($this->gagal) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfig = [config('cache.default'), config('cache.limiter'), config('face.legacy_embedding')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array', 'face.legacy_embedding' => true]);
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
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1], 'face.legacy_embedding' => $konfig[2]]);
            $laci->setValue($pembatas, $cacheAsli);
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function waktu(User $u, string $kolom): ?string
    {
        $v = DB::table('users')->where('id', $u->id)->value($kolom);

        return $v ? Carbon::parse($v)->format('Y-m-d H:i') : null;
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-28 09:00:00', $tz));
        $plan = SubscriptionPlan::create(['name' => 'UJI C19b Bulanan', 'slug' => 'uji-c19b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C19b', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 252]);
        $pt = $this->lembaga('UJI C19b PT', 'company');
        $tpq = $this->lembaga('UJI C19b TPQ', 'pesantren');
        foreach ([$pt, $tpq] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $hrBaru = $this->buatUser($pt->id, 'hr', 'HR Baru C19b');
        $hrLama = $this->buatUser($pt->id, 'hr', 'HR Lama C19b');
        $ust = $this->buatUser($tpq->id, 'ustadz', 'Ustadz Baru C19b');
        $kar = $this->buatUser($pt->id, 'employee', 'Karyawan C19b');
        $sa = $this->buatUser(null, 'superadmin', 'Superadmin C19b');
        $baru = ['X-Face-Match' => 'server'];
        // catatan petugas lain di database dikosongkan sementara (ikut dibatalkan) supaya hasil uji pasti
        DB::table('users')->whereNotIn('id', [$hrBaru->id, $hrLama->id, $ust->id])->update(['face_app_new_at' => null, 'face_app_old_at' => null]);

        // ---------- 1. Pencatatan ----------
        $this->line('<comment>-- 1. Catatan aplikasi baru / lama --</comment>');
        [$s1] = $this->api($hrBaru, 'GET', '/api/company/hr/attendances/employees', [], $baru);
        [$s2] = $this->api($hrLama, 'GET', '/api/company/hr/attendances/employees');
        [$s3] = $this->api($ust, 'GET', '/api/pesantren/attendances/santri', [], $baru);
        $this->cek($s1 === 200 && $s2 === 200 && $s3 === 200
            && $this->waktu($hrBaru, 'face_app_new_at') === '2026-12-28 09:00' && $this->waktu($hrBaru, 'face_app_old_at') === null
            && $this->waktu($hrLama, 'face_app_old_at') === '2026-12-28 09:00' && $this->waktu($hrLama, 'face_app_new_at') === null
            && $this->waktu($ust, 'face_app_new_at') === '2026-12-28 09:00',
            '1.1 HR & ustadz aplikasi baru tercatat "baru"; HR tanpa header tercatat "lama"', "{$s1} {$s2} {$s3}");

        Carbon::setTestNow(Carbon::parse('2026-12-28 09:05:00', $tz));
        $this->api($hrBaru, 'GET', '/api/company/hr/attendances/employees', [], $baru);
        $pertama = $this->waktu($hrBaru, 'face_app_new_at');
        Carbon::setTestNow(Carbon::parse('2026-12-28 09:15:00', $tz));
        $this->api($hrBaru, 'GET', '/api/company/hr/attendances/employees', [], $baru);
        $this->cek($pertama === '2026-12-28 09:00' && $this->waktu($hrBaru, 'face_app_new_at') === '2026-12-28 09:15',
            '1.2 Dicatat paling sering 10 menit sekali (09:05 dilewati, 09:15 diperbarui)', (string) $pertama);

        $this->api($hrBaru, 'GET', '/api/company/hr/attendances/work-hours');
        $this->api($hrBaru, 'GET', '/api/company/hr/attendances/employees/today');
        [$s4] = $this->api($kar, 'GET', '/api/company/hr/attendances/employees');
        $this->cek($this->waktu($hrBaru, 'face_app_old_at') === null && $this->waktu($kar, 'face_app_old_at') === null && $this->waktu($kar, 'face_app_new_at') === null,
            '1.3 Halaman lain tanpa header & karyawan biasa TIDAK dicatat (hanya 6 jalur absen wajah, hanya HR/ustadz)', (string) $s4);

        // ---------- 2. Halaman superadmin ----------
        $this->newLine();
        $this->line('<comment>-- 2. Superadmin > Kesiapan wajah --</comment>');
        [$s, $html] = $this->web($sa, 'GET', '/superadmin/kesiapan-wajah');
        $this->cek($s === 200 && str_contains($html, 'HR Lama C19b') && str_contains($html, 'Masih aplikasi lama') && str_contains($html, 'Belum siap')
            && str_contains($html, 'Ustadz Baru C19b') && str_contains($html, 'FACE_LEGACY_EMBEDDING=true'),
            '2.1 Superadmin melihat HR lama & ustadz baru; status "Belum siap" karena masih ada aplikasi lama', (string) $s);

        Carbon::setTestNow(Carbon::parse('2027-01-12 10:00:00', $tz)); // 15 hari kemudian
        DB::table('users')->where('id', $hrLama->id)->update(['face_app_new_at' => now()]);
        [$s, $html] = $this->web($sa, 'GET', '/superadmin/kesiapan-wajah');
        $this->cek($s === 200 && str_contains($html, 'Siap dimatikan') && ! str_contains($html, 'Belum siap'),
            '2.2 Sesudah 14 hari tanpa aplikasi lama: "Siap dimatikan" + cara mengubah .env', (string) $s);

        [$s1] = $this->web($hrBaru, 'GET', '/superadmin/kesiapan-wajah');
        $this->cek($s1 !== 200, '2.3 HR tidak bisa membuka halaman superadmin', (string) $s1);
    }

    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.16', 'HTTP_REFERER' => url('/absen-scan')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', ''),
            (string) $res->headers->get('Content-Type', ''), (string) $res->headers->get('Content-Disposition', '')];
    }

    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->webFile($u, $metode, $url, $isi, []);
    }

    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** @return array{0: int, 1: array, 2: string, 3: string} */
    private function api(User $u, string $metode, string $url, array $isi = [], array $kepala = []): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c19b')->plainTextToken;
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.17', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        foreach ($kepala as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $teks = (string) $res->getContent();
        $json = json_decode($teks, true);

        return [$res->getStatusCode(), is_array($json) ? $json : [], $teks, (string) $res->headers->get('Content-Type', '')];
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c19b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C19b',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C19b',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c19b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c19b'),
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
