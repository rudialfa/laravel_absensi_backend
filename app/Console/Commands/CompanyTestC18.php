<?php

namespace App\Console\Commands;

use App\Models\AppNotification;
use App\Models\Company;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\CompanyScan\PeringatanAlat;
use App\Services\FcmService;
use App\Support\CompanySettings;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C18: peringatan alat scan (offline di jam kerja, online lagi, baterai lemah, antrean menumpuk).
 *
 *   php artisan company:test-c18        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Push FCM dimatikan selama uji (tidak ada notifikasi ke HP).
 */
class CompanyTestC18 extends Command
{
    protected $signature = 'company:test-c18';

    protected $description = 'Tahap C18: uji peringatan alat scan ke HR & superadmin (FCM dimatikan, data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'company_scan_settings', 'company_scan_stations',
        'app_notifications', 'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C18: peringatan alat scan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Push FCM dimatikan.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('company_scan_settings', 'alert_enabled') && Schema::hasColumn('company_scan_stations', 'alert_offline_at')
            && Schema::hasColumn('company_scan_stations', 'alert_battery_at') && Schema::hasColumn('company_scan_stations', 'alert_queue_at'), 'Kolom peringatan alat ada');
        $terjadwal = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'scan:alat-cek'));
        $this->cek($terjadwal !== null && $terjadwal->expression === '*/5 * * * *', 'scan:alat-cek terjadwal tiap 5 menit', $terjadwal?->expression ?? 'tidak ada');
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
        app()->instance(FcmService::class, new class extends FcmService {
            public function isConfigured(): bool
            {
                return false;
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
            app()->forgetInstance(FcmService::class);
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

    private function n(User $u, string $jenis, ?array $stasiun = null): int
    {
        return AppNotification::where('user_id', $u->id)->where('type', $jenis)
            ->when($stasiun, fn ($q) => $q->where('reference_type', 'ScanStation')->whereIn('reference_id', $stasiun))->count();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', $tz)); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C18 Bulanan', 'slug' => 'uji-c18-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C18', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 252]);
        $x = $this->lembaga('UJI C18 PT X', 'company');
        $y = $this->lembaga('UJI C18 PT Y', 'company');
        foreach ([$x, $y] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
            CompanySettings::save($c, [1, 2, 3, 4, 5], null);
        }
        ScanSetting::create(['company_id' => $x->id, 'enabled' => true, 'phone_mode' => 'bebas', 'kiosk_photo' => false, 'min_out_minutes' => 60]);
        ScanSetting::create(['company_id' => $y->id, 'enabled' => true, 'phone_mode' => 'bebas', 'kiosk_photo' => false, 'min_out_minutes' => 60])->forceFill(['alert_enabled' => false])->save();
        $hrX = $this->buatUser($x->id, 'hr', 'HR X C18');
        $hrY = $this->buatUser($y->id, 'hr', 'HR Y C18');
        $sa = $this->buatUser(null, 'superadmin', 'Superadmin C18');
        [$a] = $this->stasiun($x, 'device');
        [$k] = $this->stasiun($x, 'kiosk');
        [$nBaru] = $this->stasiun($x, 'device');
        [$mati] = $this->stasiun($x, 'device');
        [$b] = $this->stasiun($y, 'device');
        $lalu = now()->subMinutes(20);
        foreach ([$a, $k, $b, $mati] as $st) {
            $st->forceFill(['last_seen_at' => $lalu])->save();
        }
        $mati->forceFill(['is_active' => false])->save();
        $semua = [$a->id, $k->id, $b->id, $nBaru->id, $mati->id];
        $p = app(PeringatanAlat::class);

        // ---------- 1. Offline ----------
        $this->line('<comment>-- 1. Alat offline --</comment>');
        $h = $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.offline') === 2 && $this->n($sa, 'scan_device.offline', $semua) === 3 && $this->n($hrY, 'scan_device.offline') === 0
            && $a->fresh()->alert_offline_at !== null && $this->n($sa, 'scan_device.offline', [$nBaru->id, $mati->id]) === 0,
            '1.1 20 menit tanpa kabar di jam kerja: HR X dapat 2 (alat + kios), superadmin 3; HR Y mematikan peringatan; alat belum pernah terhubung & nonaktif dilewati',
            json_encode([$h, $this->n($hrX, 'scan_device.offline'), $this->n($sa, 'scan_device.offline', $semua), $this->n($hrY, 'scan_device.offline')]));
        $isi = AppNotification::where('user_id', $hrX->id)->where('type', 'scan_device.offline')->where('reference_id', $a->id)->first();
        $isiSa = AppNotification::where('user_id', $sa->id)->where('type', 'scan_device.offline')->where('reference_id', $a->id)->first();
        $this->cek($isi && str_contains((string) $isi->body, $a->name) && str_contains((string) $isi->body, $lalu->copy()->timezone($tz)->format('H:i'))
            && $isiSa && str_contains((string) $isiSa->body, 'UJI C18 PT X') && $isi->category === 'system',
            '1.2 Isi peringatan: nama stasiun + jam terakhir terhubung; superadmin juga melihat nama perusahaan', (string) $isi?->body);
        $p->periksa();
        Carbon::setTestNow(now()->addMinutes(30));
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.offline') === 2 && $this->n($sa, 'scan_device.offline', $semua) === 3,
            '1.3 Pemeriksaan berikutnya (masih offline) tidak mengirim ulang', (string) $this->n($hrX, 'scan_device.offline'));
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', $tz));

        // ---------- 2. Jam kerja ----------
        $this->newLine();
        $this->line('<comment>-- 2. Hanya di jam kerja --</comment>');
        $jk = fn (string $w) => $p->jamKerja($x->fresh(), Carbon::parse($w, $tz));
        $this->cek($jk('2026-12-28 10:00') && $jk('2026-12-28 07:05') && $jk('2026-12-28 17:55') && ! $jk('2026-12-28 06:30') && ! $jk('2026-12-28 18:30')
            && ! $jk('2026-12-28 22:00') && ! $jk('2026-12-27 10:00') && ! $jk('2026-12-26 10:00'),
            '2.1 Jam kerja 08:00-17:00: dipantau 07:00-18:00 hari kerja; malam, Sabtu & Minggu tidak', '');
        [$malam] = $this->stasiun($x, 'device');
        Carbon::setTestNow(Carbon::parse('2026-12-28 22:00:00', $tz));
        $malam->forceFill(['last_seen_at' => now()->subMinutes(40)])->save();
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.offline', [$malam->id]) === 0 && $malam->fresh()->alert_offline_at === null,
            '2.2 Alat mati pukul 21:20 (di luar jam kerja): tidak ada peringatan malam hari');
        Carbon::setTestNow(Carbon::parse('2026-12-29 07:30:00', $tz));
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.offline', [$malam->id]) === 1, '2.3 Masih mati keesokan paginya (07:30, jam pantau): peringatan dikirim');
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', $tz));

        // ---------- 3. Online lagi ----------
        $this->newLine();
        $this->line('<comment>-- 3. Online lagi --</comment>');
        $a->forceFill(['last_seen_at' => now()])->save();
        $p->periksa();
        $on = AppNotification::where('user_id', $hrX->id)->where('type', 'scan_device.online')->where('reference_id', $a->id)->first();
        $this->cek($on && $this->n($sa, 'scan_device.online', [$a->id]) === 1 && $a->fresh()->alert_offline_at === null && str_contains((string) $on->body, 'tersambung kembali'),
            '3.1 Alat tersambung lagi: HR & superadmin dapat "online lagi", tanda offline dihapus', (string) $on?->body);
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.online', [$a->id]) === 1, '3.2 Tidak dikirim ulang');

        // ---------- 4. Baterai ----------
        $this->newLine();
        $this->line('<comment>-- 4. Baterai lemah --</comment>');
        $a->forceFill(['battery_pct' => 15, 'charging' => false, 'status_at' => now()])->save();
        $p->periksa();
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.battery_low', [$a->id]) === 1 && $this->n($sa, 'scan_device.battery_low', [$a->id]) === 1 && $a->fresh()->alert_battery_at !== null,
            '4.1 Baterai 15% tidak mengisi: HR & superadmin dapat 1 peringatan (tidak berulang)');
        $a->forceFill(['battery_pct' => 25])->save();
        $p->periksa();
        $tetap = $a->fresh()->alert_battery_at !== null;
        $a->forceFill(['battery_pct' => 35])->save();
        $p->periksa();
        $pulih = $a->fresh()->alert_battery_at === null;
        $a->forceFill(['battery_pct' => 12, 'charging' => true])->save();
        $p->periksa();
        $a->forceFill(['battery_pct' => 40, 'charging' => false, 'status_at' => now()->subMinutes(30)])->save();
        $this->cek($tetap && $pulih && $this->n($hrX, 'scan_device.battery_low', [$a->id]) === 1,
            '4.2 25% belum dianggap pulih; 35% pulih; 12% tapi sedang mengisi tidak diperingatkan', json_encode([$tetap, $pulih]));
        $k->forceFill(['battery_pct' => 5, 'charging' => false, 'status_at' => now()])->save();
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.battery_low', [$k->id]) === 0, '4.3 Kios web tidak diperiksa baterainya');

        // ---------- 5. Antrean ----------
        $this->newLine();
        $this->line('<comment>-- 5. Antrean menumpuk --</comment>');
        $a->forceFill(['pending_scans' => 60, 'status_at' => now(), 'battery_pct' => 80])->save();
        $p->periksa();
        $p->periksa();
        $this->cek($this->n($sa, 'scan_device.queue', [$a->id]) === 1 && $this->n($hrX, 'scan_device.queue') === 0,
            '5.1 60 scan menunggu di alat: superadmin dapat 1 peringatan, HR tidak');
        $a->forceFill(['pending_scans' => 3])->save();
        $p->periksa();
        $this->cek($a->fresh()->alert_queue_at === null, '5.2 Antrean terkirim (3 tersisa): tanda dihapus');

        // ---------- 6. Tutup & perintah ----------
        $this->newLine();
        $this->line('<comment>-- 6. Stasiun tutup & perintah --</comment>');
        ScanSetting::where('company_id', $x->id)->update(['enabled' => false]);
        $a->forceFill(['last_seen_at' => now()->subHour(), 'alert_offline_at' => null])->save();
        $p->periksa();
        $this->cek($this->n($hrX, 'scan_device.offline', [$a->id]) === 1, '6.1 HR mematikan absen scan: alat tidak diperingatkan lagi');
        ScanSetting::where('company_id', $x->id)->update(['enabled' => true]);
        $kode = Artisan::call('scan:alat-cek');
        $this->cek($kode === 0 && str_contains(Artisan::output(), 'diperiksa'), '6.2 php artisan scan:alat-cek berjalan', trim(Artisan::output()));

        // ---------- 7. Web HR ----------
        $this->newLine();
        $this->line('<comment>-- 7. Web HR --</comment>');
        [$s, $html] = $this->web($hrX, 'GET', '/absen-scan');
        $dasar = ['enabled' => '1', 'phone_mode' => 'bebas', 'min_out_minutes' => '60', 'qr_mode' => 'kartu_dan_aplikasi'];
        [$s2] = $this->web($hrX, 'PUT', '/absen-scan/pengaturan', $dasar);
        $mati2 = ScanSetting::untuk($x->id)->alert_enabled === false;
        [$s3] = $this->web($hrX, 'PUT', '/absen-scan/pengaturan', $dasar + ['alert_enabled' => '1']);
        $this->cek($s === 200 && str_contains($html, 'name="alert_enabled"') && $s2 === 302 && $mati2 && $s3 === 302 && ScanSetting::untuk($x->id)->alert_enabled === true
            && (new ScanSetting())->forceFill(ScanSetting::DEFAULTS)->alert_enabled === true,
            '7.1 HR mengatur "Peringatan alat" di web (bawaan: aktif)', "{$s} {$s2} {$s3}");
    }

    /** @return array{0: ScanStation, 1: string} */
    private function stasiun(Company $c, string $jenis): array
    {
        $kunci = 'scn_' . Str::random(40);
        $st = ScanStation::create(['company_id' => $c->id, 'name' => 'Uji C18 ' . $jenis, 'kind' => $jenis, 'hardware_device_id' => null,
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
        $token = $this->token[$u->id] ??= $u->createToken('uji-c18')->plainTextToken;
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
            'name' => $nama, 'email' => 'uji-c18-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C18',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C18',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c18-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c18'),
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
