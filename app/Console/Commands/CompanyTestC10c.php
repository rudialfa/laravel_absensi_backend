<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C10c: absen ustadz (selfie + GPS) & tandai absen santri oleh ustadz (foto santri + GPS ustadz) lewat web pondok.
 *
 *   php artisan company:test-c10c        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; foto uji dihapus.
 */
class CompanyTestC10c extends Command
{
    protected $signature = 'company:test-c10c';

    protected $description = 'Tahap C10c: uji absen ustadz & tandai absen santri lewat web (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'attendances', 'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['pondok.web.absen.self', 'pondok.web.absen.self.store', 'pondok.web.mark', 'pondok.web.mark.store'];

    private const FOTO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> */
    private array $berkas = [];

    /** @var array<int, int> */
    private array $uid = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C10c: absen ustadz & tandai absen santri lewat web ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; foto uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route C10c (' . count(self::ROUTE) . ') ada', implode(', ', $hilang));
        $jaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:pesantren,ustadz', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Semua halaman C10c memakai penjaga tenant.web:pesantren,ustadz (langganan & peran)', implode(', ', $jaga));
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
            $this->catatBerkas();
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_unique(array_filter($this->berkas)) as $f) {
                if (File::exists(public_path($f))) {
                    File::delete(public_path($f));
                }
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_filter(array_unique($this->berkas), fn ($f) => $f && File::exists(public_path($f)));
        $this->cek(! $sisa, 'Foto uji sudah dihapus dari public/image/attendance', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function catatBerkas(): void
    {
        if ($this->uid) {
            foreach (Attendance::whereIn('user_id', $this->uid)->get(['photo_in', 'photo_out']) as $a) {
                $this->berkas[] = (string) $a->photo_in;
                $this->berkas[] = (string) $a->photo_out;
            }
        }
    }

    private function galat(): string
    {
        return (string) app('session.store')->get('error');
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:15', $tz)); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C10c Bulanan', 'slug' => 'uji-c10c-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C10c', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $tpq = $this->lembaga('UJI C10c TPQ', 'pesantren');
        $lain = $this->lembaga('UJI C10c TPQ Lain', 'pesantren');
        foreach ([$tpq, $lain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $ustadz = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C10c');
        $fadil = $this->buatUser($tpq->id, 'santri', 'Fadil C10c');
        $gita = $this->buatUser($tpq->id, 'santri', 'Gita C10c');
        $asing = $this->buatUser($lain->id, 'santri', 'Santri Lain C10c');
        $this->uid = [(int) $ustadz->id, (int) $fadil->id, (int) $gita->id];
        $di = ['latitude' => '-7.5600100', 'longitude' => '110.8200100'];
        $jauh = ['latitude' => '-7.6000000', 'longitude' => '110.9000000'];

        // ---------- 1. Absen ustadz ----------
        $this->line('<comment>-- 1. Absen ustadz sendiri (selfie + GPS) --</comment>');
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/absen-saya');
        [$k2] = $this->web($ustadz, 'POST', '/pondok/absen-saya', $jauh + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $g2 = $this->galat();
        [$k3] = $this->web($ustadz, 'POST', '/pondok/absen-saya', $di + ['aksi' => 'masuk', 'photo' => 'bukan-foto']);
        $g3 = $this->kunciGalat();
        $kosong = ! Attendance::where('user_id', $ustadz->id)->exists();
        [$k4] = $this->web($ustadz, 'POST', '/pondok/absen-saya', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $a = Attendance::where('user_id', $ustadz->id)->first();
        $fotoMasuk = $a?->photo_in && File::exists(public_path($a->photo_in));
        $this->catatBerkas();
        [$k5] = $this->web($ustadz, 'POST', '/pondok/absen-saya', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $g5 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'id="kamera"') && str_contains($h1, 'Absen masuk') && $k2 === 302 && str_contains($g2, 'luar radius')
            && $k3 === 302 && in_array('photo', $g3, true) && $kosong && $k4 === 302 && $a && substr((string) $a->time_in, 0, 5) === '08:15' && $a->status === 'late'
            && (int) $a->late_minutes === 15 && $a->in_method === 'web' && $fotoMasuk && $k5 === 302 && str_contains($g5, 'sudah check-in')
            && Attendance::where('user_id', $ustadz->id)->count() === 1,
            '1.1 Absen masuk ustadz 08:15 (jam masuk 08:00 = terlambat 15 menit) lewat API yang sama + foto selfie, cara "web"; luar radius, foto rusak & dua kali ditolak',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} {$g2} | " . implode(',', $g3) . " | {$g5} " . json_encode($a?->only(['time_in', 'status', 'late_minutes', 'in_method'])) . " {$this->galatTerakhir}");
        Carbon::setTestNow(Carbon::parse('2026-12-21 16:00', $tz));
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/absen-saya');
        [$k2] = $this->web($ustadz, 'POST', '/pondok/absen-saya', $di + ['aksi' => 'pulang', 'photo' => self::FOTO]);
        $a = $a->fresh();
        $this->catatBerkas();
        [$k3, $h3] = $this->web($ustadz, 'GET', '/pondok/absen-saya');
        [$k4, $h4] = $this->web($ustadz, 'GET', '/pondok');
        $this->cek($k1 === 200 && str_contains($h1, 'Absen pulang') && $k2 === 302 && substr((string) $a->time_out, 0, 5) === '16:00' && (int) $a->early_leave_minutes === 60
            && $a->out_method === 'web' && $a->photo_out && File::exists(public_path($a->photo_out)) && $k3 === 200 && str_contains($h3, 'sudah lengkap') && str_contains($h3, '21/12/2026')
            && $k4 === 200 && str_contains($h4, route('pondok.web.absen.self')),
            '1.2 Absen pulang 16:00 (jam pulang 17:00 = pulang cepat 60 menit) + foto; riwayat bulan ini; tombol "Absen lewat web" di dashboard', "{$k1}/{$k2}/{$k3}/{$k4} {$this->galatTerakhir}");

        // ---------- 2. Tandai absen santri ----------
        $this->line('<comment>-- 2. Tandai absen santri (foto + GPS ustadz) --</comment>');
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:20', $tz));
        [$k1, $h1] = $this->web($ustadz, 'GET', '/pondok/tandai-absen');
        [$k2] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $fadil->id, 'aksi' => 'masuk', 'alasan' => 'HP tertinggal C10c']);
        $g2 = $this->kunciGalat();
        [$k3] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $jauh + ['santri_id' => $fadil->id, 'aksi' => 'masuk', 'alasan' => 'HP tertinggal C10c'], ['foto' => $this->gambar('f.png')]);
        $g3 = $this->galat();
        [$k4] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $asing->id, 'aksi' => 'masuk', 'alasan' => 'HP tertinggal C10c'], ['foto' => $this->gambar('f.png')]);
        $g4 = $this->galat();
        [$k5] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $gita->id, 'aksi' => 'pulang', 'alasan' => 'Pulang duluan C10c'], ['foto' => $this->gambar('f.png')]);
        $g5 = $this->galat();
        $kosong = ! Attendance::whereIn('user_id', [$fadil->id, $gita->id, $asing->id])->exists();
        [$k6] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $fadil->id, 'aksi' => 'masuk', 'alasan' => 'HP tertinggal C10c'], ['foto' => $this->gambar('f.png')]);
        $s = Attendance::where('user_id', $fadil->id)->first();
        $fotoSantri = $s?->photo_in && File::exists(public_path($s->photo_in));
        $this->catatBerkas();
        [$k7] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $fadil->id, 'aksi' => 'masuk', 'alasan' => 'Dobel C10c'], ['foto' => $this->gambar('f.png')]);
        $g7 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'Fadil C10c') && ! str_contains($h1, 'Santri Lain C10c') && $k2 === 302 && in_array('foto', $g2, true)
            && $k3 === 302 && str_contains($g3, 'luar radius') && $k4 === 302 && str_contains($g4, 'tidak ditemukan') && $k5 === 302 && str_contains($g5, 'belum absen masuk') && $kosong
            && $k6 === 302 && $s && substr((string) $s->time_in, 0, 5) === '08:20' && (int) $s->late_minutes === 20 && $s->status === 'late' && (int) $s->marked_by === (int) $ustadz->id
            && $s->face_verified == false && $s->in_method === 'ustadz_web' && str_contains((string) $s->note, 'Ditandai ustadz Ustadz C10c lewat web (tanpa cocok wajah): HP tertinggal C10c')
            && $fotoSantri && $k7 === 302 && str_contains($g7, 'sudah absen masuk'),
            '2.1 Tandai masuk santri 08:20 (telat 20 menit) dengan foto + lokasi ustadz + alasan, tercatat "tanpa cocok wajah"; tanpa foto, luar radius, santri pondok lain, pulang sebelum masuk & dobel ditolak',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} " . implode(',', $g2) . " | {$g3} | {$g4} | {$g5} | {$g7} " . json_encode($s?->only(['time_in', 'late_minutes', 'in_method', 'note'])) . " {$this->galatTerakhir}");
        Carbon::setTestNow(Carbon::parse('2026-12-21 15:30', $tz));
        [$k1] = $this->web($ustadz, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $fadil->id, 'aksi' => 'pulang', 'alasan' => 'Dijemput orang tua C10c'], ['foto' => $this->gambar('f.png')]);
        $s = $s->fresh();
        $this->catatBerkas();
        [$k2, $h2] = $this->web($ustadz, 'GET', '/pondok/absensi');
        $this->cek($k1 === 302 && substr((string) $s->time_out, 0, 5) === '15:30' && (int) $s->early_leave_minutes === 90 && $s->out_method === 'ustadz_web'
            && str_contains((string) $s->note, 'Pulang: Ditandai ustadz') && $s->photo_out && File::exists(public_path($s->photo_out))
            && $k2 === 200 && str_contains($h2, route('pondok.web.mark')),
            '2.2 Tandai pulang santri 15:30 (pulang cepat 90 menit) + foto; halaman absensi punya tautan tandai absen lewat web', "{$k1}/{$k2} " . json_encode($s->only(['time_out', 'early_leave_minutes', 'out_method'])) . " {$this->galatTerakhir}");

        // ---------- 3. Menu & akses ----------
        $this->line('<comment>-- 3. Menu & akses --</comment>');
        $menu = collect(TenantMenu::untuk($ustadz->fresh()))->flatten(1)->pluck('label')->all();
        [$k1] = $this->web($fadil, 'GET', '/pondok/tandai-absen');
        [$k2] = $this->web($fadil, 'POST', '/pondok/tandai-absen', $di + ['santri_id' => $gita->id, 'aksi' => 'masuk', 'alasan' => 'Iseng C10c'], ['foto' => $this->gambar('f.png')]);
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k3] = $this->web($ustadz, 'GET', '/pondok/absen-saya');
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek(! array_diff(['Absen Saya', 'Tandai Absen Santri', 'Absensi'], $menu) && $k1 === 302 && $k2 === 302 && ! Attendance::where('user_id', $gita->id)->exists() && $k3 === 402,
            '3.1 Menu ustadz: Absen Saya & Tandai Absen Santri; santri tidak bisa membuka / memakai; langganan habis 402', "{$k1}/{$k2}/{$k3} " . implode(',', $menu));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10c');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10c');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c10c-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C10c',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c10c-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c10c'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.12', 'HTTP_REFERER' => url('/pondok')]));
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
