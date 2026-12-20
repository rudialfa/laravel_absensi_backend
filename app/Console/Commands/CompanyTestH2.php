<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Hardware\Device;
use App\Models\Hardware\DeviceType;
use App\Models\Hardware\InvoiceItem;
use App\Models\QrisPayment;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Models\CardPackage;
use App\Modules\NameCard\Models\CardPackagePrice;
use App\Modules\NameCard\Models\CardTemplate;
use App\Modules\NameCard\Models\EmployeeCard;
use App\Modules\NameCard\Services\NameCardBilling;
use App\Modules\NameCard\Services\QrCardService;
use App\Modules\NameCard\Services\TemplateAccess;
use App\Services\Hardware\InventoryService;
use App\Services\InvoiceService;
use App\Services\Payment\QrisGateway;
use App\Services\QrisPaymentService;
use App\Services\SubscriptionService;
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
 * Tahap H2: uji kartu nama karyawan company: paket Gratis / Basic / Premium, editor (hak tiap paket),
 * cetak & QR, pembelian sekali bayar lewat tagihan (QRIS palsu + verifikasi manual), langganan tidak ikut
 * diperpanjang, tagihan langganan biasa tetap normal, API aplikasi HP, halaman superadmin.
 *
 *   php artisan company:test-h2        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Tidak ada pembayaran / Midtrans sungguhan.
 * Gambar uji yang terunggah ke public/image/name-card dihapus lagi.
 */
class CompanyTestH2 extends Command
{
    protected $signature = 'company:test-h2';

    protected $description = 'Tahap H2: uji kartu nama karyawan + pembelian paket (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'subscription_invoices',
        'subscription_invoice_items', 'card_templates', 'card_designs', 'employee_cards', 'card_packages', 'card_package_prices',
        'hardware_devices', 'hardware_assignments', 'hardware_device_logs', 'va_payments', 'qris_payments', 'app_notifications', 'audit_logs'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    /** @var array<int, string> file uji yang harus dihapus */
    private array $berkas = [];

    private ?object $palsu = null;

    public function handle(): int
    {
        $this->info('=== Uji tahap H2: kartu nama karyawan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Tidak ada pembayaran sungguhan.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasTable('card_templates') && Schema::hasTable('card_designs') && Schema::hasTable('employee_cards')
            && Schema::hasTable('card_packages') && Schema::hasTable('card_package_prices') && Schema::hasColumn('subscription_invoices', 'purpose'),
            'Tabel kartu nama & kolom subscription_invoices.purpose ada (migrasi)');
        $this->cek(Route::has('namecard.index') && Route::has('namecard.packages') && Route::has('namecard.admin.index')
            && Route::has('superadmin.namecard.index') && Route::has('company.namecard.me') && Route::has('company.dashboard'),
            'Route web HR, superadmin, template, API, dan company.dashboard terdaftar');
        $this->cek(CardTemplate::where('tier', 'free')->count() >= 2 && CardTemplate::where('tier', 'basic')->count() >= 5 && CardTemplate::count() >= 20,
            '20 template awal terisi (Gratis 2, Basic 5, sisanya Premium)');
        $this->cek(CardPackagePrice::where('package', 'basic')->exists() && CardPackagePrice::where('package', 'premium')->exists(), 'Tabel harga paket terisi');
        $this->cek(DB::table('subscription_invoices')->whereNotIn('purpose', ['subscription', 'namecard'])->doesntExist(), 'Semua tagihan punya jenis yang dikenal (tagihan lama = subscription)');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfig = [config('cache.default'), config('cache.limiter'), config('qris.enabled'), config('qris.max_amount')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array', 'qris.enabled' => true, 'qris.max_amount' => 10000000]);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));
        $this->palsu = $this->gatewayPalsu();
        app()->instance(QrisGateway::class, $this->palsu);
        // Uji formulir web tanpa token CSRF (hanya selama uji)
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
            app()->forgetInstance(QrisGateway::class);
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1], 'qris.enabled' => $konfig[2], 'qris.max_amount' => $konfig[3]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach ($this->berkas as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
                $dir = dirname($f);
                if (is_dir($dir) && count(scandir($dir)) === 2) {
                    @rmdir($dir);
                }
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $this->cek(! array_filter($this->berkas, 'is_file'), 'Gambar uji sudah dihapus dari public/image/name-card');

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', config('app.timezone')));
        $akses = app(TemplateAccess::class);
        $tagihan = app(NameCardBilling::class);
        CardPackagePrice::updateOrCreate(['package' => 'basic'], ['price' => 25000, 'is_active' => true]);
        CardPackagePrice::updateOrCreate(['package' => 'premium'], ['price' => 50000, 'is_active' => true]);

        $plan = SubscriptionPlan::create([
            'name' => 'UJI H2 Bulanan', 'slug' => 'uji-h2-' . Str::lower(Str::random(8)), 'description' => 'Paket uji H2', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250,
        ]);
        $x = $this->lembaga('UJI H2 PT Kartu', 'company');
        $y = $this->lembaga('UJI H2 PT Tanpa Langganan', 'company');
        $z = $this->lembaga('UJI H2 PT Batal', 'company');
        $p = $this->lembaga('UJI H2 Pondok', 'pesantren');
        $subX = $this->langganan($x, $plan);
        $this->langganan($z, $plan);
        $su = $this->buatUser(null, 'superadmin', 'Superadmin Uji H2');
        $hrX = $this->buatUser($x->id, 'hr', 'Bu HR Kartu');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Karyawan', ['position' => 'Staf Gudang', 'department' => 'Logistik']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Karyawan');
        $e3 = $this->buatUser($x->id, 'employee', 'Citra Nonaktif');
        $e3->forceFill(['is_active' => false])->save();
        $hrY = $this->buatUser($y->id, 'hr', 'HR Tanpa Langganan');
        $eY = $this->buatUser($y->id, 'employee', 'Karyawan PT Y');
        $hrZ = $this->buatUser($z->id, 'hr', 'HR PT Batal');
        $ustadz = $this->buatUser($p->id, 'ustadz', 'Ustadz Uji H2');

        // alat hardware PT X dengan biaya awal belum dibayar: tidak boleh ikut ke tagihan kartu nama
        $tBarcode = DeviceType::where('code', 'barcode_scanner')->first();
        $alat = app(InventoryService::class)->buat(['code' => 'UJIH2-BC-01', 'device_type_id' => $tBarcode->id, 'purchase_cost' => 750000, 'condition' => 'baru'], $su);
        app(InventoryService::class)->serahkan($alat, $x, ['setup_fee' => 100000, 'monthly_fee' => 0, 'free_months' => 0], $su);

        $tFree = CardTemplate::where('tier', 'free')->where('is_active', true)->orderBy('sort')->first();
        $tBasic = CardTemplate::where('tier', 'basic')->where('is_active', true)->orderBy('sort')->first();
        $tPremium = CardTemplate::where('tier', 'premium')->where('is_active', true)->orderBy('sort')->first();

        // ---------- 1. Akses & paket Gratis ----------
        $this->line('<comment>-- 1. Akses & paket Gratis --</comment>');
        [$k1, $h1] = $this->web($hrX, 'GET', '/kartu-nama');
        [$k2] = $this->web($e1, 'GET', '/kartu-nama');
        [$k3] = $this->web($ustadz, 'GET', '/kartu-nama');
        [$k4] = $this->web($su, 'GET', '/kartu-nama');
        $this->cek($k1 === 200 && str_contains($h1, 'Gratis') && str_contains($h1, 'UJI H2 PT Kartu') && $k2 === 403 && $k3 === 403 && $k4 === 302,
            '1.1 HR company membuka halaman kartu nama (paket Gratis); karyawan & pondok ditolak; superadmin diminta pilih perusahaan dulu', "{$k1}/{$k2}/{$k3}/{$k4}");
        $this->cek($akses->packageOf($x->id) === 'free' && $akses->mode($x->id) === 'warna' && $akses->canUse($x->id, $tFree) && ! $akses->canUse($x->id, $tBasic),
            '1.2 Paket Gratis: template Gratis terbuka, template Basic terkunci, mode ganti warna');

        [$k1, , $r1] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['template_id' => $tFree->id]);
        $dX = CardDesign::where('company_id', $x->id)->latest('id')->first();
        [$k2] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['template_id' => $tBasic->id]);
        [$k3] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['blank' => 'portrait']);
        $this->cek($k1 === 302 && $dX && str_contains($r1, "/kartu-nama/desain/{$dX->id}/edit") && $dX->in_app && $k2 === 403 && $k3 === 403
            && CardDesign::where('company_id', $x->id)->count() === 1,
            '1.3 Desain dari template Gratis dibuat (otomatis tampil di aplikasi); template Basic & kartu kosong ditolak', "{$k1}/{$k2}/{$k3}");

        [$k1, $h1] = $this->web($hrX, 'GET', "/kartu-nama/desain/{$dX->id}/edit");
        $lama = $dX->design;
        $ubah = $lama;
        $ubah['theme']['primary'] = '#123456';
        $ubah['sides']['front']['els'][0]['x'] = $lama['sides']['front']['els'][0]['x'] + 3;
        [$k2, $j2] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Gratis', 'design' => $ubah]);
        $dX->refresh();
        $png = $this->png();
        [$k3] = $this->web($hrX, 'POST', '/kartu-nama/unggah', [], ['image' => $png]);
        $this->cek($k1 === 200 && str_contains($h1, '"warna"') && $k2 === 200 && $dX->design['theme']['primary'] === '#123456'
            && $dX->design['sides']['front']['els'][0]['x'] == $lama['sides']['front']['els'][0]['x'] && $dX->name === 'Kartu Gratis' && $k3 === 403,
            '1.4 Gratis: warna tersimpan, perubahan letak diabaikan, unggah gambar ditolak', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Cetak & QR ----------
        $this->newLine();
        $this->line('<comment>-- 2. Cetak & QR kartu --</comment>');
        [$k1, $h1] = $this->web($hrX, 'GET', "/kartu-nama/desain/{$dX->id}/cetak");
        $kartu = EmployeeCard::where('company_id', $x->id)->where('active', 1)->get();
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Karyawan') && str_contains($h1, 'Bu HR Kartu') && ! str_contains($h1, 'Citra Nonaktif')
            && $kartu->count() === 3 && $kartu->every(fn ($c) => preg_match('/^[0-9A-HJKMNP-TV-Z]{16}$/', $c->token)),
            '2.1 Halaman cetak: karyawan aktif + HR mendapat QR 16 karakter; karyawan nonaktif tidak ikut', "{$k1}/" . $kartu->count());
        $qr = app(QrCardService::class);
        $lamaTok = $qr->forEmployee($x->id, $e1->id)->token;
        [$k1, $j1] = $this->json($hrX, 'POST', "/kartu-nama/karyawan/{$e1->id}/ganti-qr", []);
        $baruTok = (string) ($j1['data']['token'] ?? '');
        [$k2] = $this->json($hrX, 'POST', "/kartu-nama/karyawan/{$eY->id}/ganti-qr", []);
        $this->cek($k1 === 200 && $baruTok !== '' && $baruTok !== $lamaTok && $qr->resolve($lamaTok, $x->id) === null
            && $qr->resolve(strtolower($baruTok), $x->id)?->employee_id === $e1->id && $qr->resolve($baruTok, $y->id) === null && $k2 === 404,
            '2.2 Ganti QR (kartu hilang): QR lama langsung tidak berlaku, QR baru sah hanya di perusahaannya; karyawan perusahaan lain ditolak', "{$k1}/{$k2}");

        // ---------- 3. Beli Basic (QRIS) ----------
        $this->newLine();
        $this->line('<comment>-- 3. Beli paket Basic, bayar QRIS --</comment>');
        [$k1, $h1] = $this->web($hrX, 'GET', '/kartu-nama/paket');
        [$k2] = $this->web($e1, 'GET', '/kartu-nama/paket');
        $this->cek($k1 === 200 && str_contains($h1, 'Rp 25.000') && str_contains($h1, 'Rp 50.000') && $k2 === 403,
            '3.1 Halaman paket menampilkan harga Basic & Premium; karyawan ditolak', "{$k1}/{$k2}");

        $jmlTagihan = SubscriptionInvoice::count();
        [$k1, , $r1] = $this->web($hrY, 'POST', '/kartu-nama/paket/basic/beli');
        $this->cek($k1 === 302 && str_contains($r1, '/kartu-nama/paket') && SubscriptionInvoice::count() === $jmlTagihan && $akses->packageOf($y->id) === 'free',
            '3.2 Perusahaan tanpa langganan/trial tidak bisa membuat tagihan', (string) $k1);

        $subSebelum = $subX->fresh()->only(['status', 'expires_at', 'plan_id', 'last_invoice_id']);
        [$k1, , $r1] = $this->web($hrX, 'POST', '/kartu-nama/paket/basic/beli');
        $inv = SubscriptionInvoice::where('company_id', $x->id)->where('purpose', 'namecard')->latest('id')->first();
        $items = $inv ? InvoiceItem::where('invoice_id', $inv->id)->get() : collect();
        $this->cek($k1 === 302 && $inv && str_contains($r1, "/kartu-nama/tagihan/{$inv->id}") && (float) $inv->total_amount === 25000.0
            && $inv->status === 'pending' && (int) $inv->plan_id === (int) $subX->plan_id && (int) $inv->subscription_id === (int) $subX->id
            && $items->count() === 1 && $items->first()->kind === 'namecard_basic',
            '3.3 Tagihan kartu nama Rp 25.000 dibuat (purpose namecard, satu baris paket Basic)', (string) $k1);
        $this->cek($items->where('kind', 'hardware_setup')->isEmpty(), '3.4 Biaya awal hardware yang belum dibayar TIDAK ikut ke tagihan kartu nama');

        [, , $r2] = $this->web($hrX, 'POST', '/kartu-nama/paket/basic/beli');
        [$k3, , $r3] = $this->web($hrX, 'POST', '/kartu-nama/paket/premium/beli');
        $this->cek(str_contains($r2, "/kartu-nama/tagihan/{$inv->id}") && SubscriptionInvoice::where('company_id', $x->id)->where('purpose', 'namecard')->count() === 1
            && $k3 === 302 && str_contains($r3, '/kartu-nama/paket'),
            '3.5 Beli Basic lagi memakai tagihan yang sama; beli Premium ditolak selama tagihan Basic belum dibayar');
        $this->cek(app(InvoiceService::class)->getPendingInvoice($x) === null,
            '3.6 Tagihan kartu nama tidak dianggap tagihan langganan yang tertunda (status langganan di aplikasi tetap bersih)');

        [$k1, $h1] = $this->web($hrX, 'GET', "/kartu-nama/tagihan/{$inv->id}");
        [$k2] = $this->web($hrY, 'GET', "/kartu-nama/tagihan/{$inv->id}");
        [$k3] = $this->web($hrX, 'POST', "/kartu-nama/tagihan/{$inv->id}/qris");
        $q = QrisPayment::where('invoice_id', $inv->id)->latest('id')->first();
        [$k4, $h4] = $this->web($hrX, 'GET', "/kartu-nama/tagihan/{$inv->id}");
        $this->cek($k1 === 200 && str_contains($h1, $inv->invoice_number) && $k2 === 404 && $k3 === 302 && $q && $q->status === 'pending'
            && (int) $q->amount === 25000 && $k4 === 200 && str_contains($h4, 'Kode QRIS'),
            '3.7 Halaman tagihan; perusahaan lain ditolak; kode QRIS dibuat (Midtrans palsu) dan tampil', "{$k1}/{$k2}/{$k3}/{$k4}");

        app(QrisPaymentService::class)->proses($q->fresh(), ['transaction_status' => 'settlement', 'gross_amount' => '25000.00', 'transaction_id' => 'UJI-H2-TRX'], 'callback');
        $inv->refresh();
        $subSesudah = $subX->fresh()->only(['status', 'expires_at', 'plan_id', 'last_invoice_id']);
        $this->cek($inv->status === 'paid' && $akses->packageOf($x->id) === 'basic' && $akses->mode($x->id) === 'isi'
            && (int) CardPackage::where('company_id', $x->id)->value('invoice_id') === (int) $inv->id,
            '3.8 QRIS lunas -> paket Basic aktif (tercatat dari tagihan)');
        $this->cek($subSesudah == $subSebelum, '3.9 Langganan aplikasi TIDAK diperpanjang / diubah oleh tagihan kartu nama',
            json_encode($subSebelum) . ' -> ' . json_encode($subSesudah));
        $this->cek(app(SubscriptionService::class)->activateFromInvoice($inv->fresh())->id === $subX->id && $subX->fresh()->only(['status', 'expires_at']) == array_intersect_key($subSebelum, ['status' => 1, 'expires_at' => 1])
            && $akses->packageOf($x->id) === 'basic',
            '3.10 activateFromInvoice untuk tagihan kartu nama aman dipanggil ulang (callback dobel): langganan tetap, paket tetap');

        // ---------- 4. Editor paket Basic ----------
        $this->newLine();
        $this->line('<comment>-- 4. Editor paket Basic --</comment>');
        $lama = $dX->fresh()->design;
        $iTeks = collect($lama['sides']['front']['els'])->search(fn ($e) => $e['t'] === 'text');
        $iLogo = collect($lama['sides']['front']['els'])->search(fn ($e) => $e['t'] === 'logo');
        $sisiLogo = 'front';
        if ($iLogo === false) {
            $iLogo = collect($lama['sides']['back']['els'])->search(fn ($e) => $e['t'] === 'logo');
            $sisiLogo = 'back';
        }
        $ubah = $lama;
        $ubah['sides']['front']['els'][$iTeks]['text'] = 'Kartu Resmi {company.name}';
        $ubah['sides']['front']['els'][$iTeks]['x'] = $lama['sides']['front']['els'][$iTeks]['x'] + 5;
        $ubah['sides']['front']['bg'] = '#fafafa';
        [$k1] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Basic', 'design' => $ubah]);
        $baru = $dX->fresh()->design;
        $this->cek($k1 === 200 && $baru['sides']['front']['els'][$iTeks]['text'] === 'Kartu Resmi {company.name}'
            && $baru['sides']['front']['els'][$iTeks]['x'] == $lama['sides']['front']['els'][$iTeks]['x'] && $baru['sides']['front']['bg'] === '#fafafa',
            '4.1 Basic: teks & warna latar tersimpan, letak komponen tetap', (string) $k1);

        $hapus = $lama;
        array_pop($hapus['sides']['front']['els']);
        [$k1, $j1] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Basic', 'design' => $hapus]);
        $this->cek($k1 === 422 && count($dX->fresh()->design['sides']['front']['els']) === count($lama['sides']['front']['els']),
            '4.2 Basic: menghapus / menambah komponen ditolak', (string) $k1);

        [$k1, $j1] = $this->web($hrX, 'POST', '/kartu-nama/unggah', [], ['image' => $this->png()], true);
        $url = (string) ($j1['data']['url'] ?? '');
        if ($url !== '') {
            $this->berkas[] = public_path(ltrim($url, '/'));
        }
        $ok = $k1 === 201 && str_starts_with($url, "/image/name-card/{$x->id}/") && is_file(public_path(ltrim($url, '/')));
        $logoOk = false;
        if ($ok && $iLogo !== false) {
            $ganti = $dX->fresh()->design;
            $lamaLogo = $ganti['sides'][$sisiLogo]['els'][$iLogo];
            $ganti['sides'][$sisiLogo]['els'][$iLogo] = ['t' => 'image', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'r' => 0, 'src' => $url];
            [$k2] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Basic', 'design' => $ganti]);
            $el = $dX->fresh()->design['sides'][$sisiLogo]['els'][$iLogo];
            $logoOk = $k2 === 200 && $el['t'] === 'image' && $el['src'] === $url && $el['x'] == $lamaLogo['x'] && $el['w'] == $lamaLogo['w'];
        }
        $this->cek($ok && ($logoOk || $iLogo === false), '4.3 Basic: unggah gambar ke public/image/name-card; logo diganti gambar di kotak yang sama', "{$k1} {$url}");

        [$k1] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['template_id' => $tBasic->id]);
        [$k2] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['template_id' => $tPremium->id]);
        [$k3] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['blank' => 'landscape']);
        $this->cek($k1 === 302 && $k2 === 403 && $k3 === 403, '4.4 Basic: template Basic terbuka; template Premium & kartu kosong tetap terkunci', "{$k1}/{$k2}/{$k3}");

        // ---------- 5. Naik ke Premium (verifikasi manual superadmin) ----------
        $this->newLine();
        $this->line('<comment>-- 5. Naik ke Premium, verifikasi manual --</comment>');
        $this->cek($akses->priceFor($x->id, 'premium') === 25000.0 && $akses->priceFor($x->id, 'basic') === null, '5.1 Naik Basic -> Premium cukup bayar selisih (Rp 25.000)');
        [$k1] = $this->web($hrX, 'POST', '/kartu-nama/paket/premium/beli');
        $inv2 = SubscriptionInvoice::where('company_id', $x->id)->where('purpose', 'namecard')->where('status', 'pending')->latest('id')->first();
        [$k2, $h2] = $this->web($su, 'GET', "/superadmin/invoices/{$inv2->id}");
        $this->cek($k1 === 302 && $inv2 && (float) $inv2->total_amount === 25000.0 && $k2 === 200 && str_contains($h2, 'Kartu nama paket Premium'),
            '5.2 Tagihan naik ke Premium Rp 25.000; tampil di halaman invoice superadmin dengan rinciannya', "{$k1}/{$k2}");
        [$k1, , $r1] = $this->web($su, 'POST', "/superadmin/invoices/{$inv2->id}/verify", ['method' => 'transfer', 'reference' => 'TRF-UJI-H2', 'note' => 'Uji H2 transfer manual']);
        $this->cek($k1 === 302 && $inv2->fresh()->status === 'paid' && $akses->packageOf($x->id) === 'premium' && $akses->mode($x->id) === 'bebas'
            && $subX->fresh()->only(['status', 'expires_at']) == array_intersect_key($subSebelum, ['status' => 1, 'expires_at' => 1]),
            '5.3 Verifikasi manual superadmin -> Premium aktif, langganan tetap tidak berubah', (string) $k1);

        $bebas = $dX->fresh()->design;
        $bebas['sides']['front']['els'][$iTeks]['x'] = 2;
        [$k1] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Premium', 'design' => $bebas]);
        [$k2] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['blank' => 'portrait']);
        [$k3] = $this->web($hrX, 'POST', '/kartu-nama/desain', ['template_id' => $tPremium->id]);
        $tanpaQr = $bebas;
        foreach (['front', 'back'] as $s) {
            $tanpaQr['sides'][$s]['els'] = array_values(array_filter($tanpaQr['sides'][$s]['els'], fn ($e) => $e['t'] !== 'qr'));
        }
        [$k4] = $this->json($hrX, 'PUT', "/kartu-nama/desain/{$dX->id}", ['name' => 'Kartu Premium', 'design' => $tanpaQr]);
        $this->cek($k1 === 200 && $dX->fresh()->design['sides']['front']['els'][$iTeks]['x'] == 2 && $k2 === 302 && $k3 === 302 && $k4 === 422,
            '5.4 Premium: komponen bebas digeser, kartu kosong & template Premium terbuka; kartu tanpa QR tetap ditolak', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1, , $r1] = $this->web($hrX, 'POST', '/kartu-nama/paket/premium/beli');
        $this->cek(str_contains($r1, '/kartu-nama/paket') && SubscriptionInvoice::where('company_id', $x->id)->where('purpose', 'namecard')->where('status', 'pending')->doesntExist(),
            '5.5 Paket yang sudah dimiliki tidak bisa dibeli lagi');

        // ---------- 6. Tagihan langganan biasa tetap normal ----------
        $this->newLine();
        $this->line('<comment>-- 6. Tagihan langganan biasa tetap normal --</comment>');
        $sub = app(InvoiceService::class)->create($x, $plan);
        $hw = InvoiceItem::where('invoice_id', $sub->id)->where('kind', 'hardware_setup')->count();
        $tertunda = app(InvoiceService::class)->getPendingInvoice($x);
        $this->cek(($sub->fresh()->purpose ?? '') === 'subscription' && $hw === 1 && (float) $sub->fresh()->total_amount === 120000.0 && $tertunda?->id === $sub->id,
            '6.1 Tagihan langganan: purpose subscription, biaya awal hardware tetap ikut (H1), tetap jadi tagihan tertunda', "hw={$hw} total=" . $sub->fresh()->total_amount);
        $expLama = $subX->fresh()->expires_at;
        $sub->markAsPaid();
        app(SubscriptionService::class)->activateFromInvoice($sub->fresh());
        $this->cek($subX->fresh()->expires_at->gt($expLama) && $subX->fresh()->status === 'active' && $akses->packageOf($x->id) === 'premium',
            '6.2 Tagihan langganan lunas tetap memperpanjang langganan; paket kartu nama tidak terpengaruh');

        // ---------- 7. Batalkan tagihan ----------
        $this->newLine();
        $this->line('<comment>-- 7. Batalkan tagihan --</comment>');
        [, , $r1] = $this->web($hrZ, 'POST', '/kartu-nama/paket/basic/beli');
        $invZ = SubscriptionInvoice::where('company_id', $z->id)->where('purpose', 'namecard')->latest('id')->first();
        $this->web($hrZ, 'POST', "/kartu-nama/tagihan/{$invZ->id}/qris");
        $qZ = QrisPayment::where('invoice_id', $invZ->id)->first();
        $expire = count($this->palsu->expired);
        [$k1] = $this->web($hrZ, 'POST', "/kartu-nama/tagihan/{$invZ->id}/batal");
        [$k2] = $this->web($hrZ, 'POST', "/kartu-nama/tagihan/{$invZ->id}/batal");
        $this->cek($k1 === 302 && $invZ->fresh()->status === 'cancelled' && $qZ && $qZ->fresh()->status === 'cancelled' && count($this->palsu->expired) === $expire + 1
            && $akses->packageOf($z->id) === 'free' && $k2 === 302,
            '7.1 HR membatalkan tagihan: tagihan & QRIS dibatalkan, transaksi Midtrans ditutup, paket tetap Gratis', "{$k1}/{$k2}");

        // ---------- 8. API aplikasi HP ----------
        $this->newLine();
        $this->line('<comment>-- 8. API aplikasi HP --</comment>');
        [$k1, $j1] = $this->http($this->tok($e1), 'GET', '/api/company/name-card/saya');
        [$k2] = $this->http($this->tok($ustadz), 'GET', '/api/company/name-card/saya');
        [$k3] = $this->http(null, 'GET', '/api/company/name-card/saya');
        $this->cek($k1 === 200 && ($j1['data']['qr'] ?? '') === $baruTok && ($j1['data']['employee']['name'] ?? '') === 'Andi Karyawan'
            && ($j1['data']['employee']['position'] ?? '') === 'Staf Gudang' && is_array($j1['data']['design'] ?? null) && $k2 === 403 && $k3 === 401,
            '8.1 Karyawan melihat kartu & QR miliknya (desain yang dipakai di aplikasi); pondok & tanpa login ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1, $j1] = $this->http($this->tok($hrX), 'GET', '/api/company/name-card/paket');
        [$k2] = $this->http($this->tok($e1), 'GET', '/api/company/name-card/paket');
        $this->cek($k1 === 200 && ($j1['data']['package'] ?? '') === 'premium' && ($j1['data']['mode'] ?? '') === 'bebas' && $k2 === 403,
            '8.2 HR melihat paket kartu nama lewat API; karyawan ditolak', "{$k1}/{$k2}");

        // ---------- 9. Superadmin ----------
        $this->newLine();
        $this->line('<comment>-- 9. Halaman superadmin --</comment>');
        [$k1, $h1] = $this->web($su, 'GET', '/superadmin/kartu-nama?q=UJI%20H2');
        [$k2] = $this->web($hrX, 'GET', '/superadmin/kartu-nama');
        [$k3, $h3] = $this->web($su, 'GET', '/superadmin/kartu-nama/template');
        [$k4, $h4] = $this->web($su, 'GET', '/kartu-nama/perusahaan');
        $this->cek($k1 === 200 && str_contains($h1, 'UJI H2 PT Kartu') && str_contains($h1, 'Premium') && $k2 === 302 && $k3 === 200 && str_contains($h3, 'Kelola template')
            && $k4 === 200 && str_contains($h4, 'UJI H2 PT Kartu') && ! str_contains($h4, 'UJI H2 Pondok'),
            '9.1 Superadmin membuka halaman paket & template; HR ditolak; daftar perusahaan tanpa pondok/sekolah', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1] = $this->web($su, 'PUT', '/superadmin/kartu-nama/harga', ['basic_price' => 30000, 'premium_price' => 60000, 'basic_active' => 1, 'premium_active' => 1]);
        [$k2] = $this->web($su, 'PUT', "/superadmin/kartu-nama/perusahaan/{$y->id}/paket", ['package' => 'premium', 'note' => 'Hadiah uji H2']);
        $yPremium = $akses->packageOf($y->id) === 'premium' && CardPackage::where('company_id', $y->id)->value('granted_by') == $su->id;
        [$k3] = $this->web($su, 'PUT', "/superadmin/kartu-nama/perusahaan/{$y->id}/paket", ['package' => 'free', 'note' => 'Kembalikan']);
        [$k4] = $this->web($su, 'PUT', "/superadmin/kartu-nama/perusahaan/{$y->id}/paket", ['package' => 'premium']);
        $this->cek($k1 === 302 && $akses->prices() === ['basic' => 30000.0, 'premium' => 60000.0] && $k2 === 302 && $yPremium && $k3 === 302
            && $akses->packageOf($y->id) === 'free' && $k4 === 302 && $akses->packageOf($y->id) === 'free',
            '9.2 Superadmin mengubah harga; memberi / mencabut paket manual (catatan wajib)', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1, , $r1] = $this->web($su, 'POST', "/superadmin/kartu-nama/perusahaan/{$x->id}/buka");
        [$k2, , $r2] = $this->web($hrX, 'GET', '/hr/beranda');
        $this->cek($k1 === 302 && str_contains($r1, '/kartu-nama') && (! str_contains(route('company.dashboard'), '/hr/beranda') || ($k2 === 302 && str_contains($r2, '/kartu-nama'))),
            '9.3 Superadmin membuka editor perusahaan; login web HR (company.dashboard) tidak error', "{$k1}/{$k2}");

        [$k1, , $r1] = $this->web($su, 'POST', '/superadmin/kartu-nama/template', ['name' => 'Uji H2 Template', 'tier' => 'basic', 'source' => (string) $tFree->id]);
        $tBaru = CardTemplate::where('name', 'Uji H2 Template')->first();
        [$k2] = $tBaru ? $this->json($su, 'PUT', "/superadmin/kartu-nama/template/{$tBaru->id}/desain", ['name' => 'Uji H2 Template', 'design' => $tFree->design]) : [0];
        [$k3] = $tBaru ? $this->web($su, 'DELETE', "/superadmin/kartu-nama/template/{$tBaru->id}") : [0];
        $this->cek($k1 === 302 && $tBaru && ! $tBaru->is_active && $tBaru->tier === 'basic' && $k2 === 200 && $k3 === 302 && ! CardTemplate::whereKey($tBaru->id)->exists(),
            '9.4 Superadmin membuat template (belum terbit), menyimpan desain, menghapus', "{$k1}/{$k2}/{$k3}");
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-h2-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji H2', 'city' => 'Kota Uji',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function langganan(Company $c, SubscriptionPlan $plan): CompanySubscription
    {
        return CompanySubscription::create([
            'company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25),
        ])->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-h2-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-h2'),
        ])->save();

        return $u->fresh();
    }

    private function png(): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'h2png');
        file_put_contents($f, base64_decode(self::PNG));

        return new UploadedFile($f, 'logo-uji.png', 'image/png', null, true);
    }

    private function tok(User $u): string
    {
        return $this->token[$u->id] ??= $u->createToken('uji-h2')->plainTextToken;
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.5'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    /**
     * Permintaan web sebagai pengguna tertentu (sesi web).
     *
     * @return array{0: int, 1: mixed, 2: string} status, isi (html, atau array bila $json), alamat redirect
     */
    private function web(User $u, string $metode, string $url, array $isi = [], array $files = [], bool $json = false): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u);
        $server = ['HTTP_ACCEPT' => $json ? 'application/json' : 'text/html', 'REMOTE_ADDR' => '10.9.8.5', 'HTTP_REFERER' => url('/kartu-nama/paket')];
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $files, $server));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $isiRes = (string) $res->getContent();

        return [$res->getStatusCode(), $json ? (json_decode($isiRes, true) ?: []) : $isiRes, (string) $res->headers->get('Location', '')];
    }

    /** @return array{0: int, 1: array} */
    private function json(User $u, string $metode, string $url, array $isi): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u);
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.9.8.5'];
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, [], [], [], $server, json_encode($isi)));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $j = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($j) ? $j : []];
    }

    private function gatewayPalsu(): QrisGateway
    {
        return new class implements QrisGateway {
            public array $charges = [];

            public array $expired = [];

            public function charge(array $params): array
            {
                $this->charges[] = $params;

                return [
                    'status_code' => '201', 'transaction_id' => 'uji-h2-' . count($this->charges), 'transaction_status' => 'pending',
                    'qr_string' => '00020101021226UJIH2QRIS' . $params['transaction_details']['order_id'],
                    'actions' => [['name' => 'generate-qr-code', 'url' => 'https://contoh.invalid/qr.png']],
                ];
            }

            public function status(string $orderId): array
            {
                return ['transaction_status' => 'pending', 'gross_amount' => '0'];
            }

            public function expire(string $orderId): void
            {
                $this->expired[] = $orderId;
            }
        };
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
