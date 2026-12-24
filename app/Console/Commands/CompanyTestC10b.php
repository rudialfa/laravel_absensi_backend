<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\Ustadz\PesantrenAnalyticsController;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\MutabaahYaumiyah;
use App\Models\Note;
use App\Models\Permission;
use App\Models\Prayer;
use App\Models\Schedule;
use App\Models\SubscriptionPlan;
use App\Models\User;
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
use Throwable;

/**
 * Tahap C10b: tambahan web ustadz — ringkasan hari ini, analitik bulanan & per santri (angka per hari diperbaiki),
 * jadwal sholat hari ini & sebulan, Al-Qur'an (daftar surah, baca, cari, halaman yang dibaca santri).
 *
 *   php artisan company:test-c10b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Tidak memanggil internet (data sholat & Al-Qur'an disiapkan).
 */
class CompanyTestC10b extends Command
{
    protected $signature = 'company:test-c10b';

    protected $description = 'Tahap C10b: uji tambahan web ustadz (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'attendances', 'permissions', 'mutabaah_yaumiyahs', 'notes', 'schedules', 'prayers',
        'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['pondok.web.ringkasan', 'pondok.web.analytics', 'pondok.web.analytics.santri', 'pondok.web.sholat', 'pondok.web.quran',
        'pondok.web.quran.search', 'pondok.web.quran.surah', 'pondok.web.quran.santri'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    public function handle(): int
    {
        $this->info('=== Uji tahap C10b: tambahan web ustadz ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route C10b (' . count(self::ROUTE) . ') ada', implode(', ', $hilang));
        $jaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:pesantren,ustadz', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Semua halaman C10b memakai penjaga tenant.web:pesantren,ustadz (langganan & peran)', implode(', ', $jaga));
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

    private function siapkanQuran(): void
    {
        $info = ['number' => 1, 'name' => 'الفاتحة', 'englishName' => 'Al-Faatiha', 'englishNameTranslation' => 'The Opening', 'numberOfAyahs' => 7, 'revelationType' => 'Meccan'];
        $ayat = ['number' => 1, 'numberInSurah' => 1, 'juz' => 1, 'page' => 1, 'text' => 'بِسْمِ ٱللَّهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ', 'surah' => $info];
        Cache::put('quran:surah_list', [$info], 600);
        Cache::put('quran:surah:1:audio_', [$info + ['ayahs' => [$ayat]], ['ayahs' => [['text' => 'Dengan nama Allah (terjemahan uji C10b).']]]], 600);
        Cache::put('quran:halaman:5', [['ayahs' => [$ayat]], ['ayahs' => [['text' => 'Halaman lima (uji C10b).']]]], 600);
        Cache::put('quran:search:' . md5('sabar:all'), ['count' => 1, 'matches' => [['number' => 153, 'numberInSurah' => 153, 'juz' => 2, 'page' => 23,
            'text' => 'Mohonlah pertolongan dengan sabar (uji C10b).', 'surah' => ['number' => 2, 'name' => 'البقرة', 'englishName' => 'Al-Baqara']]]], 600);
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', $tz)); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C10b Bulanan', 'slug' => 'uji-c10b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C10b', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $tpq = $this->lembaga('UJI C10b TPQ', 'pesantren');
        $tpq->forceFill(['city' => 'KotaUjiC10b'])->save();
        $lain = $this->lembaga('UJI C10b TPQ Lain', 'pesantren');
        foreach ([$tpq, $lain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $ustadz = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C10b');
        $fadil = $this->buatUser($tpq->id, 'santri', 'Fadil C10b');
        $gita = $this->buatUser($tpq->id, 'santri', 'Gita C10b');
        $asing = $this->buatUser($lain->id, 'santri', 'Santri Lain C10b');
        for ($h = 1; $h <= 31; $h++) {
            Prayer::updateOrCreate(['date' => sprintf('2026-12-%02d', $h), 'city' => 'KotaUjiC10b'], ['fajr' => $h === 21 ? '04:11' : '04:12', 'dzuhur' => '11:42', 'ashar' => '15:07', 'maghrib' => '17:58', 'isya' => '19:12', 'source' => 'uji']);
        }
        Attendance::forceCreate(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-18', 'time_in' => '07:20:00', 'status' => 'late', 'late_minutes' => 20]);
        Attendance::forceCreate(['company_id' => $tpq->id, 'user_id' => $gita->id, 'date' => '2026-12-18', 'time_in' => '06:50:00', 'status' => 'on_time', 'late_minutes' => 0]);
        Attendance::forceCreate(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-21', 'time_in' => '06:45:00', 'status' => 'on_time', 'late_minutes' => 0]);
        Permission::forceCreate(['company_id' => $tpq->id, 'user_id' => $gita->id, 'date_permission' => '2026-12-19', 'reason' => 'Sakit C10b', 'is_approved' => true, 'approved_by' => $ustadz->id]);
        Permission::forceCreate(['company_id' => $tpq->id, 'user_id' => $gita->id, 'date_permission' => '2026-12-22', 'reason' => 'Acara keluarga C10b', 'is_approved' => null]);
        MutabaahYaumiyah::create(['company_id' => $tpq->id, 'santri_id' => $fadil->id, 'ustadz_id' => $ustadz->id, 'kitab' => 'quran', 'jilid' => 1, 'halaman_dari' => 5, 'halaman_sampai' => 6,
            'tanggal' => '2026-12-21', 'sesi' => 'pagi', 'keterangan' => 'A']);
        MutabaahYaumiyah::create(['company_id' => $tpq->id, 'santri_id' => $gita->id, 'ustadz_id' => $ustadz->id, 'kitab' => 'iqro', 'jilid' => 3, 'halaman_dari' => 10, 'halaman_sampai' => 10,
            'tanggal' => '2026-12-20', 'sesi' => 'sore', 'keterangan' => 'B-']);
        Note::create(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'created_by' => $ustadz->id, 'type' => 'praise', 'title' => 'Bacaan tartil C10b', 'note' => 'Bagus', 'is_read' => false]);
        Schedule::create(['company_id' => $tpq->id, 'user_id' => $ustadz->id, 'created_by' => $ustadz->id, 'title' => 'Halaqah C10b', 'type' => 'meeting',
            'start_datetime' => '2026-12-21 13:00:00', 'end_datetime' => '2026-12-21 14:00:00', 'status' => 'upcoming', 'is_recurring' => false, 'is_task_duty' => false]);

        // ---------- 1. Ringkasan ----------
        $this->line('<comment>-- 1. Ringkasan hari ini --</comment>');
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/ringkasan');
        $this->cek($k1 === 200 && str_contains($h1, 'Antrean paraf') && str_contains($h1, 'Fadil C10b') && str_contains($h1, '04:11') && str_contains($h1, 'Halaqah C10b')
            && str_contains($h1, 'Bacaan tartil C10b') && str_contains($h1, 'Acara keluarga C10b'),
            '1.1 Ringkasan: santri hari ini, antrean paraf mutaba\'ah, izin menunggu, jadwal sholat, jadwal hari ini, catatan terbaru, ringkasan bulan', "{$k1} {$this->galatTerakhir}");

        // ---------- 2. Analitik ----------
        $this->line('<comment>-- 2. Analitik --</comment>');
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        app('auth')->guard('web')->setUser($ustadz->fresh());
        $api = app(PesantrenAnalyticsController::class)->monthly(Request::create('/api/uji', 'GET', ['month' => 12, 'year' => 2026]))->getData(true);
        app('auth')->forgetGuards();
        $hari = collect($api['data']['per_hari'] ?? [])->keyBy('date');
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/analitik?bulan=2026-12');
        [$k2, $h2] = $this->web($ustadz, 'GET', '/pondok/analitik/santri/' . $fadil->id . '?bulan=2026-12');
        [$k3] = $this->web($ustadz, 'GET', '/pondok/analitik/santri/' . $asing->id . '?bulan=2026-12');
        $this->cek((int) ($hari['2026-12-18']['hadir'] ?? -1) === 2 && (int) ($hari['2026-12-18']['terlambat'] ?? -1) === 1 && (int) ($hari['2026-12-19']['izin'] ?? -1) === 1
            && (int) ($hari['2026-12-21']['hadir'] ?? -1) === 1 && $k1 === 200 && str_contains($h1, 'Paling sering terlambat') && str_contains($h1, 'Fadil C10b')
            && $k2 === 200 && str_contains($h2, '20 mnt') && str_contains($h2, 'Quran 1 hal. 5') && $k3 === 404,
            '2.1 Analitik: angka per hari benar (18 Des hadir 2, telat 1; 19 Des izin 1 — API diperbaiki), paling sering telat, detail santri; santri pondok lain 404',
            json_encode(['18' => $hari['2026-12-18'] ?? null, '19' => $hari['2026-12-19'] ?? null]) . " {$k1}/{$k2}/{$k3} {$this->galatTerakhir}");

        // ---------- 3. Jadwal sholat ----------
        $this->line('<comment>-- 3. Jadwal sholat --</comment>');
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/sholat?bulan=2026-12');
        $this->cek($k1 === 200 && str_contains($h1, '04:11') && str_contains($h1, '31/12') && str_contains($h1, 'KotaUjiC10b'), '3.1 Jadwal sholat hari ini & sebulan (kota pondok)', "{$k1} {$this->galatTerakhir}");

        // ---------- 4. Al-Qur'an ----------
        $this->line("<comment>-- 4. Al-Qur'an --</comment>");
        $this->siapkanQuran();
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/quran');
        $this->siapkanQuran();
        [$k2, $h2] = $this->web($ustadz, 'GET', '/pondok/quran/surah/1');
        $this->siapkanQuran();
        [$k3, $h3] = $this->web($ustadz, 'GET', '/pondok/quran/cari?q=sabar');
        [$k4, $h4] = $this->web($ustadz, 'GET', '/pondok/quran/cari?q=ab');
        $this->siapkanQuran();
        [$k5, $h5] = $this->web($ustadz, 'GET', '/pondok/quran/santri/' . $fadil->id);
        [$k6] = $this->web($ustadz, 'GET', '/pondok/quran/santri/' . $asing->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Al-Faatiha') && str_contains($h1, 'Gita C10b') && $k2 === 200 && str_contains($h2, 'terjemahan uji C10b')
            && $k3 === 200 && str_contains($h3, 'dengan sabar (uji C10b)') && $k4 === 200 && str_contains($h4, 'minimal 3')
            && $k5 === 200 && str_contains($h5, 'Hal. 5') && str_contains($h5, '2 halaman berbeda') && str_contains($h5, 'Halaman lima (uji C10b)') && $k6 === 404,
            "4.1 Al-Qur'an ustadz: daftar & baca surah, cari ayat (minimal 3 huruf), halaman yang sudah dibaca santri; santri pondok lain 404", "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$this->galatTerakhir}");

        // ---------- 5. Menu & akses ----------
        $this->line('<comment>-- 5. Menu & akses --</comment>');
        $menu = collect(TenantMenu::untuk($ustadz->fresh()))->flatten(1)->pluck('label')->all();
        [$k1] = $this->web($fadil, 'GET', '/pondok/ringkasan');
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k2] = $this->web($ustadz, 'GET', '/pondok/analitik');
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek(! array_diff(['Dashboard', 'Ringkasan Hari Ini', 'Analitik', 'Jadwal Sholat', "Al-Qur'an", "Mutaba'ah & Tahfidz", 'Catatan Santri'], $menu) && $k1 === 302 && $k2 === 402,
            "7.1 Menu ustadz: Ringkasan, Analitik, Jadwal Sholat, Al-Qur'an; santri dialihkan; langganan habis 402", "{$k1}/{$k2} " . implode(',', $menu));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10b');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10b');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c10b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C10b',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c10b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c10b'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: string, 2: string, 3: ?int, 4: string} status, isi, alamat redirect, id pengguna, content-type */
    private function web(?User $u, string $metode, string $url, array $isi = [], array $files = []): array
    {
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        app('session.store')->flush();
        if ($u) {
            app('auth')->guard('web')->setUser($u->fresh());
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $files,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.11', 'HTTP_REFERER' => url('/pondok')]));
        $masuk = app('auth')->guard('web')->id();
        if ($res->getStatusCode() >= 500) {
            $ex = $res->exception ?? null;
            $this->galatTerakhir = $ex ? (class_basename($ex) . ': ' . mb_substr($ex->getMessage(), 0, 300) . ' @ ' . basename($ex->getFile()) . ':' . $ex->getLine()) : 'error 500';
        }
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $isiRes = $res instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($res->getFile()->getPathname()) : (string) $res->getContent();

        return [$res->getStatusCode(), $isiRes, (string) $res->headers->get('Location', ''), $masuk ? (int) $masuk : null, (string) $res->headers->get('Content-Type', '')];
    }

    /** @return array<int, string> */
    private function kunciGalat(): array
    {
        $e = app('session.store')->get('errors');

        return $e ? array_keys($e->getBag('default')->toArray()) : [];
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
