<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\DailyReport;
use App\Models\MonthlyReport;
use App\Models\Note;
use App\Models\PerformanceScore;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

/**
 * Tahap W3b: uji web HR laporan kerja harian (lihat), laporan bulanan (nilai / tolak), KPI (hitung), catatan HR (kirim, ubah, gambar, hapus).
 *
 *   php artisan company:test-w3b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Gambar uji dihapus lagi.
 */
class CompanyTestW3b extends Command
{
    protected $signature = 'company:test-w3b';

    protected $description = 'Tahap W3b: uji web HR laporan harian/bulanan, KPI, catatan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'daily_reports', 'monthly_reports',
        'performance_scores', 'notes', 'attendances', 'app_notifications', 'audit_logs'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    /** @var array<int, string> gambar uji di public/image/notes yang harus dihapus */
    private array $gambar = [];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W3b: web HR laporan kerja, KPI, catatan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['hr.reports.index', 'hr.reports.daily.show', 'hr.reports.daily.export', 'hr.reports.monthly.index', 'hr.reports.monthly.show',
            'hr.reports.monthly.approve', 'hr.reports.monthly.reject', 'hr.reports.kpi', 'hr.reports.kpi.generate', 'hr.reports.notes.index',
            'hr.reports.notes.store', 'hr.reports.notes.update', 'hr.reports.notes.destroy'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W3b terdaftar (laporan harian, bulanan, KPI, catatan)', implode(', ', $hilang));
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
            foreach ($this->sementara as $f) {
                @unlink($f);
            }
            foreach (array_unique($this->gambar) as $g) {
                if ($g && str_starts_with($g, 'image/notes/') && is_file(public_path($g))) {
                    @unlink(public_path($g));
                }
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
            'name' => 'UJI W3b Bulanan', 'slug' => 'uji-w3b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W3b', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 254,
        ]);
        $x = $this->lembaga('UJI W3b PT Lapor', 'company');
        $y = $this->lembaga('UJI W3b PT Lain', 'company');
        $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $hr = $this->buatUser($x->id, 'hr', 'HR Lapor W3b');
        $hrY = $this->buatUser($y->id, 'hr', 'HR Lain W3b');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Lapor', ['department' => 'Gudang']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Lapor');
        $eY = $this->buatUser($y->id, 'employee', 'Eko PT Lain Lapor');

        // ---------- 1. Laporan harian ----------
        $this->line('<comment>-- 1. Laporan harian --</comment>');
        $d1 = DailyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => '2026-12-18', 'target' => 'Kirim 10 paket W3b', 'achievement' => 'Terkirim 10', 'is_achieved' => true]);
        $d2 = DailyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => '2026-12-19', 'target' => 'Rapikan gudang W3b', 'achievement' => 'Setengah', 'is_achieved' => false, 'reason_not_achieved' => 'Barang datang telat']);
        DailyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e2->id, 'date' => '2026-12-19', 'target' => 'Input stok W3b']);
        DailyReport::forceCreate(['company_id' => $y->id, 'user_id' => $eY->id, 'date' => '2026-12-19', 'target' => 'Target PT lain W3b']);
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/laporan?tanggal=2026-12-19');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/laporan/harian/' . $d2->id);
        [$k3] = $this->web($hrY, 'GET', '/hr/laporan/harian/' . $d2->id);
        $res = $this->webRaw($hr, 'GET', '/hr/laporan/harian/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Rapikan gudang W3b') && str_contains($h1, 'Menunggu sore') && str_contains($h1, 'Tidak tercapai')
            && ! str_contains($h1, 'Target PT lain') && $k2 === 200 && str_contains($h2, 'Barang datang telat') && str_contains($h2, '18 Desember 2026')
            && $k3 === 404 && $res->getStatusCode() === 200 && str_contains($isi, 'Kirim 10 paket W3b') && ! str_contains($isi, 'Target PT lain'),
            '1.1 Laporan harian per tanggal (pagi/sore/tercapai), detail & riwayat, Excel; perusahaan lain tidak terlihat', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Laporan bulanan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Laporan bulanan --</comment>');
        $m1 = MonthlyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'year' => 2026, 'month' => 12, 'target' => 'Target Des', 'achievement' => 'Capaian Des W3b',
            'status' => 'submitted', 'submitted_at' => now()]);
        MonthlyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'year' => 2026, 'month' => 11, 'achievement' => 'Nov', 'status' => 'approved', 'score' => 80]);
        $m2 = MonthlyReport::forceCreate(['company_id' => $x->id, 'user_id' => $e2->id, 'year' => 2026, 'month' => 12, 'achievement' => 'Capaian Budi', 'status' => 'submitted', 'submitted_at' => now()]);
        MonthlyReport::forceCreate(['company_id' => $y->id, 'user_id' => $eY->id, 'year' => 2026, 'month' => 12, 'achievement' => 'Capaian PT lain', 'status' => 'submitted', 'submitted_at' => now()]);
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/laporan/bulanan?bulan=2026-12');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/laporan/bulanan/' . $m1->id);
        [$k3] = $this->web($hrY, 'GET', '/hr/laporan/bulanan/' . $m1->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Capaian Des W3b') && ! str_contains($h1, 'Capaian PT lain') && $k2 === 200 && str_contains($h2, 'Data pendukung')
            && str_contains($h2, 'November 2026') && str_contains($h2, 'Penilaian') && $k3 === 404,
            '2.1 Daftar laporan bulanan & detail (data absen pendukung, nilai sebelumnya); perusahaan lain 404', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->web($hr, 'POST', '/hr/laporan/bulanan/' . $m1->id . '/setujui', ['score' => '']);
        $masih = $m1->fresh()->status === 'submitted';
        [$k2] = $this->web($hr, 'POST', '/hr/laporan/bulanan/' . $m1->id . '/setujui', ['score' => 85, 'note' => 'Bagus']);
        [$k3] = $this->web($hr, 'POST', '/hr/laporan/bulanan/' . $m1->id . '/tolak', ['note' => 'Terlambat menilai']);
        [$k4] = $this->web($hr, 'POST', '/hr/laporan/bulanan/' . $m2->id . '/tolak', ['note' => '']);
        $masih2 = $m2->fresh()->status === 'submitted';
        [$k5] = $this->web($hr, 'POST', '/hr/laporan/bulanan/' . $m2->id . '/tolak', ['note' => 'Lengkapi lampiran']);
        [$k6] = $this->web($hrY, 'POST', '/hr/laporan/bulanan/' . $m1->id . '/tolak', ['note' => 'Iseng sekali']);
        $m1->refresh();
        $this->cek($k1 === 302 && $masih && $k2 === 302 && $m1->status === 'approved' && (float) $m1->score === 85.0 && (int) $m1->approved_by === (int) $hr->id
            && $m1->approval_note === 'Bagus' && $k3 === 302 && $m1->fresh()->status === 'approved' && $k4 === 302 && $masih2 && $k5 === 302
            && $m2->fresh()->status === 'rejected' && $m2->fresh()->approval_note === 'Lengkapi lampiran' && $k6 === 404,
            '2.2 Setujui wajib nilai (85 tersimpan); yang sudah dinilai tidak bisa ditolak; tolak wajib alasan; HR perusahaan lain 404',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}");
        $res = $this->webRaw($hr, 'GET', '/hr/laporan/bulanan/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains($isi, 'Capaian Des W3b') && str_contains($isi, 'Lengkapi lampiran') && ! str_contains($isi, 'Capaian PT lain'),
            '2.3 Excel laporan bulanan', (string) $res->getStatusCode());

        // ---------- 3. KPI ----------
        $this->newLine();
        $this->line('<comment>-- 3. KPI --</comment>');
        [$k1] = $this->web($hr, 'POST', '/hr/laporan/kpi/hitung', ['bulan' => '2026-12']);
        $s1 = PerformanceScore::where('company_id', $x->id)->where('user_id', $e1->id)->where('year', 2026)->where('month', 12)->first();
        [$k2] = $this->web($hr, 'POST', '/hr/laporan/kpi/hitung', ['bulan' => '2026-12']);
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/laporan/kpi?bulan=2026-12');
        $res = $this->webRaw($hr, 'GET', '/hr/laporan/kpi/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 302 && $s1 && (int) $s1->total_targets === 2 && (int) $s1->targets_achieved === 1 && (float) $s1->final_score === 50.0
            && ! PerformanceScore::where('user_id', $e2->id)->exists() && ! PerformanceScore::where('user_id', $eY->id)->exists()
            && $k2 === 302 && PerformanceScore::where('company_id', $x->id)->count() === 1 && $k3 === 200 && str_contains($h3, 'Andi Lapor') && str_contains($h3, '85')
            && $res->getStatusCode() === 200 && str_contains($isi, 'Andi Lapor'),
            '3.1 KPI dari capaian laporan harian (1 dari 2 = 50); dihitung ulang tidak dobel; nilai laporan bulanan tampil; Excel', "{$k1}/{$k2}/{$k3}");

        // ---------- 4. Catatan HR ----------
        $this->newLine();
        $this->line('<comment>-- 4. Catatan HR --</comment>');
        $tmp = tempnam(sys_get_temp_dir(), 'w3b') . '.png';
        file_put_contents($tmp, base64_decode(self::PNG));
        $this->sementara[] = $tmp;
        $file = new UploadedFile($tmp, 'bukti.png', 'image/png', null, true);
        [$k1] = $this->webFile($hr, 'POST', '/hr/laporan/catatan', ['user_id' => $e1->id, 'type' => 'praise', 'title' => 'Kerja bagus W3b', 'note' => 'Terima kasih sudah lembur'], ['image_url' => $file]);
        $n = Note::where('company_id', $x->id)->where('title', 'Kerja bagus W3b')->first();
        if ($n?->image_url) {
            $this->gambar[] = $n->image_url;
        }
        [$k2] = $this->web($hr, 'POST', '/hr/laporan/catatan', ['user_id' => $eY->id, 'type' => 'warning', 'title' => 'Salah alamat', 'note' => 'x']);
        [$k3] = $this->web($hr, 'POST', '/hr/laporan/catatan', ['user_id' => $e1->id, 'type' => 'warning', 'title' => '', 'note' => '']);
        $this->cek($k1 === 302 && $n && $n->type === 'praise' && (int) $n->created_by === (int) $hr->id && ! $n->is_read && $n->image_url && is_file(public_path($n->image_url))
            && $k2 === 302 && ! Note::where('title', 'Salah alamat')->exists() && $k3 === 302 && Note::where('company_id', $x->id)->count() === 1,
            '4.1 Catatan + gambar dikirim (belum dibaca); karyawan perusahaan lain & isian kosong ditolak', "{$k1}/{$k2}/{$k3}");
        $n->forceFill(['is_read' => true, 'read_at' => now()])->save();
        $gambarLama = $n->image_url;
        [$k1] = $this->web($hr, 'PUT', '/hr/laporan/catatan/' . $n->id, ['type' => 'praise', 'title' => 'Kerja sangat bagus W3b', 'note' => 'Terima kasih', 'remove_image' => 1]);
        $n->refresh();
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/laporan/catatan');
        [$k3] = $this->web($hrY, 'GET', '/hr/laporan/catatan/' . $n->id . '/ubah');
        [$k4] = $this->web($hr, 'DELETE', '/hr/laporan/catatan/' . $n->id);
        $this->cek($k1 === 302 && $n->title === 'Kerja sangat bagus W3b' && ! $n->is_read && $n->image_url === null && ! is_file(public_path($gambarLama))
            && $k2 === 200 && str_contains($h2, 'Kerja sangat bagus W3b') && $k3 === 404 && $k4 === 302 && ! Note::find($n->id),
            '4.2 Ubah catatan (jadi belum dibaca lagi, gambar dihapus dari server); daftar; hapus; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 5. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 5. Akses & menu --</comment>');
        [$k1, , $l1] = $this->web($e1, 'GET', '/hr/laporan');
        [$k2] = $this->web($e1, 'POST', '/hr/laporan/bulanan/' . $m2->id . '/setujui', ['score' => 100]);
        $label = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 302 && str_ends_with($l1, '/aplikasi') && $k2 === 302 && $m2->fresh()->status === 'rejected' && in_array('Laporan Kerja & KPI', $label, true),
            '5.1 Karyawan tidak bisa membuka / menilai laporan; menu HR menampilkan Laporan Kerja & KPI', "{$k1}/{$k2}");
    }

    /** POST multipart dengan berkas. @return array{0: int, 1: string, 2: string} */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/hr')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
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
            'name' => $nama, 'email' => 'uji-w3b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W3b',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w3b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w3b'),
        ])->save();

        return $u->fresh();
    }

    private function webRaw(User $u, string $metode, string $url, array $isi = []): Response
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/hr')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return $res;
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        $res = $this->webRaw($u, $metode, $url, $isi);

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
    }

    /** Isi teks unduhan: xlsx -> isi lembar, csv/pdf -> apa adanya. */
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
