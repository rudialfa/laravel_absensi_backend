<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Loan;
use App\Models\PayrollComponent;
use App\Models\Payrool;
use App\Models\Prayer;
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
 * Tahap C15: uji perbaikan -
 *   1. jadwal sholat API bisa dibuka santri DAN ustadz (dulu ustadz selalu 403 karena route tertimpa);
 *   2. payroll dari aplikasi (API generate / buat satu) memotong cicilan pinjaman "potong gaji" dengan benar;
 *   3. pesan galat tidak lagi membocorkan detail (daftar organisasi, kirim ulang notifikasi libur).
 *
 *   php artisan company:test-c15        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC15 extends Command
{
    protected $signature = 'company:test-c15';

    protected $description = 'Tahap C15: uji jadwal sholat ustadz, cicilan pinjaman di payroll API, pesan galat (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'prayers', 'loans', 'loan_payments', 'payrolls', 'payrools', 'payroll_components',
        'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C15: jadwal sholat ustadz, cicilan pinjaman payroll, pesan galat ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $salah = [];
        foreach (['today', 'next', 'monthly', '2026-12-24'] as $p) {
            $r = Route::getRoutes()->match(Request::create('/api/pesantren/prayers/' . $p, 'GET'));
            $mw = $r->gatherMiddleware();
            if (! str_contains((string) $r->getActionName(), 'SantriPrayerController') || collect($mw)->contains(fn ($m) => is_string($m) && preg_match('/:pesantren,(santri|ustadz)$/', $m))) {
                $salah[] = $p . ' -> ' . $r->getActionName() . ' ' . implode(',', array_filter($mw, 'is_string'));
            }
        }
        $metode = Route::getRoutes()->match(Request::create('/api/pesantren/prayers/methods', 'GET'));
        $this->cek(! $salah && str_contains((string) $metode->getActionName(), 'PesantrenPrayerController@methods'),
            'Route jadwal sholat (today, next, monthly, per tanggal) untuk santri & ustadz; /methods tetap khusus ustadz', implode(' | ', $salah));
        $kode = (string) @file_get_contents(app_path('Http/Controllers/Api/HrCompany/HrCompanyPayrollController.php'));
        $this->cek(str_contains($kode, 'function tambahCicilanPinjaman(') && ! str_contains($kode, "->where('status', 'approved')\n                    ->where('balance'"),
            'Payroll API memakai cicilan pinjaman berjalan (bukan status "approved" yang tidak pernah dipakai)');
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
        Carbon::setTestNow(Carbon::parse('2026-12-24 10:00', 'Asia/Jakarta'));
        $plan = SubscriptionPlan::create(['name' => 'UJI C15 Bulanan', 'slug' => 'uji-c15-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C15', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 253]);
        $tpq = $this->lembaga('UJI C15 TPQ', 'pesantren');
        $pt = $this->lembaga('UJI C15 PT', 'company');
        foreach ([$tpq, $pt] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $ust = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C15');
        $santri = $this->buatUser($tpq->id, 'santri', 'Santri C15');
        $hr = $this->buatUser($pt->id, 'hr', 'HR C15');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C15', ['salary' => 5000000]);
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C15', ['salary' => 4000000]);
        $citra = $this->buatUser($pt->id, 'employee', 'Citra C15', ['salary' => 3000000]);
        $dodi = $this->buatUser($pt->id, 'employee', 'Dodi C15', ['salary' => 2000000]);

        // ---------- 1. Jadwal sholat ----------
        $this->line('<comment>-- 1. Jadwal sholat (santri & ustadz) --</comment>');
        foreach (['2026-12-24', '2026-12-25'] as $tgl) {
            Prayer::create(['date' => $tgl, 'city' => 'Kota Uji C15', 'fajr' => '04:10', 'dzuhur' => '11:50', 'ashar' => '15:15', 'maghrib' => '18:00', 'isya' => '19:15', 'source' => 'uji_c15']);
        }
        $hasil = [];
        foreach (['ustadz' => $ust, 'santri' => $santri] as $peran => $u) {
            [$s1, $j1] = $this->api($u, 'GET', '/api/pesantren/prayers/today');
            [$s2, $j2] = $this->api($u, 'GET', '/api/pesantren/prayers/2026-12-25');
            $teks = json_encode([$j1, $j2]);
            if (! ($s1 === 200 && $s2 === 200 && str_contains($teks, '11:50'))) {
                $hasil[] = "{$peran}: today {$s1}, tanggal {$s2} " . substr($teks, 0, 160);
            }
        }
        $this->cek(! $hasil, '1.1 Ustadz (dulu 403) dan santri sama-sama membuka jadwal sholat hari ini & per tanggal (kota lembaga)', implode(' | ', $hasil));
        [$s] = $this->api($hr, 'GET', '/api/pesantren/prayers/today');
        [$s2] = $this->api($santri, 'GET', '/api/pesantren/prayers/methods');
        $this->cek($s === 403 && $s2 === 403, '1.2 HR perusahaan tidak bisa membuka jadwal sholat pondok; /methods tetap khusus ustadz', "{$s} {$s2}");

        // ---------- 2. Cicilan pinjaman di payroll API ----------
        $this->newLine();
        $this->line('<comment>-- 2. Cicilan pinjaman di payroll (aplikasi HR) --</comment>');
        $pinjam = fn (User $u, string $jenis, float $jumlah, int $kali, float $bulanan, float $sisa, string $status = 'active') => Loan::create([
            'company_id' => $pt->id, 'user_id' => $u->id, 'amount' => $jumlah, 'balance' => $sisa, 'installments' => $kali, 'monthly_installment' => $bulanan,
            'purpose_category' => 'lainnya', 'purpose_note' => 'uji C15', 'payment_type' => $jenis, 'payment_date_of_month' => $jenis === 'scheduled_date' ? 10 : null,
            'status' => $status, 'approved_by' => $hr->id, 'approved_at' => now()->subDays(20),
        ]);
        $lA = $pinjam($andi, 'salary_deduction', 1200000, 6, 200000, 1000000);
        $lB = $pinjam($budi, 'salary_deduction', 600000, 3, 200000, 150000);
        $pinjam($citra, 'scheduled_date', 900000, 3, 300000, 900000);
        $pinjam($dodi, 'salary_deduction', 500000, 5, 100000, 500000, 'pending');

        [$s, $j] = $this->api($hr, 'POST', '/api/company/hr/payrolls/generate', ['period_start' => '2026-12-01', 'period_end' => '2026-12-31']);
        $p = fn (User $u) => Payrool::where('user_id', $u->id)->where('period_start', '2026-12-01')->first();
        $kom = fn (?Payrool $x) => $x ? PayrollComponent::where('payroll_id', $x->id)->where('type', 'deduction')->get() : collect();
        $pa = $p($andi); $pb = $p($budi); $pc = $p($citra); $pd = $p($dodi);
        $ka = $kom($pa); $kb = $kom($pb);
        $this->cek($s === 201 && $pa && $ka->count() === 1 && (float) $ka->first()->amount === 200000.0 && str_starts_with((string) $ka->first()->note, 'Pinjaman #' . $lA->id . ' ')
            && (float) $pa->deductions === 200000.0 && (float) $pa->net_pay === 4800000.0,
            '2.1 Generate payroll API: Andi dipotong cicilan bulanan Rp200.000 (komponen "Cicilan pinjaman"), gaji bersih Rp4.800.000', "{$s} " . json_encode($pa?->only(['deductions', 'net_pay'])));
        $this->cek($pb && $kb->count() === 1 && (float) $kb->first()->amount === 150000.0 && (float) $pb->net_pay === 3850000.0
            && $pc && $kom($pc)->isEmpty() && (float) $pc->net_pay === 3000000.0 && $pd && $kom($pd)->isEmpty(),
            '2.2 Sisa pinjaman lebih kecil dari cicilan = dipotong sisanya (Budi Rp150.000); pinjaman bayar sendiri (Citra) & yang belum disetujui (Dodi) tidak dipotong',
            json_encode([$pb?->net_pay, $pc?->net_pay, $kom($pd)->count()]));
        $this->cek((float) $lA->fresh()->balance === 1000000.0 && (collect($j['generated'] ?? [])->firstWhere('user_id', $andi->id)['loan_installments'] ?? null) === 1,
            '2.3 Saldo pinjaman tidak diubah (pembayaran tetap dicatat HR di menu Pinjaman); jawaban API memuat jumlah cicilan');
        [$s] = $this->api($hr, 'POST', '/api/company/hr/payrolls/generate', ['period_start' => '2026-12-01', 'period_end' => '2026-12-31']);
        $this->cek($s === 201 && $kom($p($andi))->count() === 1 && Payrool::where('user_id', $andi->id)->where('period_start', '2026-12-01')->count() === 1,
            '2.4 Generate ulang: payroll & cicilan tidak dobel', (string) $s);

        [$s, $j] = $this->api($hr, 'POST', '/api/company/hr/payrolls', ['user_id' => $andi->id, 'period_start' => '2027-01-01', 'period_end' => '2027-01-31']);
        $pj = Payrool::where('user_id', $andi->id)->where('period_start', '2027-01-01')->first();
        $this->cek($s === 201 && $pj && $kom($pj)->count() === 1 && (float) $pj->net_pay === 4800000.0 && (float) ($j['data']['deductions'] ?? 0) === 200000.0,
            '2.5 Buat payroll satu karyawan lewat API: cicilan pinjaman ikut dipotong', "{$s} " . json_encode($j['data'] ?? []));

        // web HR tetap sama (tidak dobel)
        [$s, , $ke] = $this->web($hr, 'POST', '/hr/payroll/buat-semua', ['bulan' => '2027-02']);
        $pf = Payrool::where('user_id', $andi->id)->where('period_start', '2027-02-01')->first();
        $pesan = (string) $this->flash('success');
        $this->cek($s === 302 && $pf && $kom($pf)->count() === 1 && (float) $pf->net_pay === 4800000.0 && str_contains($pesan, 'cicilan pinjaman ditampilkan sebagai potongan'),
            '2.6 Web HR "buat semua": cicilan tetap satu per pinjaman (tidak dobel dengan API), pesan menyebut cicilan', "{$s} {$pesan}");

        // ---------- 3. Pesan galat ----------
        $this->newLine();
        $this->line('<comment>-- 3. Pesan galat --</comment>');
        $kodeAuth = (string) @file_get_contents(app_path('Http/Controllers/Api/AuthController.php'));
        $kodeLibur = (string) @file_get_contents(app_path('Http/Controllers/Api/HrCompany/HrCompanyHolidayController.php'));
        $kodePdf = (string) @file_get_contents(app_path('Http/Controllers/Web/Pondok/PondokAttendanceController.php'));
        $this->cek(! str_contains($kodeAuth, "'error'   => $" . 'e->getMessage()') && ! str_contains($kodeLibur, "'Gagal kirim notifikasi: ' . $" . 'e->getMessage()')
            && ! str_contains($kodePdf, "class_basename($" . "e) . ' - ' . $" . 'e->getMessage()') && str_contains($kodePdf, 'PDF gagal dibuat.'),
            '3.1 Daftar organisasi, kirim ulang notifikasi libur, PDF pondok: pesan umum, detail galat hanya di log server');
    }

    /** @return array{0: int, 1: string, 2: string, 3: string, 4: string} status, isi, alamat redirect, jenis isi, nama file */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.16', 'HTTP_REFERER' => url('/hr/payroll')]));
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
        $token = $this->token[$u->id] ??= $u->createToken('uji-c15')->plainTextToken;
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
            'name' => $nama, 'email' => 'uji-c15-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C15',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C15',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c15-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c15'),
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
