<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Web\AbsenWeb;
use App\Support\Web\KaryawanMenu;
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
 * Tahap C7: web karyawan perusahaan — beranda, absen selfie + GPS (dinyalakan HR), riwayat, shift & libur; pengaturan HR absen web.
 *
 *   php artisan company:test-c7        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; foto absen uji dihapus di akhir.
 */
class CompanyTestC7 extends Command
{
    protected $signature = 'company:test-c7';

    protected $description = 'Tahap C7: uji web karyawan & absen selfie + GPS (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'attendances', 'company_web_absen_settings', 'company_web_absen_users', 'company_scan_settings',
        'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['karyawan.home', 'karyawan.history', 'karyawan.shift', 'karyawan.absen', 'karyawan.absen.store', 'hr.settings.webabsen', 'hr.settings.webabsen.update'];

    private const FOTO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> */
    private array $berkas = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C7: web karyawan & absen selfie + GPS ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; foto absen uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang && Schema::hasTable('company_web_absen_settings') && Schema::hasTable('company_web_absen_users'),
            'Route C7 (' . count(self::ROUTE) . ') & tabel absen web ada (migrasi)', implode(', ', $hilang));
        $jaga = collect(['karyawan.home', 'karyawan.absen', 'karyawan.absen.store'])->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:company,employee', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Halaman karyawan memakai penjaga tenant.web:company,employee (langganan & peran)', implode(', ', $jaga));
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
        $this->cek(! $sisa, 'Foto absen uji sudah dihapus dari public/image/attendance', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:15', config('app.timezone'))); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C7 Bulanan', 'slug' => 'uji-c7-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C7', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $pt = $this->lembaga('UJI C7 PT Web', 'company');
        $lain = $this->lembaga('UJI C7 PT Lain', 'company');
        foreach ([$pt, $lain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $hr = $this->buatUser($pt->id, 'hr', 'HR C7');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C7');
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C7');
        $asing = $this->buatUser($lain->id, 'employee', 'Orang PT Lain C7');
        $di = ['latitude' => '-7.5600100', 'longitude' => '110.8200100'];

        // ---------- 1. Bawaan: absen web mati ----------
        $this->line('<comment>-- 1. Bawaan: absen web mati --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan');
        [$k2, , $l2] = $this->web($andi, 'GET', '/karyawan/absen');
        [$k3] = $this->web($andi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $menu = collect(KaryawanMenu::untuk($andi->fresh()))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 200 && str_contains($h1, 'Belum absen') && str_contains($h1, 'belum dinyalakan HR') && str_contains($h1, route('karyawan.history'))
            && AbsenWeb::mode($pt) === 'off' && $k2 === 302 && str_ends_with(rtrim($l2, '/'), '/karyawan') && $k3 === 302 && ! Attendance::where('user_id', $andi->id)->exists()
            && in_array('Riwayat Absen', $menu, true) && ! in_array('Absen', $menu, true) && TenantMenu::untuk($andi->fresh()) === [],
            '1.1 Karyawan membuka beranda web (menu Beranda / Riwayat / Shift); absen web MATI secara bawaan: halaman & simpan absen ditolak', "{$k1}/{$k2}/{$k3} {$this->galatTerakhir}");

        // ---------- 2. HR menyalakan ----------
        $this->line('<comment>-- 2. HR menyalakan absen web --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/pengaturan/absen-web');
        [$k2] = $this->web($hr, 'PUT', '/hr/pengaturan/absen-web', ['mode' => 'selected']);
        $g2 = (string) app('session.store')->get('error');
        [$k3] = $this->web($hr, 'PUT', '/hr/pengaturan/absen-web', ['mode' => 'selected', 'karyawan' => [$andi->id, $asing->id]]);
        $hrMenu = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 200 && str_contains($h1, 'Andi C7') && ! str_contains($h1, 'Orang PT Lain C7') && $k2 === 302 && str_contains($g2, 'minimal satu')
            && $k3 === 302 && AbsenWeb::mode($pt) === 'selected' && AbsenWeb::terpilih($pt) === [(int) $andi->id] && AbsenWeb::boleh($andi->fresh()) && ! AbsenWeb::boleh($budi->fresh())
            && ! AbsenWeb::boleh($hr->fresh()) && in_array('Absen Lewat Web', $hrMenu, true),
            '2.1 HR memilih "karyawan tertentu" (wajib minimal 1; karyawan perusahaan lain diabaikan): Andi boleh, Budi & HR tidak; menu HR Absen Lewat Web', "{$k1}/{$k2}/{$k3} {$g2}");

        // ---------- 3. Absen masuk ----------
        $this->line('<comment>-- 3. Absen masuk selfie + GPS --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/absen');
        [$k2] = $this->web($andi, 'POST', '/karyawan/absen', ['latitude' => '-7.6', 'longitude' => '110.9', 'aksi' => 'masuk', 'photo' => self::FOTO]);
        $g2 = (string) app('session.store')->get('error');
        [$k3] = $this->web($andi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => 'bukan-foto']);
        $g3 = $this->kunciGalat();
        [$k4] = $this->web($budi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $kosong = ! Attendance::whereIn('user_id', [$andi->id, $budi->id])->exists();
        [$k5, , $l5] = $this->web($andi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => self::FOTO, 'note' => 'absen dari laptop']);
        $a = Attendance::where('user_id', $andi->id)->whereDate('date', '2026-12-21')->first();
        $this->berkas[] = (string) $a?->photo_in;
        $this->cek($k1 === 200 && str_contains($h1, 'Absen masuk') && str_contains($h1, 'id="kamera"') && $k2 === 302 && str_contains($g2, 'luar radius') && $k3 === 302 && in_array('photo', $g3, true)
            && $k4 === 302 && $kosong && $k5 === 302 && str_ends_with(rtrim($l5, '/'), '/karyawan') && $a && substr((string) $a->time_in, 0, 5) === '08:15'
            && $a->in_method === 'web' && $a->status === 'late' && (int) $a->late_minutes > 0 && $a->photo_in && File::exists(public_path($a->photo_in))
            && str_contains((string) $a->note, 'absen dari laptop') && $a->marked_by === null,
            '3.1 Halaman kamera; di luar radius, foto rusak & Budi (tidak dipilih HR) ditolak; Andi absen masuk 08:15: terlambat dihitung, foto tersimpan, cara "web"',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} {$g2} " . json_encode($a?->only(['time_in', 'status', 'late_minutes', 'in_method'])) . " {$this->galatTerakhir}");
        [$k6] = $this->web($andi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $g6 = (string) app('session.store')->get('error');
        $this->cek($k6 === 302 && str_contains($g6, 'Sudah check-in') && Attendance::where('user_id', $andi->id)->count() === 1, '3.2 Absen masuk dua kali ditolak (aturan API yang sama)', $g6);

        // ---------- 4. Absen pulang & halaman ----------
        $this->line('<comment>-- 4. Absen pulang, beranda, riwayat, shift --</comment>');
        Carbon::setTestNow(Carbon::parse('2026-12-21 16:30', config('app.timezone')));
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/absen');
        [$k2] = $this->web($andi, 'POST', '/karyawan/absen', $di + ['aksi' => 'pulang', 'photo' => self::FOTO]);
        $a = $a->fresh();
        $this->berkas[] = (string) $a->photo_out;
        [$k3, $h3] = $this->web($andi, 'GET', '/karyawan');
        [$k4, $h4] = $this->web($andi, 'GET', '/karyawan/riwayat?bulan=2026-12');
        [$k5, $h5] = $this->web($andi, 'GET', '/karyawan/shift');
        $this->cek($k1 === 200 && str_contains($h1, 'Absen pulang') && $k2 === 302 && substr((string) $a->time_out, 0, 5) === '16:30' && $a->out_method === 'web' && (int) $a->early_leave_minutes > 0
            && $a->photo_out && File::exists(public_path($a->photo_out)) && $k3 === 200 && str_contains($h3, '08:15') && str_contains($h3, '16:30') && str_contains($h3, 'sudah lengkap')
            && $k4 === 200 && str_contains($h4, '21/12/2026') && $k5 === 200 && str_contains($h5, 'Shift 14 hari'),
            '4.1 Absen pulang 16:30 (pulang cepat dihitung, foto, cara "web"); beranda (jam masuk / pulang, ringkasan bulan), riwayat per bulan, shift 14 hari & libur',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} " . json_encode($a->only(['time_out', 'early_leave_minutes', 'out_method'])) . " {$this->galatTerakhir}");

        // ---------- 5. Wajib scan kartu (H3) & mode semua ----------
        $this->line('<comment>-- 5. Mode semua karyawan & wajib scan kartu --</comment>');
        $this->web($hr, 'PUT', '/hr/pengaturan/absen-web', ['mode' => 'all']);
        DB::table('company_scan_settings')->insert(['company_id' => $pt->id, 'enabled' => true, 'phone_mode' => 'dinas_luar', 'kiosk_photo' => false, 'min_out_minutes' => 60, 'created_at' => now(), 'updated_at' => now()]);
        [$k1] = $this->web($budi, 'POST', '/karyawan/absen', $di + ['aksi' => 'masuk', 'photo' => self::FOTO]);
        $g1 = (string) app('session.store')->get('error');
        $this->cek(AbsenWeb::mode($pt) === 'all' && AbsenWeb::boleh($budi->fresh()) && ! AbsenWeb::boleh($asing->fresh()) && $k1 === 302 && str_contains($g1, 'scan kartu')
            && ! Attendance::where('user_id', $budi->id)->exists(),
            '5.1 Mode "semua karyawan": Budi boleh; bila HR mewajibkan scan kartu, absen web di kantor ditolak seperti absen HP', "{$k1} {$g1}");

        // ---------- 6. Akses ----------
        $this->line('<comment>-- 6. Akses --</comment>');
        [$k1] = $this->web($hr, 'GET', '/karyawan');
        [$k2] = $this->web($andi, 'GET', '/hr/pengaturan/absen-web');
        [$k3] = $this->web($asing, 'GET', '/karyawan');
        [$k4, $h4] = $this->web($andi, 'GET', '/aplikasi');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k5] = $this->web($andi, 'GET', '/karyawan');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek($k1 === 302 && $k2 === 302 && $k3 === 200 && $k4 === 200 && str_contains($h4, route('karyawan.home')) && $k5 === 402,
            '6.1 HR dialihkan dari web karyawan; karyawan tidak bisa membuka pengaturan HR; halaman "aplikasi HP" punya tombol web karyawan; langganan habis 402', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c7');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c7');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c7-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C7',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c7-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c7'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/karyawan')]));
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
