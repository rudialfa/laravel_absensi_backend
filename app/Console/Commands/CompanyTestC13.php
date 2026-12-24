<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Hardware\InvoiceItem;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Brand;
use App\Support\Faktur;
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
 * Tahap C13: faktur pembelian PDF (hanya tagihan LUNAS) untuk lembaga (web + API aplikasi) dan superadmin,
 * dengan kop faktur yang diatur superadmin.
 *
 *   php artisan company:test-c13        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file logo uji dihapus.
 */
class CompanyTestC13 extends Command
{
    protected $signature = 'company:test-c13';

    protected $description = 'Tahap C13: uji faktur pembelian PDF & kop faktur (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'subscription_invoices', 'subscription_invoice_items',
        'system_settings', 'personal_access_tokens', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C13: faktur pembelian PDF & kop faktur ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $rute = ['langganan.faktur', 'superadmin.faktur.unduh', 'superadmin.faktur.kop', 'superadmin.faktur.kop.update', 'c13.faktur.api'];
        $kurang = array_values(array_filter($rute, fn ($r) => ! Route::has($r)));
        $mwApi = Route::getRoutes()->getByName('c13.faktur.api')?->gatherMiddleware() ?? [];
        $mwSa = Route::getRoutes()->getByName('superadmin.faktur.kop')?->gatherMiddleware() ?? [];
        $this->cek(! $kurang && in_array('auth:sanctum', $mwApi, true) && in_array('context:system,superadmin', $mwSa, true),
            'Route faktur (lembaga web, API aplikasi, superadmin, kop) terdaftar dengan penjaga login', implode(', ', $kurang));
        $this->cek(class_exists(Faktur::class) && view()->exists('faktur.pdf') && view()->exists('pages.superadmin.faktur.kop')
            && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class), 'Kelas Faktur, tampilan PDF & halaman kop tersedia');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $logoSebelum = glob(public_path(Faktur::FOLDER . '/logo-*')) ?: [];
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
            SystemSetting::flushCache();
            Brand::lupakan();
            foreach (array_diff(glob(public_path(Faktur::FOLDER . '/logo-*')) ?: [], $logoSebelum) as $f) {
                @unlink($f);
            }
            foreach ($this->sementara as $f) {
                @unlink($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $sisaLogo = array_diff(glob(public_path(Faktur::FOLDER . '/logo-*')) ?: [], $logoSebelum);
        $this->cek(! $beda && ! $sisaLogo, 'Database & folder logo kembali persis seperti sebelum uji',
            implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)) . implode(', ', $sisaLogo));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 10:00', config('app.timezone')));
        // Kop dimulai kosong (bawaan), supaya hasil uji tidak bergantung pada isi pengaturan saat ini
        SystemSetting::whereIn('key', array_merge(array_keys(Faktur::KOLOM), ['faktur_logo']))->delete();
        SystemSetting::flushCache();
        Brand::lupakan();

        $plan = SubscriptionPlan::create(['name' => 'UJI C13 Tahunan', 'slug' => 'uji-c13-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C13', 'duration_days' => 365,
            'price' => 150000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 251]);
        $pt = $this->lembaga('UJI C13 PT Pembeli', 'company');
        $ptLain = $this->lembaga('UJI C13 PT Lain', 'company');
        $sub = CompanySubscription::create(['company_id' => $pt->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(360)]);
        $subLain = CompanySubscription::create(['company_id' => $ptLain->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(360)]);
        $hr = $this->buatUser($pt->id, 'hr', 'HR Billing C13');
        $karyawan = $this->buatUser($pt->id, 'employee', 'Karyawan C13');
        $this->buatUser($ptLain->id, 'hr', 'HR PT Lain C13');
        $sa = $this->buatUser(null, 'superadmin', 'Superadmin Uji C13');

        $lunas = $this->tagihan($pt, $sub, $plan, 'subscription', 'paid', 170000, 10000);
        InvoiceItem::create(['invoice_id' => $lunas->id, 'company_id' => $pt->id, 'kind' => 'hardware_setup', 'description' => 'Biaya awal pendaftaran & penyediaan Mesin Uji C13',
            'quantity' => 1, 'unit_price' => 20000, 'amount' => 20000]);
        $kartu = $this->tagihan($pt, $sub, $plan, 'namecard', 'paid', 50000, 0, 'Kartu nama paket Basic - sekali bayar, berlaku selamanya');
        InvoiceItem::create(['invoice_id' => $kartu->id, 'company_id' => $pt->id, 'kind' => 'namecard_basic', 'description' => 'Kartu nama paket Basic - sekali bayar, berlaku selamanya',
            'quantity' => 1, 'unit_price' => 50000, 'amount' => 50000]);
        $belum = $this->tagihan($pt, $sub, $plan, 'subscription', 'pending', 150000, 0);
        $lain = $this->tagihan($ptLain, $subLain, $plan, 'subscription', 'paid', 150000, 0);

        // ---------- 1. Isi faktur ----------
        $this->line('<comment>-- 1. Isi faktur --</comment>');
        $d = Faktur::data($lunas->fresh());
        $this->cek(count($d['baris']) === 2 && $d['baris'][0]['jumlah'] === 150000.0 && str_contains($d['baris'][0]['uraian'], 'UJI C13 Tahunan')
            && $d['baris'][1]['jumlah'] === 20000.0 && $d['diskon'] === 10000.0 && $d['total'] === 160000.0 && $d['jenis'] === 'Langganan'
            && $d['metode'] === 'Transfer (diverifikasi admin)' && $d['pembeli']['nama'] === 'UJI C13 PT Pembeli',
            '1.1 Tagihan langganan: paket (subtotal dikurangi hardware) + baris hardware, diskon, total, pembeli', json_encode($d['baris']));
        $d2 = Faktur::data($kartu->fresh());
        $this->cek(count($d2['baris']) === 1 && str_contains($d2['baris'][0]['uraian'], 'Kartu nama paket Basic') && $d2['total'] === 50000.0 && $d2['jenis'] === 'Kartu nama',
            '1.2 Tagihan kartu nama: rincian dari baris tagihan', json_encode($d2['baris']));
        $this->cek(! Faktur::bolehDiunduh($belum) && Faktur::bolehDiunduh($lunas) && Faktur::namaFile($lunas) === 'Faktur-' . $lunas->invoice_number . '.pdf',
            '1.3 Hanya tagihan lunas yang punya faktur; nama file Faktur-<nomor>.pdf');

        // ---------- 2. Kop ----------
        $this->newLine();
        $this->line('<comment>-- 2. Kop faktur --</comment>');
        $k0 = Faktur::kop();
        $this->cek($k0['nama'] === Brand::name() && $k0['npwp'] === null && $k0['alamat'] === null,
            '2.1 Kop kosong memakai nama dari Identitas Aplikasi, NPWP & alamat tidak dicetak', json_encode($k0));
        Faktur::simpan(['faktur_nama' => 'CV Uji Kop C13', 'faktur_alamat' => "Jl. Uji No. 13\nSurakarta", 'faktur_npwp' => '01.234.567.8-901.000',
            'faktur_telepon' => '0812-0000-1313', 'faktur_email' => 'faktur-c13@uji.test', 'faktur_catatan' => 'Terima kasih atas kepercayaan Anda (uji C13).']);
        $html = view('faktur.pdf', Faktur::data($lunas->fresh()))->render();
        $this->cek(str_contains($html, 'CV Uji Kop C13') && str_contains($html, 'NPWP 01.234.567.8-901.000') && str_contains($html, 'Jl. Uji No. 13')
            && str_contains($html, '0812-0000-1313') && str_contains($html, 'Terima kasih atas kepercayaan Anda (uji C13).') && str_contains($html, 'FAKTUR PEMBELIAN')
            && str_contains($html, 'LUNAS') && str_contains($html, $lunas->invoice_number) && str_contains($html, 'Rp 160.000') && str_contains($html, 'Rp 20.000')
            && str_contains($html, '- Rp 10.000') && str_contains($html, 'UJI C13 PT Pembeli'),
            '2.2 Faktur memuat kop dari superadmin (nama, alamat, WA, NPWP, catatan), tanda LUNAS, rincian & total');

        $palsu = 'image/faktur/logo-uji-c13-palsu.png';
        @file_put_contents(public_path($palsu), 'bukan gambar');
        $this->sementara[] = public_path($palsu);
        SystemSetting::set('faktur_logo', $palsu);
        $this->cek(Faktur::kop()['logo'] === null || ! str_contains((string) Faktur::kop()['logo'], base64_encode('bukan gambar')),
            '2.3 Berkas logo yang bukan gambar asli tidak dicetak (tidak muncul teks "Logo")');
        SystemSetting::set('faktur_logo', null);

        // ---------- 3. Web lembaga ----------
        $this->newLine();
        $this->line('<comment>-- 3. Web lembaga (penanggung jawab billing) --</comment>');
        [$s, $isi, , $tipe, $nama] = $this->web($hr, 'GET', "/langganan/faktur/{$lunas->id}");
        $this->cek($s === 200 && str_contains($tipe, 'application/pdf') && str_starts_with($isi, '%PDF') && str_contains($nama, 'Faktur-' . $lunas->invoice_number),
            '3.1 HR mengunduh faktur tagihan lunas lembaganya (PDF)', "{$s} {$tipe} {$nama}");
        [$s, , $ke] = $this->web($hr, 'GET', "/langganan/faktur/{$belum->id}");
        $this->cek($s === 302 && str_contains($ke, '/langganan') && str_contains((string) $this->flash('error'), 'sudah lunas'),
            '3.2 Tagihan belum lunas: kembali ke Langganan dengan pesan', "{$s} {$ke}");
        [$s] = $this->web($hr, 'GET', "/langganan/faktur/{$lain->id}");
        $this->cek($s === 404, '3.3 Tagihan lembaga lain tidak bisa diunduh (404)', (string) $s);
        [$s] = $this->web($karyawan, 'GET', "/langganan/faktur/{$lunas->id}");
        $this->cek($s === 403, '3.4 Karyawan biasa (bukan penanggung jawab billing) ditolak (403)', (string) $s);
        [$s, $isi] = $this->web($hr, 'GET', '/langganan');
        $this->cek($s === 200 && str_contains($isi, url("/langganan/faktur/{$lunas->id}")) && str_contains($isi, url("/langganan/faktur/{$kartu->id}"))
            && ! str_contains($isi, url("/langganan/faktur/{$belum->id}")),
            '3.5 Riwayat tagihan di halaman Langganan: tombol Faktur hanya di tagihan lunas (termasuk kartu nama)', (string) $s);

        // ---------- 4. API aplikasi ----------
        $this->newLine();
        $this->line('<comment>-- 4. API aplikasi HP --</comment>');
        [$s, , $isi, $tipe] = $this->api($hr, 'GET', "/api/v1/subscriptions/invoices/{$kartu->id}/faktur");
        $this->cek($s === 200 && str_contains($tipe, 'application/pdf') && str_starts_with($isi, '%PDF'), '4.1 API: faktur PDF tagihan lunas', "{$s} {$tipe}");
        [$s, $j] = $this->api($hr, 'GET', "/api/v1/subscriptions/invoices/{$belum->id}/faktur");
        $this->cek($s === 422 && str_contains((string) ($j['message'] ?? ''), 'lunas'), '4.2 API: tagihan belum lunas ditolak (422)', (string) $s);
        [$s] = $this->api($hr, 'GET', "/api/v1/subscriptions/invoices/{$lain->id}/faktur");
        $this->cek($s === 404, '4.3 API: tagihan lembaga lain tidak ditemukan (404)', (string) $s);
        [$s] = $this->api($karyawan, 'GET', "/api/v1/subscriptions/invoices/{$lunas->id}/faktur");
        $this->cek($s === 403, '4.4 API: bukan penanggung jawab billing ditolak (403)', (string) $s);

        // ---------- 5. Superadmin ----------
        $this->newLine();
        $this->line('<comment>-- 5. Superadmin --</comment>');
        [$s, $isi, , $tipe] = $this->web($sa, 'GET', "/superadmin/invoices/{$lain->id}/faktur");
        $this->cek($s === 200 && str_contains($tipe, 'application/pdf') && str_starts_with($isi, '%PDF'), '5.1 Superadmin mengunduh faktur lembaga mana pun', "{$s} {$tipe}");
        [$s, , $ke] = $this->web($sa, 'GET', "/superadmin/invoices/{$belum->id}/faktur");
        $this->cek($s === 302 && str_contains($ke, "/superadmin/invoices/{$belum->id}"), '5.2 Superadmin: tagihan belum lunas tidak punya faktur', "{$s} {$ke}");
        [$s, $isi] = $this->web($sa, 'GET', "/superadmin/invoices/{$lunas->id}");
        [$s2, $isi2] = $this->web($sa, 'GET', "/superadmin/invoices/{$belum->id}");
        $this->cek($s === 200 && str_contains($isi, url("/superadmin/invoices/{$lunas->id}/faktur")) && $s2 === 200 && ! str_contains($isi2, url("/superadmin/invoices/{$belum->id}/faktur")),
            '5.3 Detail invoice: tombol Unduh Faktur PDF hanya untuk tagihan lunas', "{$s} {$s2}");
        [$s, $isi] = $this->web($sa, 'GET', '/superadmin/invoices');
        $this->cek($s === 200 && str_contains($isi, url('/superadmin/kop-faktur')), '5.4 Daftar invoice punya tombol Kop Faktur', (string) $s);
        [$s, $isi] = $this->web($sa, 'GET', '/superadmin/kop-faktur');
        $this->cek($s === 200 && str_contains($isi, 'Kop Faktur') && str_contains($isi, 'CV Uji Kop C13') && str_contains($isi, 'name="faktur_npwp"'),
            '5.5 Halaman Kop Faktur terbuka dengan isi tersimpan', (string) $s);
        [$s] = $this->web($hr, 'GET', '/superadmin/kop-faktur');
        $this->cek($s !== 200, '5.6 Bukan superadmin tidak bisa membuka Kop Faktur', (string) $s);

        $isiKop = ['faktur_nama' => 'PT Absen Uji C13', 'faktur_alamat' => 'Jl. Kop Baru 5', 'faktur_telepon' => '0813-1313', 'faktur_email' => 'kop-baru-c13@uji.test',
            'faktur_npwp' => '99.888.777.6-555.000', 'faktur_catatan' => ''];
        [$s, , $ke] = $this->web($sa, 'PUT', '/superadmin/kop-faktur', $isiKop);
        Brand::lupakan();
        $this->cek($s === 302 && str_contains($ke, '/superadmin/kop-faktur') && SystemSetting::get('faktur_nama') === 'PT Absen Uji C13'
            && SystemSetting::get('faktur_npwp') === '99.888.777.6-555.000' && SystemSetting::get('faktur_catatan') === null,
            '5.7 Superadmin menyimpan kop (kolom dikosongkan = tidak dicetak)', "{$s} {$ke}");
        [$s] = $this->web($sa, 'PUT', '/superadmin/kop-faktur', ['faktur_email' => 'bukan-email'] + $isiKop);
        $this->cek($s === 302 && SystemSetting::get('faktur_email') === 'kop-baru-c13@uji.test' && $this->flash('errors'),
            '5.8 Email kop tidak valid ditolak, isi lama tetap', (string) $s);

        if (function_exists('imagecreatetruecolor')) {
            $tmp = storage_path('app/uji-c13-logo.png');
            $im = imagecreatetruecolor(300, 100);
            imagefill($im, 0, 0, imagecolorallocate($im, 30, 64, 175));
            imagepng($im, $tmp);
            imagedestroy($im);
            $this->sementara[] = $tmp;
            [$s] = $this->webFile($sa, 'PUT', '/superadmin/kop-faktur', $isiKop, ['logo' => new UploadedFile($tmp, 'logo.png', 'image/png', null, true)]);
            $logo = (string) SystemSetting::get('faktur_logo');
            $this->cek($s === 302 && str_starts_with($logo, Faktur::FOLDER . '/logo-') && is_file(public_path($logo)) && Faktur::logoFile() === public_path($logo) && str_starts_with((string) Faktur::kop()['logo'], 'data:image/png;base64,'),
                '5.9 Logo faktur tersimpan di public/image/faktur dan dipakai kop', $logo);
            [$s, $isi] = $this->web($sa, 'GET', "/superadmin/invoices/{$lunas->id}/faktur");
            $this->cek($s === 200 && str_starts_with($isi, '%PDF'), '5.10 PDF dengan logo tetap terbentuk', (string) $s);
            [$s] = $this->web($sa, 'PUT', '/superadmin/kop-faktur', $isiKop + ['hapus_logo' => '1']);
            $this->cek($s === 302 && SystemSetting::get('faktur_logo') === null && ! is_file(public_path($logo)), '5.11 Hapus logo khusus: file dihapus', (string) $s);
        } else {
            $this->cek(true, '5.9-5.11 (dilewati: GD tidak tersedia untuk membuat logo uji)');
        }
    }

    private function tagihan(Company $c, CompanySubscription $sub, SubscriptionPlan $plan, string $jenis, string $status, float $subtotal, float $diskon, ?string $catatan = null): SubscriptionInvoice
    {
        return SubscriptionInvoice::create([
            'invoice_number' => 'INV-UJI13-' . Str::upper(Str::random(8)), 'company_id' => $c->id, 'subscription_id' => $sub->id, 'plan_id' => $plan->id,
            'purpose' => $jenis, 'discount_id' => null, 'subtotal' => $subtotal, 'discount_amount' => $diskon, 'total_amount' => $subtotal - $diskon,
            'status' => $status, 'issued_at' => now()->subDays(2), 'due_at' => now()->subDays(1), 'paid_at' => $status === 'paid' ? now()->subDays(2)->addHour() : null,
            'notes' => $catatan,
        ]);
    }

    /** @return array{0: int, 1: string, 2: string, 3: string, 4: string} status, isi, alamat redirect, jenis isi, nama file */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.13', 'HTTP_REFERER' => url('/superadmin/kop-faktur')]));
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
        $token = $this->token[$u->id] ??= $u->createToken('uji-c13')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.14', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token]));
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
            'name' => $nama, 'email' => 'uji-c13-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C13',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c13-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c13'),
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
