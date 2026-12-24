<?php

namespace App\Console\Commands;

use App\Http\Middleware\CheckSubscription;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payment\QrisGateway;
use App\Services\SubscriptionService;
use App\Support\Web\Langganan;
use App\Support\Web\TenantMenu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C4: daftar lembaga lewat web, halaman Langganan (masa coba, pilih paket, QRIS / VA, cek bayar),
 * gerbang langganan pondok / TPQ (web + API), login penanggung jawab yang belum berlangganan ke halaman Langganan.
 *
 *   php artisan company:test-c4        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. QRIS memakai Midtrans palsu (tidak ada pembayaran sungguhan).
 */
class CompanyTestC4 extends Command
{
    protected $signature = 'company:test-c4';

    protected $description = 'Tahap C4: uji daftar lembaga & langganan web, gerbang TPQ (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'subscription_invoices',
        'qris_payments', 'va_payments', 'school_units', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    private string $galatTerakhir = '';

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C4: daftar lembaga & langganan web, gerbang TPQ ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. QRIS memakai Midtrans palsu.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['daftar', 'daftar.store', 'register', 'langganan.index', 'langganan.coba', 'langganan.pilih', 'langganan.qris', 'langganan.cek'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang && ! Route::has('register.store'), 'Route daftar & langganan terdaftar; daftar Fortify lama (/register POST) dimatikan', implode(', ', $hilang));
        $pondokApi = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => \App\Providers\LanggananServiceProvider::dikunci($r->uri()));
        $tanpaKunci = $pondokApi->reject(fn ($r) => in_array(CheckSubscription::class, $r->gatherMiddleware(), true))->map(fn ($r) => $r->uri())->values()->all();
        $this->cek($pondokApi->count() >= 10 && ! $tanpaKunci, 'Semua API pondok / TPQ (' . $pondokApi->count() . ') memakai kunci langganan', implode(', ', array_slice($tanpaKunci, 0, 5)));
        $this->cek(config('subscription.billing_roles.pesantren') === 'ustadz' && config('subscription.billing_roles.school') === 'admin',
            'Penanggung jawab billing: pondok = ustadz, sekolah = admin', json_encode(config('subscription.billing_roles')));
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
        app()->instance(QrisGateway::class, $this->gatewayPalsu());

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
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            app()->forgetInstance(QrisGateway::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', config('app.timezone')));
        SubscriptionPlan::where('is_free', true)->update(['is_active' => false]);
        $trial = SubscriptionPlan::create(['name' => 'UJI C4 Coba', 'slug' => 'uji-c4-coba-' . Str::lower(Str::random(6)), 'description' => 'Coba', 'duration_days' => 14,
            'price' => 0, 'is_free' => true, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 1]);
        $bayar = SubscriptionPlan::create(['name' => 'UJI C4 Bulanan', 'slug' => 'uji-c4-bulan-' . Str::lower(Str::random(6)), 'description' => 'Paket uji C4', 'duration_days' => 30,
            'price' => 75000, 'is_free' => false, 'company_type' => null, 'is_popular' => true, 'is_active' => true, 'sort_order' => 2]);

        // ---------- 1. Daftar lembaga lewat web ----------
        $this->line('<comment>-- 1. Daftar lembaga lewat web --</comment>');
        [$k0, $h0] = $this->web(null, 'GET', '/daftar?jenis=pesantren');
        [$kR, , $lR] = $this->web(null, 'GET', '/register');
        $this->cek($k0 === 200 && str_contains($h0, 'Daftarkan Lembaga Anda') && str_contains($h0, 'name="org_name"') && str_contains($h0, 'Pondok pesantren / TPQ')
            && str_contains($h0, 'id="peta"') && $kR === 302 && str_ends_with($lR, '/daftar'),
            '1.1 Halaman daftar (jenis lembaga, peta lokasi, akun pengelola); /register lama diarahkan ke /daftar', "{$k0}/{$kR}");

        $isi = fn (string $jenis, string $kode, array $lain = []) => $lain + [
            'type' => $jenis, 'org_name' => "UJI C4 {$kode}", 'org_email' => "uji-c4-{$kode}-" . Str::lower(Str::random(5)) . '@lembaga.test', 'address' => 'Jl. Uji C4 No. 4',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '15:00',
            'admin_name' => "Pengelola {$kode}", 'admin_email' => "admin-c4-{$kode}-" . Str::lower(Str::random(5)) . '@uji.test',
            'password' => 'rahasia-c4-123', 'password_confirmation' => 'rahasia-c4-123', 'setuju' => '1'];
        $dTpq = $isi('pesantren', 'TPQ');
        [$k1, , $l1, $masuk] = $this->web(null, 'POST', '/daftar', $dTpq);
        $tpq = Company::where('email', $dTpq['org_email'])->first();
        $ust = User::where('email', $dTpq['admin_email'])->first();
        $this->cek($k1 === 302 && str_ends_with($l1, '/langganan') && $tpq && $tpq->type === 'pesantren' && $ust && $ust->role === 'ustadz' && $masuk === $ust->id
            && Hash::check('rahasia-c4-123', $ust->password) && ! CompanySubscription::where('company_id', $tpq->id)->exists(),
            '1.2 Daftar TPQ: lembaga + akun ustadz pengelola dibuat, langsung masuk, diarahkan ke halaman Langganan (belum berlangganan)', "{$k1} {$l1}");

        $jml = Company::count();
        [$kA] = $this->web(null, 'POST', '/daftar', $isi('company', 'Dobel', ['admin_email' => $ust->email]));
        $galat1 = $this->galat();
        $ada1 = $this->adaGalat('admin_email');
        [$kB] = $this->web(null, 'POST', '/daftar', $isi('company', 'Beda', ['password_confirmation' => 'lain-sekali-123']));
        $galat2 = $this->galat();
        [$kC] = $this->web(null, 'POST', '/daftar', $isi('company', 'Robot', ['situs_web' => 'http://spam.test']));
        [$kD] = $this->web(null, 'POST', '/daftar', $isi('company', 'TanpaLokasi', ['latitude' => '', 'longitude' => '']));
        $galat4 = $this->galat();
        $this->cek($kA === 302 && $ada1 && $kB === 302 && str_contains($galat2, 'tidak sama') && $kC === 302
            && $kD === 302 && str_contains($galat4, 'lokasi') && Company::count() === $jml,
            '1.3 Ditolak: email admin dipakai, ulangi password beda, jebakan robot, tanpa lokasi (tidak ada lembaga dibuat)', "{$galat1} | {$galat2} | {$galat4}");

        // ---------- 2. Langganan TPQ: masa coba ----------
        $this->line('<comment>-- 2. Langganan TPQ --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/langganan');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok');
        $this->cek($k1 === 200 && str_contains($h1, 'Belum berlangganan') && str_contains($h1, 'Mulai masa coba') && str_contains($h1, 'UJI C4 Bulanan')
            && str_contains($h1, 'Bayar dengan QRIS') && str_contains($h1, 'Virtual Account') && $k2 === 402 && str_contains($h2, 'Pilih paket &amp; bayar'),
            '2.1 Halaman Langganan: status belum berlangganan, tombol masa coba, daftar paket (QRIS / VA); web pondok terkunci dengan tombol bayar', "{$k1}/{$k2}");

        $santri = $this->buatUser($tpq->id, 'santri', 'Santri C4');
        [$a1, $j1] = $this->api($santri, 'GET', '/api/pesantren/santri/dashboard');
        [$a2, $j2] = $this->api($ust, 'GET', '/api/v1/subscriptions/status');
        $this->cek($a1 === 402 && ($j1['code'] ?? '') === 'subscription_locked' && $a2 === 200 && ($j2['data']['is_billing_manager'] ?? null) === true,
            '2.2 API TPQ terkunci 402 sebelum berlangganan (aplikasi membuka halaman langganan); ustadz = penanggung jawab billing', "{$a1}/{$a2}");

        [$k3, , $l3] = $this->web($ust, 'POST', '/langganan/coba');
        $sub = CompanySubscription::where('company_id', $tpq->id)->first();
        [$k4] = $this->web($ust, 'GET', '/pondok');
        [$a3] = $this->api($santri, 'GET', '/api/pesantren/santri/dashboard');
        [$k5, $h5] = $this->web($ust, 'GET', '/langganan');
        $this->cek($k3 === 302 && str_ends_with(rtrim($l3, '/'), '/pondok') && $sub && $sub->status === 'trial' && $k4 === 200 && $a3 !== 402
            && $k5 === 200 && str_contains($h5, 'Masa coba') && ! str_contains($h5, 'Mulai masa coba'),
            '2.3 Mulai masa coba: langganan trial, web & API TPQ terbuka; tombol masa coba tidak muncul lagi', "{$k3}/{$k4}/{$a3}/{$k5}");

        // ---------- 3. Sekolah: pilih paket, bayar QRIS ----------
        $this->line('<comment>-- 3. Sekolah: pilih paket & bayar QRIS --</comment>');
        $dSek = $isi('school', 'SMP', ['is_boarding' => '1']);
        $this->web(null, 'POST', '/daftar', $dSek);
        $sek = Company::where('email', $dSek['org_email'])->first();
        $adm = User::where('email', $dSek['admin_email'])->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah');
        [$k2] = $this->web($adm, 'POST', '/langganan/pilih', ['plan_slug' => $bayar->slug, 'cara' => 'va']);
        $galatBank = $this->galat();
        [$k3] = $this->web($adm, 'POST', '/langganan/pilih', ['plan_slug' => $bayar->slug, 'cara' => 'qris']);
        $inv = SubscriptionInvoice::where('company_id', $sek->id)->latest('id')->first();
        [$k4, $h4] = $this->web($adm, 'GET', '/langganan');
        $this->cek($sek && $sek->type === 'school' && (bool) $sek->is_boarding && $adm?->role === 'admin' && $k1 === 402 && str_contains($h1, 'Pilih paket &amp; bayar')
            && $k2 === 302 && str_contains($galatBank, 'bank') && $k3 === 302 && $inv && $inv->status === 'pending' && (float) $inv->total_amount === 75000.0
            && $k4 === 200 && str_contains($h4, $inv->invoice_number) && str_contains($h4, 'https://contoh.invalid/qr-c4.png') && str_contains($h4, 'cek pembayaran'),
            '3.1 Sekolah baru (berasrama) terkunci; VA tanpa bank ditolak; pilih paket QRIS -> tagihan Rp75.000 + kode QR tampil', "{$k1}/{$k2}/{$k3}/{$k4}");

        [$k5, , $l5] = $this->web($adm, 'POST', '/langganan/cek');
        $infoBelum = (string) $this->flash('info');
        app(SubscriptionService::class)->activateFromInvoice($inv->fresh());
        $inv->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
        [$k6, , $l6] = $this->web($adm, 'POST', '/langganan/cek');
        [$k7] = $this->web($adm, 'GET', '/sekolah');
        $this->cek($k5 === 302 && str_contains($infoBelum, 'belum masuk') && $k6 === 302 && str_ends_with(rtrim($l6, '/'), '/sekolah') && $k7 === 200
            && Langganan::aktif($sek->fresh()),
            '3.2 Cek pembayaran: belum bayar = pesan menunggu; setelah lunas langganan aktif & masuk dashboard sekolah', "{$k5}/{$k6}/{$k7}");

        // ---------- 4. Perusahaan: login & menu ----------
        $this->line('<comment>-- 4. Perusahaan: login & menu --</comment>');
        $pt = $this->lembaga('UJI C4 PT Login', 'company');
        $hr = $this->buatUser($pt->id, 'hr', 'HR Login C4');
        $kar = $this->buatUser($pt->id, 'employee', 'Karyawan C4');
        [$k1, , $l1] = $this->web(null, 'POST', '/login', ['email' => $hr->email, 'password' => 'rahasia-uji-c4']);
        [$k2, $h2] = $this->web($kar, 'GET', '/langganan');
        [$k3] = $this->web($kar, 'POST', '/langganan/coba');
        $galatKar = (string) $this->flash('error');
        app(SubscriptionService::class)->startTrial($pt);
        [$k4, , $l4] = $this->web(null, 'POST', '/login', ['email' => $hr->email, 'password' => 'rahasia-uji-c4']);
        $menu = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $menuKar = TenantMenu::untuk($kar->fresh());
        $this->cek($k1 === 302 && str_ends_with($l1, '/langganan') && $k4 === 302 && str_ends_with(rtrim($l4, '/'), '/hr'),
            '4.1 Login HR belum berlangganan -> halaman Langganan; sesudah aktif -> /hr', "{$k1} {$l1} | {$k4} {$l4} | {$this->galatTerakhir}");
        $this->cek($k2 === 200 && str_contains($h2, 'Hanya penanggung jawab') && ! str_contains($h2, 'Pilih &amp; bayar') && $k3 === 302 && $galatKar !== ''
            && in_array('Langganan & Tagihan', $menu, true) && $menuKar === [],
            '4.2 Karyawan hanya melihat "hubungi penanggung jawab" & tidak bisa mulai masa coba; menu HR punya Langganan & Tagihan', "{$k2}/{$k3}");

        // ---------- 5. TPQ lama: masa coba otomatis ----------
        $this->line('<comment>-- 5. TPQ lama: masa coba otomatis --</comment>');
        $lama = $this->lembaga('UJI C4 TPQ Lama', 'pesantren');
        Artisan::call('langganan:trial-pondok-lama');
        $lihat = Artisan::output();
        $belum = ! CompanySubscription::where('company_id', $lama->id)->exists();
        Artisan::call('langganan:trial-pondok-lama', ['--jalankan' => true]);
        $s = CompanySubscription::where('company_id', $lama->id)->first();
        $this->cek(str_contains($lihat, 'UJI C4 TPQ Lama') && $belum && $s && $s->status === 'trial' && $s->expires_at->toDateString() === '2027-01-03'
            && CompanySubscription::where('company_id', $tpq->id)->count() === 1,
            '5.1 Perintah masa coba TPQ lama: tanpa --jalankan hanya menampilkan; dengan --jalankan memberi trial 14 hari; TPQ yang sudah punya langganan tidak disentuh');
    }

    private function gatewayPalsu(): QrisGateway
    {
        return new class implements QrisGateway {
            public array $charges = [];

            public function charge(array $params): array
            {
                $this->charges[] = $params;

                return [
                    'status_code' => '201', 'transaction_id' => 'uji-c4-' . count($this->charges), 'transaction_status' => 'pending',
                    'order_id' => $params['transaction_details']['order_id'], 'gross_amount' => $params['transaction_details']['gross_amount'] . '.00', 'payment_type' => 'qris',
                    'qr_string' => '00020101021226UJIC4QRIS' . $params['transaction_details']['order_id'],
                    'actions' => [['name' => 'generate-qr-code', 'url' => 'https://contoh.invalid/qr-c4.png']],
                ];
            }

            public function status(string $orderId): array
            {
                throw new \RuntimeException("404 Transaction doesn't exist.");
            }

            public function expire(string $orderId): void
            {
            }
        };
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c4-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C4',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '16:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c4-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c4'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: array} */
    private function api(User $u, string $metode, string $url): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c4')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, [], [], [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'REMOTE_ADDR' => '10.9.8.4']));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $j = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($j) ? $j : []];
    }

    /** @return array{0: int, 1: string, 2: string, 3: ?int} status, html, alamat redirect, id pengguna yang masuk */
    private function web(?User $u, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        // uji API sebelumnya (Sanctum) memindah guard bawaan ke 'sanctum'; permintaan web sungguhan selalu mulai dengan guard 'web'
        app('auth')->shouldUse('web');
        app('session.store')->flush();
        if ($u) {
            app('auth')->guard('web')->setUser($u->fresh());
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.4', 'HTTP_REFERER' => url('/daftar')]));
        $masuk = app('auth')->guard('web')->id();
        if ($res->getStatusCode() >= 500) {
            $ex = $res->exception ?? null;
            $this->galatTerakhir = $ex ? (class_basename($ex) . ': ' . mb_substr($ex->getMessage(), 0, 300) . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine()) : 'error 500 tanpa keterangan';
        }
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', ''), $masuk ? (int) $masuk : null];
    }

    private function flash(string $k): mixed
    {
        return app('session.store')->get($k);
    }

    private function adaGalat(string $kunci): bool
    {
        $e = app('session.store')->get('errors');

        return $e && $e->has($kunci);
    }

    private function galat(): string
    {
        $e = app('session.store')->get('errors');

        return $e ? mb_strtolower(implode(' | ', $e->all())) : mb_strtolower((string) app('session.store')->get('error'));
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
