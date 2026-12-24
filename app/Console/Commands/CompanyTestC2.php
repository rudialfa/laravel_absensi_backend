<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\DailyReport;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Web\LaporanHarianRentang;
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
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

/**
 * Tahap C2: laporan harian dengan rentang tanggal (web HR, web ustadz, API ustadz untuk aplikasi).
 *
 *   php artisan company:test-c2        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Pembuat PDF diganti tiruan selama uji (tidak ada file dibuat).
 */
class CompanyTestC2 extends Command
{
    protected $signature = 'company:test-c2';

    protected $description = 'Tahap C2: uji laporan harian rentang tanggal (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'daily_reports', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    /** @var array<int, string> */
    private array $token = [];

    private object $pdf;

    public function handle(): int
    {
        $this->info('=== Uji tahap C2: laporan harian rentang tanggal ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(class_exists(LaporanHarianRentang::class) && Route::has('hr.reports.index') && Route::has('hr.reports.daily.export')
            && Route::has('pondok.web.reports.index') && Route::has('pondok.web.reports.pdf'), 'Kelas rentang & route laporan harian ada');
        $this->cek(view()->exists('pages.partials.laporan-harian-rentang'), 'Tampilan filter rentang tanggal ada');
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
        // pembuat PDF tiruan: mencatat data yang dikirim ke view, tidak membuat file
        $this->pdf = (object) ['view' => null, 'data' => [], 'nama' => null];
        $palsu = new class($this->pdf) {
            public function __construct(public object $t) {}

            public function loadView($view, $data = [], $merge = [], $enc = null)
            {
                $this->t->view = $view;
                $this->t->data = $data;

                return $this;
            }

            public function setPaper(...$a) { return $this; }

            public function setOptions(...$a) { return $this; }

            public function download($nama = 'x.pdf')
            {
                $this->t->nama = $nama;

                return response('%PDF-1.4 uji C2', 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $nama . '"']);
            }

            public function stream($nama = 'x.pdf') { return $this->download($nama); }
        };
        \Barryvdh\DomPDF\Facade\Pdf::swap($palsu);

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
            \Barryvdh\DomPDF\Facade\Pdf::clearResolvedInstance('dompdf.wrapper');
            app()->forgetInstance('dompdf.wrapper');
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

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', $tz));
        $plan = SubscriptionPlan::create([
            'name' => 'UJI C2 Bulanan', 'slug' => 'uji-c2-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C2', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 253,
        ]);

        // ---------- 0. Aturan rentang ----------
        $this->line('<comment>-- 0. Aturan rentang tanggal --</comment>');
        $r1 = LaporanHarianRentang::rentang(Request::create('/x', 'GET', ['tanggal' => '2026-12-10']));
        $r2 = LaporanHarianRentang::rentang(Request::create('/x', 'GET', ['dari' => '2026-12-19', 'sampai' => '2026-12-01']));
        $r3 = LaporanHarianRentang::rentang(Request::create('/x', 'GET', ['dari' => '2026-12-18', 'sampai' => '2027-01-05']));
        $r4 = LaporanHarianRentang::rentang(Request::create('/x', 'GET', ['dari' => '2026-01-01', 'sampai' => '2026-12-19']));
        $r5 = LaporanHarianRentang::rentang(Request::create('/x', 'GET', ['dari' => '2026-02-31', 'sampai' => 'kemarin']));
        $this->cek($r1['satu'] && $r1['dari']->toDateString() === '2026-12-10'
            && $r2['dari']->toDateString() === '2026-12-01' && $r2['sampai']->toDateString() === '2026-12-19' && $r2['hari'] === 19
            && $r3['sampai']->toDateString() === '2026-12-20'
            && $r4['hari'] === 92 && $r4['sampai']->toDateString() === '2026-04-02' && str_contains((string) $r4['pesan'], '92 hari')
            && $r5['satu'] && $r5['dari']->toDateString() === '2026-12-20',
            '0.1 Alamat lama ?tanggal= tetap; dari > sampai ditukar; tanggal depan = hari ini; maks 92 hari; tanggal salah = hari ini');

        // ---------- 1. Web HR ----------
        $this->line('<comment>-- 1. Web HR --</comment>');
        $x = $this->lembaga('UJI C2 PT Lapor', 'company');
        $y = $this->lembaga('UJI C2 PT Lain', 'company');
        $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $hr = $this->buatUser($x->id, 'hr', 'HR Lapor C2');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Rentang C2', ['department' => 'Gudang']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Rentang C2');
        $eY = $this->buatUser($y->id, 'employee', 'Eko Lain C2');
        $lap = fn ($c, $u, $t, $tg, $cap = null, $ok = false) => DailyReport::forceCreate(['company_id' => $c->id, 'user_id' => $u->id, 'date' => $t,
            'target' => $tg, 'achievement' => $cap, 'is_achieved' => $ok]);
        $lap($x, $e1, '2026-12-01', 'Target awal bulan C2', 'Beres', true);
        $lap($x, $e1, '2026-12-10', 'Target gagal C2', 'Setengah', false);
        $lap($x, $e2, '2026-12-10', 'Target sore kosong C2');
        $lap($x, $e1, '2026-12-19', 'Target kemarin C2', 'Beres juga', true);
        $lap($x, $e1, '2026-11-15', 'Target bulan lalu C2', 'Beres', true);
        $lap($y, $eY, '2026-12-10', 'Target PT lain C2', 'x', true);

        [$k1, $h1] = $this->web($hr, 'GET', '/hr/laporan?tanggal=2026-12-10');
        $this->cek($k1 === 200 && str_contains($h1, 'Target gagal C2') && str_contains($h1, 'Menunggu sore') && str_contains($h1, 'Isi target pagi 2')
            && ! str_contains($h1, 'Target PT lain C2') && ! str_contains($h1, 'Ringkasan per karyawan'),
            '1.1 Satu tanggal: tampilan per karyawan seperti dulu (perusahaan lain tidak tampil)', (string) $k1);

        [$k2, $h2] = $this->web($hr, 'GET', '/hr/laporan?dari=2026-12-01&sampai=2026-12-19');
        $rk = LaporanHarianRentang::ringkas($x->id, collect([$e1, $e2]), Carbon::parse('2026-12-01'), Carbon::parse('2026-12-19'), 19)->keyBy(fn ($r) => $r['user']->id);
        $a = $rk[$e1->id];
        $b = $rk[$e2->id];
        $this->cek($k2 === 200 && str_contains($h2, 'Ringkasan per karyawan') && str_contains($h2, 'Daftar laporan (4)')
            && str_contains($h2, 'Target awal bulan C2') && str_contains($h2, 'Target kemarin C2') && ! str_contains($h2, 'Target bulan lalu C2')
            && ! str_contains($h2, 'Target PT lain C2')
            && $a['isi'] === 3 && $a['tercapai'] === 2 && $a['tidak'] === 1 && $a['kosong'] === 16 && (float) $a['persen'] === 66.7
            && $b['isi'] === 1 && $b['sore'] === 1 && $b['persen'] === null,
            '1.2 Rentang 1-19 Des: ringkasan per karyawan (Andi 3 isi, 2 tercapai, 66,7%) & 4 laporan; bulan lalu & PT lain tidak ikut', (string) $k2);

        [$k3, $h3] = $this->web($hr, 'GET', '/hr/laporan?dari=2026-12-01&sampai=2026-12-19&status=tidak');
        [$k4, $h4] = $this->web($hr, 'GET', '/hr/laporan?dari=2026-12-01&sampai=2026-12-19&karyawan=' . $e2->id);
        [$k5, $h5] = $this->web($hr, 'GET', '/hr/laporan?dari=2026-12-01&sampai=2026-12-19&karyawan=' . $eY->id);
        [$k6, $h6] = $this->web($hr, 'GET', '/hr/laporan?tanggal=2026-12-10&status=sore');
        $this->cek($k3 === 200 && str_contains($h3, 'Daftar laporan (1)') && str_contains($h3, 'Target gagal C2')
            && $k4 === 200 && str_contains($h4, 'Daftar laporan (1)') && str_contains($h4, 'Target sore kosong C2')
            && $k5 === 200 && str_contains($h5, 'Daftar laporan (4)')
            && $k6 === 200 && str_contains($h6, 'Daftar laporan (1)') && str_contains($h6, 'Target sore kosong C2'),
            '1.3 Saring status (tidak tercapai / menunggu sore) & karyawan; karyawan perusahaan lain diabaikan', "{$k3}/{$k4}/{$k5}/{$k6}");

        [$k7, $h7] = $this->web($hr, 'GET', '/hr/laporan?dari=2026-01-01&sampai=2026-12-19');
        $this->cek($k7 === 200 && str_contains($h7, 'Rentang paling lama 92 hari'), '1.4 Rentang lebih dari 92 hari dipotong dengan pesan', (string) $k7);

        $isi1 = $this->isiUnduhan($this->webRaw($hr, 'GET', '/hr/laporan/harian/unduh?dari=2026-12-01&sampai=2026-12-19&status=tercapai'));
        $isi2 = $this->isiUnduhan($this->webRaw($hr, 'GET', '/hr/laporan/harian/unduh?bulan=2026-12'));
        $isi3 = $this->isiUnduhan($this->webRaw($hr, 'GET', '/hr/laporan/harian/unduh?dari=2026-12-10&sampai=2026-12-10&karyawan=' . $e2->id));
        $this->cek(str_contains($isi1, 'Target awal bulan C2') && str_contains($isi1, 'Target kemarin C2') && ! str_contains($isi1, 'Target gagal C2')
            && ! str_contains($isi1, 'Target PT lain C2') && ! str_contains($isi1, 'Target bulan lalu C2')
            && str_contains($isi2, 'Target gagal C2') && str_contains($isi2, 'Target sore kosong C2') && ! str_contains($isi2, 'Target bulan lalu C2')
            && str_contains($isi3, 'Target sore kosong C2') && ! str_contains($isi3, 'Target gagal C2'),
            '1.5 Unduhan mengikuti rentang, status & karyawan; alamat lama ?bulan= tetap jalan');

        // ---------- 2. Web ustadz ----------
        $this->line('<comment>-- 2. Web ustadz --</comment>');
        $p = $this->lembaga('UJI C2 Pondok', 'pesantren');
        $q = $this->lembaga('UJI C2 Pondok Lain', 'pesantren');
        $this->langganan($p, $plan);
        $this->langganan($q, $plan);
        $ust = $this->buatUser($p->id, 'ustadz', 'Ustadz C2');
        $s1 = $this->buatUser($p->id, 'santri', 'Fadil Rentang C2', ['department' => 'Kelas 1']);
        $s2 = $this->buatUser($p->id, 'santri', 'Gani Rentang C2');
        $sQ = $this->buatUser($q->id, 'santri', 'Hadi Lain C2');
        $lap($p, $s1, '2026-12-05', 'Hafal Al-Mulk C2', 'Hafal', true);
        $lap($p, $s1, '2026-12-12', 'Hafal Al-Qalam C2', 'Belum', false);
        $lap($p, $s2, '2026-12-12', 'Murojaah C2');
        $lap($q, $sQ, '2026-12-12', 'Target pondok lain C2', 'x', true);

        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/laporan?tanggal=2026-12-12');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/laporan?dari=2026-12-01&sampai=2026-12-19');
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/laporan?dari=2026-12-01&sampai=2026-12-19&santri=' . $s1->id . '&status=tercapai');
        $this->cek($k1 === 200 && str_contains($h1, 'belum diisi sore') && str_contains($h1, 'Hafal Al-Qalam C2') && ! str_contains($h1, 'Target pondok lain C2')
            && $k2 === 200 && str_contains($h2, 'Ringkasan per santri') && str_contains($h2, 'Daftar laporan (3)') && str_contains($h2, 'Hafal Al-Mulk C2')
            && ! str_contains($h2, 'Target pondok lain C2')
            && $k3 === 200 && str_contains($h3, 'Daftar laporan (1)') && str_contains($h3, 'Hafal Al-Mulk C2'),
            '2.1 Web ustadz: satu tanggal seperti dulu; rentang (ringkasan per santri, 3 laporan); saring santri & status; pondok lain tidak tampil', "{$k1}/{$k2}/{$k3}");

        $this->pdf->data = [];
        $res = $this->webRaw($ust, 'GET', '/pondok/laporan/pdf/harian?dari=2026-12-01&sampai=2026-12-19&santri=' . $s1->id);
        $ringkas = collect($this->pdf->data['summaryPerSantri'] ?? []);
        $this->cek($res->getStatusCode() === 200 && $this->pdf->view === 'pdf.pesantren_daily_report' && ($this->pdf->data['rentang'] ?? '') === '01/12/2026 - 19/12/2026'
            && (int) ($this->pdf->data['totalReports'] ?? 0) === 2 && $ringkas->count() === 1 && (float) $ringkas->first()['achievement_rate'] === 50.0
            && str_contains((string) $this->pdf->nama, '2026-12-01_sd_2026-12-19'),
            '2.2 PDF web ustadz per rentang & santri: 2 laporan Fadil, pencapaian 50%', 'HTTP ' . $res->getStatusCode() . ' ' . json_encode($this->pdf->data['totalReports'] ?? null));
        $this->pdf->data = [];
        $res = $this->webRaw($ust, 'GET', '/pondok/laporan/pdf/harian?bulan=2026-12');
        $this->cek($res->getStatusCode() === 200 && (int) ($this->pdf->data['totalReports'] ?? 0) === 3 && empty($this->pdf->data['rentang']) && (int) ($this->pdf->data['month'] ?? 0) === 12,
            '2.3 PDF harian per bulan (alamat lama ?bulan=) tetap jalan', 'HTTP ' . $res->getStatusCode());
        $html = view('pdf.pesantren_daily_report', $this->dataPdf($p, '01/12/2026 - 19/12/2026'))->render();
        $html2 = view('pdf.pesantren_daily_report', $this->dataPdf($p, null))->render();
        $this->cek(str_contains($html, '01/12/2026 - 19/12/2026') && str_contains($html, 'Rentang') && str_contains($html2, '12 / 2026'),
            '2.4 Isi PDF menampilkan rentang tanggal (atau bulan / tahun seperti dulu)');

        // ---------- 3. API ustadz (dipakai aplikasi) ----------
        $this->line('<comment>-- 3. API ustadz untuk aplikasi --</comment>');
        [$a1, $j1] = $this->api($ust, 'GET', '/api/pesantren/daily-reports?start=2026-12-01&end=2026-12-19&per_page=50');
        [$a2, $j2] = $this->api($ust, 'GET', '/api/pesantren/daily-reports?start=2026-12-01&end=2026-12-19&is_achieved=0');
        [$a3, $j3] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/santri?date=2026-12-12');
        [$a4, $j4] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/santri?date=2027-01-01');
        $this->cek($a1 === 200 && (int) ($j1['data']['total'] ?? -1) === 3
            && $a2 === 200 && (int) ($j2['data']['total'] ?? -1) === 1 && ($j2['data']['data'][0]['target'] ?? '') === 'Hafal Al-Qalam C2'
            && $a3 === 200 && ($j3['date'] ?? '') === '2026-12-12' && (int) ($j3['summary']['submitted'] ?? -1) === 2
            && $a4 === 200 && ($j4['date'] ?? '') === '2026-12-20',
            '3.1 Riwayat per rentang; "tidak tercapai" tanpa laporan yang belum diisi sore; status santri per tanggal (tanggal depan = hari ini)', "{$a1}/{$a2}/{$a3}/{$a4}");

        $this->pdf->data = [];
        [$b1] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/export?start_date=2026-12-10&end_date=2026-12-19');
        $total1 = (int) ($this->pdf->data['totalReports'] ?? -1);
        [$b2, $jb2] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/export?start_date=2026-12-19&end_date=2026-12-01');
        [$b3] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/export');
        [$b4] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/export?start_date=2025-01-01&end_date=2026-12-19');
        $this->pdf->data = [];
        [$b5] = $this->api($ust, 'GET', '/api/pesantren/daily-reports/export?month=12&year=2026');
        $total5 = (int) ($this->pdf->data['totalReports'] ?? -1);
        $this->cek($b1 === 200 && $total1 === 2 && $b2 === 422 && $b3 === 422 && $b4 === 422 && $b5 === 200 && $total5 === 3,
            '3.2 Unduh PDF aplikasi per rentang (2 laporan); tanggal terbalik, kosong, lebih dari 1 tahun ditolak; per bulan tetap jalan', "{$b1}/{$b2}/{$b3}/{$b4}/{$b5} total {$total1}/{$total5}");

        [$c1] = $this->api($s1, 'GET', '/api/pesantren/daily-reports/export?start_date=2026-12-01&end_date=2026-12-19');
        [$c2] = $this->api($hr, 'GET', '/api/pesantren/daily-reports?start=2026-12-01&end=2026-12-19');
        $this->cek(in_array($c1, [403, 404], true) && in_array($c2, [403, 404], true), '3.3 Santri & HR perusahaan tidak bisa memakai API laporan ustadz', "{$c1}/{$c2}");

        // ---------- 4. API HR (aplikasi HR sudah memakai rentang) ----------
        [$d1, $jd1] = $this->api($hr, 'GET', '/api/company/hr/daily-reports?start=2026-12-01&end=2026-12-19&per_page=50');
        $this->cek($d1 === 200 && (int) ($jd1['data']['total'] ?? -1) === 4, '4.1 API HR riwayat per rentang (dipakai aplikasi HR) tetap benar: 4 laporan', (string) $d1);
    }

    private function dataPdf(Company $p, ?string $rentang): array
    {
        return ['company' => $p, 'periodLabel' => 'uji', 'month' => 12, 'year' => 2026, 'rentang' => $rentang,
            'summaryPerSantri' => collect(), 'totalReports' => 0, 'generatedAt' => '20/12/2026 10:00'];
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
            'name' => $nama, 'email' => 'uji-c2-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C2',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c2-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c2'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: array} */
    private function api(User $u, string $metode, string $url): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c2')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, [], [], [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'REMOTE_ADDR' => '10.9.8.6']));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function webRaw(User $u, string $metode, string $url, array $isi = []): Response
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.6', 'HTTP_REFERER' => url('/')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return $res;
    }

    /** @return array{0: int, 1: string} */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        $res = $this->webRaw($u, $metode, $url, $isi);

        return [$res->getStatusCode(), (string) $res->getContent()];
    }

    /** Isi teks unduhan: xlsx -> isi lembar, selain itu apa adanya. */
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
