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
 * Tahap C19: lampu flash alat scan QR (mati/redup/terang) + API kondisi alat untuk aplikasi HR.
 *
 *   php artisan company:test-c19        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC19 extends Command
{
    protected $signature = 'company:test-c19';

    protected $description = 'Tahap C19: uji lampu alat scan & API kondisi alat HR (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'company_scan_settings', 'company_scan_stations',
        'company_scan_logs', 'attendances', 'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C19: lampu alat scan + kondisi alat di aplikasi HR ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('company_scan_stations', 'lamp_mode'), 'Kolom company_scan_stations.lamp_mode ada');
        $rute = [];
        foreach ([['GET', '/api/company/hr/scan', 'HrScanApiController@index'], ['PUT', '/api/company/hr/scan/stations/5', 'HrScanApiController@update']] as [$m, $u, $aksi]) {
            try {
                $r = Route::getRoutes()->match(Request::create($u, $m));
                if (! str_contains((string) $r->getActionName(), $aksi)) {
                    $rute[] = "{$m} {$u} -> " . $r->getActionName();
                }
            } catch (Throwable $e) {
                $rute[] = "{$m} {$u} tidak ada";
            }
        }
        $this->cek(! $rute, 'Route API kondisi alat HR terdaftar (2)', implode(' | ', $rute));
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
        Carbon::setTestNow(Carbon::parse('2026-12-28 09:00:00', config('app.timezone')));
        $plan = SubscriptionPlan::create(['name' => 'UJI C19 Bulanan', 'slug' => 'uji-c19-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C19', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 251]);
        $x = $this->lembaga('UJI C19 PT X', 'company');
        $y = $this->lembaga('UJI C19 PT Y', 'company');
        foreach ([$x, $y] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
            ScanSetting::create(['company_id' => $c->id, 'enabled' => true, 'phone_mode' => 'bebas', 'kiosk_photo' => false, 'min_out_minutes' => 60]);
        }
        $hr = $this->buatUser($x->id, 'hr', 'HR X C19');
        $kar = $this->buatUser($x->id, 'employee', 'Karyawan X C19');
        $sa = $this->buatUser(null, 'superadmin', 'Superadmin C19');
        [$alatX, $kunciX] = $this->stasiun($x, 'device');
        [$kios] = $this->stasiun($x, 'kiosk');
        [$alatY] = $this->stasiun($y, 'device');

        // ---------- 1. Ping ----------
        $this->line('<comment>-- 1. Lampu lewat ping --</comment>');
        [$s, $j] = $this->alat($kunciX, 'GET', '/api/company/scan/v1/ping', [], ['X-Battery' => '64', 'X-Charging' => '0', 'X-Firmware-Build' => '2', 'X-Firmware-Version' => 'c19e']);
        $this->cek($s === 200 && ($j['device']['lamp'] ?? null) === 'mati' && $alatX->fresh()->lamp_mode === 'mati', '1.1 Alat baru: lampu mati (bawaan), dikirim lewat ping device.lamp', json_encode($j['device'] ?? null));

        // ---------- 2. API HR ----------
        $this->newLine();
        $this->line('<comment>-- 2. API kondisi alat (aplikasi HR) --</comment>');
        [$s, $j] = $this->api($hr, 'GET', '/api/company/hr/scan');
        $st = collect($j['data']['stations'] ?? []);
        $a = $st->firstWhere('id', $alatX->id);
        $this->cek($s === 200 && $st->count() === 2 && $st->firstWhere('id', $alatY->id) === null && ($a['online'] ?? null) === true && ($a['battery_pct'] ?? null) === 64
            && ($a['firmware_version'] ?? '') === 'c19e' && ($a['lamp_mode'] ?? '') === 'mati' && ($a['accepting'] ?? null) === true
            && ($st->firstWhere('id', $kios->id)['kind_label'] ?? '') === 'Kios web' && ($j['data']['settings']['enabled'] ?? null) === true
            && isset($j['data']['today']['masuk'], $j['data']['lamp_modes']['redup']),
            '2.1 HR melihat 2 stasiun perusahaannya (alat online, baterai 64%, firmware c19e, kios), pengaturan & ringkasan hari ini', "{$s} " . json_encode($a));
        [$s, $j] = $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $alatX->id, ['lamp_mode' => 'terang']);
        [$s2, $j2] = $this->alat($kunciX, 'GET', '/api/company/scan/v1/ping');
        $this->cek($s === 200 && ($j['data']['lamp_mode'] ?? '') === 'terang' && ($j2['device']['lamp'] ?? '') === 'terang',
            '2.2 HR menyalakan lampu "terang" dari aplikasi; ping berikutnya alat menerima "terang"', "{$s} " . json_encode($j2['device'] ?? null));
        [$s1] = $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $kios->id, ['lamp_mode' => 'redup']);
        [$s2] = $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $alatX->id, ['lamp_mode' => 'disko']);
        [$s3] = $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $alatY->id, ['lamp_mode' => 'redup']);
        [$s4] = $this->api($kar, 'GET', '/api/company/hr/scan');
        $this->cek($s1 === 422 && $s2 === 422 && $s3 === 404 && $s4 === 403 && $alatY->fresh()->lamp_mode === 'mati',
            '2.3 Ditolak: lampu untuk kios, pilihan asal, stasiun perusahaan lain (404), karyawan (403)', "{$s1} {$s2} {$s3} {$s4}");
        [$s, $j] = $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $alatX->id, ['is_active' => false]);
        $nonaktif = $alatX->fresh()->is_active === false && ($j['data']['accepting'] ?? null) === false;
        $this->api($hr, 'PUT', '/api/company/hr/scan/stations/' . $alatX->id, ['is_active' => true]);
        $this->cek($s === 200 && $nonaktif && $alatX->fresh()->is_active === true, '2.4 HR menonaktifkan & mengaktifkan stasiun dari aplikasi', (string) $s);

        // ---------- 3. Web ----------
        $this->newLine();
        $this->line('<comment>-- 3. Web HR & superadmin --</comment>');
        [$s] = $this->web($hr, 'PUT', '/absen-scan/stasiun/' . $alatX->id, ['name' => $alatX->name, 'is_active' => '1', 'lamp_mode' => 'redup']);
        [$s2] = $this->web($hr, 'PUT', '/absen-scan/stasiun/' . $kios->id, ['name' => $kios->name, 'is_active' => '1', 'lamp_mode' => 'terang']);
        [$s3, $html] = $this->web($hr, 'GET', '/absen-scan');
        $this->cek($s === 302 && $alatX->fresh()->lamp_mode === 'redup' && $s2 === 302 && $kios->fresh()->lamp_mode === 'mati'
            && $s3 === 200 && str_contains($html, 'name="lamp_mode"') && str_contains($html, 'lampu redup'),
            '3.1 Web HR: lampu alat jadi redup; kios tetap tanpa lampu; halaman menampilkan pilihan & kondisi "lampu redup"', "{$s} {$s2} {$s3}");
        [$s] = $this->web($sa, 'PUT', '/superadmin/absen-scan/' . $alatY->id, ['name' => $alatY->name, 'is_active' => '1', 'lamp_mode' => 'terang']);
        [$s2] = $this->web($sa, 'PUT', '/superadmin/absen-scan/' . $alatY->id, ['name' => $alatY->name, 'is_active' => '1', 'lamp_mode' => 'ngawur']);
        [$s3, $html] = $this->web($sa, 'GET', '/superadmin/absen-scan?company_id=' . $y->id);
        $this->cek($s === 302 && $s2 === 302 && $alatY->fresh()->lamp_mode === 'terang' && $s3 === 200 && str_contains($html, 'name="lamp_mode"'),
            '3.2 Superadmin mengatur lampu alat pelanggan; nilai asal diabaikan (tetap terang)', "{$s} {$s2} {$s3}");
    }

    /** Permintaan dari alat / kios. @return array{0: int, 1: array, 2: string, 3: string, 4: ?string} status, json, isi, jenis isi, md5 file */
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
        $st = ScanStation::create(['company_id' => $c->id, 'name' => 'Uji C19 ' . $jenis, 'kind' => $jenis, 'hardware_device_id' => null,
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
        $token = $this->token[$u->id] ??= $u->createToken('uji-c19')->plainTextToken;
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
            'name' => $nama, 'email' => 'uji-c19-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C19',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C19',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c19-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c19'),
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
