<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Tahap C20: setup alat scan QR lewat QR dari aplikasi HR (kode sekali pakai ditukar kunci baru).
 *
 *   php artisan company:test-c20        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC20 extends Command
{
    protected $signature = 'company:test-c20';

    protected $description = 'Tahap C20: uji QR setup alat scan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'company_scan_settings', 'company_scan_stations',
        'company_scan_logs', 'attendances', 'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C20: QR setup alat scan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('company_scan_stations', 'claim_hash') && Schema::hasColumn('company_scan_stations', 'claimed_at'), 'Kolom kode setup ada di company_scan_stations');
        $rute = [];
        foreach ([['POST', '/api/company/hr/scan/stations/5/kode-setup', 'ScanSetupController@kode'], ['POST', '/api/company/scan/v1/klaim', 'ScanSetupController@tukar']] as [$m, $u, $aksi]) {
            try {
                $r = Route::getRoutes()->match(Request::create($u, $m));
                if (! str_contains((string) $r->getActionName(), $aksi)) {
                    $rute[] = "{$m} {$u} -> " . $r->getActionName();
                }
            } catch (Throwable $e) {
                $rute[] = "{$m} {$u} tidak ada";
            }
        }
        $this->cek(! $rute, 'Route QR setup terdaftar (2)', implode(' | ', $rute));
        if ($this->gagal) {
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
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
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
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-29 09:00:00', $tz));
        $plan = SubscriptionPlan::create(['name' => 'UJI C20 Bulanan', 'slug' => 'uji-c20-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C20', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 253]);
        $x = $this->lembaga('UJI C20 PT X', 'company');
        $y = $this->lembaga('UJI C20 PT Y', 'company');
        foreach ([$x, $y] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
            ScanSetting::create(['company_id' => $c->id, 'enabled' => true, 'phone_mode' => 'bebas', 'kiosk_photo' => false, 'min_out_minutes' => 60]);
        }
        $hr = $this->buatUser($x->id, 'hr', 'HR X C20');
        $kar = $this->buatUser($x->id, 'employee', 'Karyawan X C20');
        [$alatX, $kunciLama] = $this->stasiun($x, 'device');
        [$kios] = $this->stasiun($x, 'kiosk');
        [$alatY] = $this->stasiun($y, 'device');
        $url = fn ($st) => '/api/company/hr/scan/stations/' . $st->id . '/kode-setup';

        // ---------- 1. Kode setup ----------
        $this->line('<comment>-- 1. HR membuat kode setup --</comment>');
        [$s, $j] = $this->api($hr, 'POST', $url($alatX));
        $kode = (string) ($j['data']['code'] ?? '');
        [$s2, $j2] = $this->api($hr, 'GET', '/api/company/hr/scan');
        $a = collect($j2['data']['stations'] ?? [])->firstWhere('id', $alatX->id);
        $this->cek($s === 200 && preg_match('/^[2-9A-HJ-NP-Z]{12}$/', $kode) === 1 && ($j['data']['minutes'] ?? 0) === 15 && ($j['data']['qr_prefix'] ?? '') === 'AQ1'
            && ($a['setup_pending'] ?? null) === true && $alatX->fresh()->claim_hash !== null && ! str_contains((string) $alatX->fresh()->claim_hash, $kode),
            '1.1 HR membuat kode 12 huruf (15 menit); daftar kondisi alat menandai "menunggu setup"; yang disimpan hanya hash', "{$s} " . json_encode($a['setup_pending'] ?? null));
        [$s1] = $this->api($hr, 'POST', $url($kios));
        [$s2] = $this->api($hr, 'POST', $url($alatY));
        [$s3] = $this->api($kar, 'POST', $url($alatX));
        $this->cek($s1 === 422 && $s2 === 404 && $s3 === 403 && $alatY->fresh()->claim_hash === null, '1.2 Ditolak: kios web (422), alat perusahaan lain (404), karyawan (403)', "{$s1} {$s2} {$s3}");

        // ---------- 2. Alat menukar kode ----------
        $this->newLine();
        $this->line('<comment>-- 2. Alat menukar kode dengan kunci baru --</comment>');
        [$s, $j] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => 'ZZZZZZZZZZZZ']);
        [$sp] = $this->alat($kunciLama, 'GET', '/api/company/scan/v1/ping');
        $this->cek($s === 422 && ($j['code'] ?? '') === 'kode_salah' && $sp === 200, '2.1 Kode salah ditolak (422); kunci lama masih berlaku sebelum kode ditukar', "{$s} ping {$sp}");
        $ketik = strtolower(substr($kode, 0, 4) . '-' . substr($kode, 4, 4) . ' ' . substr($kode, 8));
        [$s, $j] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => $ketik]);
        $baru = (string) ($j['key'] ?? '');
        [$p1] = $this->alat($kunciLama, 'GET', '/api/company/scan/v1/ping');
        [$p2, $pj] = $this->alat($baru, 'GET', '/api/company/scan/v1/ping');
        $this->cek($s === 200 && str_starts_with($baru, 'scn_') && strlen($baru) === 44 && ($j['station']['name'] ?? '') === $alatX->name
            && $p1 === 401 && $p2 === 200 && ($pj['station']['name'] ?? '') === $alatX->name,
            '2.2 Kode benar (huruf kecil/strip tetap diterima) -> kunci baru; kunci lama langsung ditolak, kunci baru diterima', "{$s} lama {$p1} baru {$p2}");
        [$s] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => $kode]);
        [$s2, $j2] = $this->api($hr, 'GET', '/api/company/hr/scan');
        $a = collect($j2['data']['stations'] ?? [])->firstWhere('id', $alatX->id);
        $this->cek($s === 422 && ($a['setup_pending'] ?? null) === false && ! empty($a['claimed_at']) && $alatX->fresh()->claim_hash === null,
            '2.3 Kode sekali pakai: ditukar kedua kali ditolak; kondisi alat mencatat waktu dipasang', "{$s} " . json_encode($a['claimed_at'] ?? null));

        // ---------- 3. Kedaluwarsa & kode baru ----------
        $this->newLine();
        $this->line('<comment>-- 3. Kedaluwarsa & kode pengganti --</comment>');
        [, $j] = $this->api($hr, 'POST', $url($alatX));
        $k1 = (string) ($j['data']['code'] ?? '');
        Carbon::setTestNow(now()->addMinutes(16));
        [$s] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => $k1]);
        [$p] = $this->alat($baru, 'GET', '/api/company/scan/v1/ping');
        $this->cek($s === 422 && $p === 200, '3.1 Kode lewat 15 menit ditolak; kunci yang sedang dipakai tetap berlaku', "{$s} ping {$p}");
        [, $j] = $this->api($hr, 'POST', $url($alatX));
        $k2 = (string) ($j['data']['code'] ?? '');
        [, $j] = $this->api($hr, 'POST', $url($alatX));
        $k3 = (string) ($j['data']['code'] ?? '');
        [$s1] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => $k2]);
        [$s2, $j2] = $this->alat('', 'POST', '/api/company/scan/v1/klaim', ['code' => $k3]);
        $this->cek($k2 !== $k3 && $s1 === 422 && $s2 === 200 && str_starts_with((string) ($j2['key'] ?? ''), 'scn_'), '3.2 Kode baru menggantikan kode sebelumnya (yang lama tidak berlaku)', "{$s1} {$s2}");
    }

    private function alat(string $kunci, string $metode, string $url, array $isi = [], array $header = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.27', 'HTTP_X_STATION_KEY' => $kunci, 'CONTENT_TYPE' => 'application/json'];
        foreach ($header as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $req = $metode === 'GET' ? Request::create($url, 'GET', $isi, [], [], $server) : Request::create($url, $metode, [], [], [], $server, json_encode($isi));
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        $md5 = $res instanceof BinaryFileResponse ? md5_file($res->getFile()->getPathname()) : null;
        $teks = $res instanceof BinaryFileResponse ? '' : (string) $res->getContent();
        $json = json_decode($teks, true);

        return [$res->getStatusCode(), is_array($json) ? $json : [], $teks, (string) $res->headers->get('Content-Type', ''), $md5];
    }

    /** @return array{0: ScanStation, 1: string} */
    private function stasiun(Company $c, string $jenis): array
    {
        $kunci = 'scn_' . Str::random(40);
        $st = ScanStation::create(['company_id' => $c->id, 'name' => 'Uji C20 ' . $jenis, 'kind' => $jenis, 'hardware_device_id' => null,
            'key_hash' => hash('sha256', $kunci), 'key_hint' => substr($kunci, 0, 8), 'is_active' => true]);

        return [$st->fresh(), $kunci];
    }

    /** @return array{0: int, 1: string, 2: string, 3: string, 4: string} status, isi, alamat redirect, jenis isi, nama file */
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
    private function api(User $u, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c20')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.17', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token]));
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
            'name' => $nama, 'email' => 'uji-c20-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C20',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C20',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c20-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c20'),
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
