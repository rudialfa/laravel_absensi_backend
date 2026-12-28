<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Hardware\Assignment;
use App\Models\Hardware\Device;
use App\Models\Hardware\DeviceType;
use App\Models\Hardware\InvoiceItem;
use App\Models\Hardware\Price;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Hardware\HardwareQuery;
use App\Services\Hardware\InventoryService;
use App\Services\InvoiceService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap H1: uji inventaris & sewa hardware, biaya hardware di tagihan langganan, paket khusus pelanggan hardware,
 * penarikan otomatis saat langganan berakhir, API & halaman web superadmin.
 *
 *   php artisan company:test-h1        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Tidak ada pembayaran / VA sungguhan.
 */
class CompanyTestH1 extends Command
{
    protected $signature = 'company:test-h1';

    protected $description = 'Tahap H1: uji inventaris & sewa hardware + tagihan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'subscription_invoices',
        'subscription_invoice_items', 'hardware_device_types', 'hardware_devices', 'hardware_assignments', 'hardware_device_logs', 'hardware_prices',
        'school_units', 'va_payments', 'qris_payments', 'app_notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap H1: inventaris & sewa hardware ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Tidak ada pembayaran sungguhan.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasTable('hardware_devices') && Schema::hasTable('hardware_assignments') && Schema::hasTable('subscription_invoice_items')
            && Schema::hasColumn('companies', 'attendance_solution') && Schema::hasColumn('subscription_plans', 'solution'), 'Tabel & kolom H1 ada (migrasi)');
        $this->cek(Route::has('system.hardware.devices') && Route::has('superadmin.hardware.index') && Route::has('superadmin.hardware.prices'), 'Route API & web hardware terdaftar');
        $this->cek(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'hardware:tarik')), 'hardware:tarik terjadwal harian');
        $this->cek(DeviceType::whereIn('code', ['rfid_reader', 'barcode_scanner'])->count() === 2
            && (float) Price::where('customer_type', 'company')->whereHas('type', fn ($q) => $q->where('code', 'barcode_scanner'))->value('setup_fee') >= 0,
            'Jenis alat bawaan (RFID Reader, Barcode Scanner) & tabel harga terisi');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));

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
            config(['cache.default' => $konfigCache[0], 'cache.limiter' => $konfigCache[1]]);
            $laci->setValue($pembatas, $cacheAsli);
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', $tz));
        $inv = app(InvoiceService::class);
        $inventaris = app(InventoryService::class);

        // harga uji (disimpan lalu dibatalkan bersama transaksi)
        $tBarcode = DeviceType::where('code', 'barcode_scanner')->first();
        $tRfid = DeviceType::where('code', 'rfid_reader')->first();
        Price::updateOrCreate(['customer_type' => 'company', 'device_type_id' => $tBarcode->id], ['setup_fee' => 100000, 'monthly_fee' => 0, 'free_months' => 0]);
        Price::updateOrCreate(['customer_type' => 'school', 'device_type_id' => $tRfid->id], ['setup_fee' => 100000, 'monthly_fee' => 0, 'free_months' => 0]);

        $paketUmum = $this->paket('UJI H1 Bulanan Umum', 99000, 30, null, false);
        $paketHw = $this->paket('UJI H1 Hardware Barcode', 20000, 30, 'barcode', false);
        $trialHw = $this->paket('UJI H1 Trial Hardware', 0, 30, 'barcode', true);
        $paketSekolah = $this->paket('UJI H1 Sekolah', 50000, 30, null, false);
        $this->paket('UJI H1 Trial Umum', 0, 7, null, true);

        $x = $this->lembaga('UJI H1 PT Barcode', 'company', 'barcode');
        $y = $this->lembaga('UJI H1 PT Software', 'company', 'software');
        $z = $this->lembaga('UJI H1 PT Belum Bayar', 'company', 'barcode');
        $s = $this->lembaga('UJI H1 Sekolah RFID', 'school', 'rfid');
        $su = $this->buatUser(null, 'superadmin', 'Superadmin Uji H1');
        $hrX = $this->buatUser($x->id, 'hr', 'HR PT Barcode H1');
        $hrY = $this->buatUser($y->id, 'hr', 'HR PT Software H1');

        // ---------- 1. Inventaris lewat API ----------
        $this->line('<comment>-- 1. Inventaris (API superadmin) --</comment>');
        [$k, $j] = $this->api($su, 'POST', 'devices', ['code' => 'UJIH1-BC-01', 'serial_number' => 'SN-H1-0001', 'device_type_id' => $tBarcode->id,
            'brand' => 'Zebra', 'model' => 'DS2208', 'purchase_cost' => 750000, 'purchase_date' => '2026-12-01']);
        $bc1 = (int) ($j['data']['id'] ?? 0);
        [$k2] = $this->api($su, 'POST', 'devices', ['code' => 'UJIH1-BC-01', 'device_type_id' => $tBarcode->id]);
        [$k3] = $this->api($hrX, 'GET', 'devices');
        [$k4] = $this->http(null, 'GET', '/api/system/hardware/devices');
        $this->cek($k === 201 && ($j['data']['status'] ?? '') === 'available' && ($j['data']['condition'] ?? '') === 'baru' && $k2 === 422 && $k3 === 403 && $k4 === 401,
            '1.1 Alat dicatat (Tersedia, kondisi baru); kode ganda ditolak; selain superadmin ditolak', "{$k}/{$k2}/{$k3}/{$k4}");
        $bc2 = $inventaris->buat(['code' => 'UJIH1-BC-02', 'device_type_id' => $tBarcode->id, 'purchase_cost' => 750000, 'condition' => 'baru'], $su)->id;
        $rf1 = $inventaris->buat(['code' => 'UJIH1-RF-01', 'device_type_id' => $tRfid->id, 'purchase_cost' => 500000, 'condition' => 'baru'], $su)->id;

        // ---------- 2. Serah terima ----------
        $this->newLine();
        $this->line('<comment>-- 2. Serah terima --</comment>');
        [$k1, $j1] = $this->api($su, 'POST', "devices/{$bc1}/assign", ['company_id' => $s->id]);
        [$k2, $j2] = $this->api($su, 'POST', "devices/{$bc1}/assign", ['company_id' => $x->id, 'notes' => 'Dipasang di lobi']);
        [$k3] = $this->api($su, 'POST', "devices/{$bc1}/assign", ['company_id' => $y->id]);
        $this->cek($k1 === 422 && $k2 === 201 && ($j2['data']['status'] ?? '') === 'assigned' && (float) ($j2['data']['setup_fee'] ?? 0) === 100000.0 && $k3 === 422
            && Device::find($bc1)->company_id === $x->id && Device::find($bc1)->status === 'assigned',
            '2.1 Scanner barcode tidak bisa ke sekolah; diserahkan ke PT Barcode dengan biaya awal dari tabel harga; tidak bisa diserahkan dua kali', "{$k1}/{$k2}/{$k3}");
        $rfA = $inventaris->serahkan(Device::find($rf1), $s, ['setup_fee' => 0, 'monthly_fee' => 15000, 'free_months' => 1], $su);
        $zA = $inventaris->serahkan(Device::find($bc2), $z, [], $su);
        $dobel = false;
        try {
            DB::transaction(fn () => Assignment::create(['hardware_device_id' => $bc1, 'company_id' => $y->id, 'status' => 'assigned', 'open_device_id' => $bc1, 'assigned_at' => now()]));
        } catch (QueryException) {
            $dobel = true;
        }
        $this->cek($dobel && (float) $rfA->monthly_fee === 15000.0 && $rfA->free_until?->toDateString() === '2027-01-15',
            '2.2 Database menolak dua penyerahan terbuka untuk satu alat; harga khusus per penyerahan tersimpan (gratis s/d 15 Jan 2027)');

        // ---------- 3. Tagihan ----------
        $this->newLine();
        $this->line('<comment>-- 3. Biaya hardware di tagihan langganan --</comment>');
        $iX = $inv->create($x, $paketHw);
        $itemX = InvoiceItem::where('invoice_id', $iX->id)->get();
        $this->cek((float) $iX->total_amount === 120000.0 && (float) $iX->subtotal === 120000.0 && (float) $iX->fresh()->total_amount === 120000.0
            && $itemX->count() === 1 && $itemX->first()->kind === 'hardware_setup',
            '3.1 Tagihan PT Barcode: paket Rp20.000 + biaya awal Rp100.000 = Rp120.000 (objek yang dipakai VA/QRIS langsung ikut)', (string) $iX->total_amount);
        $iY = $inv->create($y, $paketUmum);
        $this->cek((float) $iY->total_amount === 99000.0 && InvoiceItem::where('invoice_id', $iY->id)->doesntExist(),
            '3.2 Pelanggan tanpa alat: tagihan sama persis seperti sebelum H1', (string) $iY->total_amount);
        $iS = $inv->create($s, $paketSekolah);
        $this->cek((float) $iS->total_amount === 50000.0 && InvoiceItem::where('invoice_id', $iS->id)->doesntExist(),
            '3.3 Sekolah: biaya awal Rp0 & bulan pertama sewa gratis -> tidak ada tambahan', (string) $iS->total_amount);

        $iX->markAsPaid();
        app(SubscriptionService::class)->activateFromInvoice($iX->fresh());
        $aX = Assignment::where('hardware_device_id', $bc1)->whereIn('status', Assignment::OPEN)->first();
        $this->cek($aX->setup_paid_at !== null && (int) $aX->setup_invoice_id === $iX->id, '3.4 Tagihan lunas: biaya awal tercatat lunas');
        $iX2 = $inv->create($x, $paketHw);
        $this->cek((float) $iX2->total_amount === 20000.0, '3.5 Tagihan berikutnya: biaya awal tidak ditagih lagi', (string) $iX2->total_amount);
        $iX2->markAsExpired();

        $iZ = $inv->create($z, $paketHw);
        $iZ->markAsExpired();
        $iZ2 = $inv->create($z, $paketHw);
        $this->cek((float) $iZ2->total_amount === 120000.0 && $zA->fresh()->setup_paid_at === null,
            '3.6 Tagihan kedaluwarsa tanpa bayar: biaya awal ikut lagi di tagihan baru', (string) $iZ2->total_amount);
        $iZ2->markAsExpired();

        $iS->markAsExpired();
        Carbon::setTestNow(Carbon::parse('2027-01-20 10:00', $tz));
        $iS2 = $inv->create($s, $paketSekolah);
        $sewa = InvoiceItem::where('invoice_id', $iS2->id)->where('kind', 'hardware_rental')->first();
        $this->cek($sewa && (float) $sewa->amount === 15000.0 && $sewa->period_start?->toDateString() === '2027-01-20' && $sewa->period_end?->toDateString() === '2027-02-20'
            && (float) $iS2->total_amount === 65000.0, '3.7 Setelah masa gratis: sewa Rp15.000/bulan ikut tagihan (periode 20 Jan - 20 Feb)', (string) $iS2->total_amount);
        $iS2->markAsPaid();
        $iS3 = $inv->create($s, $paketSekolah);
        $sewa3 = InvoiceItem::where('invoice_id', $iS3->id)->where('kind', 'hardware_rental')->first();
        $this->cek($rfA->fresh()->billed_until?->toDateString() === '2027-02-20' && $sewa3 && $sewa3->period_start?->toDateString() === '2027-02-20',
            '3.8 Sewa lunas: dibayar s/d 20 Feb; tagihan berikutnya melanjutkan dari tanggal itu (tidak dobel)');
        $iS3->markAsExpired();
        Carbon::setTestNow(Carbon::parse('2026-12-16 09:00', $tz));

        // ---------- 4. Siklus alat ----------
        $this->newLine();
        $this->line('<comment>-- 4. Aktif, tarik, kembali --</comment>');
        [$k1, $j1] = $this->api($su, 'POST', "devices/{$bc1}/activate");
        [$k2] = $this->api($su, 'POST', "devices/{$bc1}/status", ['status' => 'maintenance']);
        [$k3, $j3] = $this->api($su, 'POST', "devices/{$bc1}/request-return", ['reason' => 'permintaan_pelanggan', 'notes' => 'Pindah kantor']);
        [$k4, $j4] = $this->api($su, 'POST', "devices/{$bc1}/cancel-return");
        $this->cek($k1 === 200 && ($j1['data']['status'] ?? '') === 'active' && $k2 === 422 && $k3 === 200 && ($j3['data']['status'] ?? '') === 'return_requested'
            && $k4 === 200 && ($j4['data']['status'] ?? '') === 'active',
            '4.1 Aktif; status gudang ditolak selama di pelanggan; tandai harus ditarik lalu dibatalkan', "{$k1}/{$k2}/{$k3}/{$k4}");

        // langganan PT Barcode berakhir -> otomatis harus ditarik; bayar lagi -> batal otomatis
        DB::table('company_subscriptions')->where('company_id', $x->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(10)]);
        $n = $inventaris->tandaiPenarikanLanggananBerakhir($x->id);
        [$kw, $jw] = $this->api($su, 'GET', 'withdrawals');
        $ditarik = collect($jw['data'] ?? [])->firstWhere('device_id', $bc1);
        $this->cek($n === 1 && Device::find($bc1)->status === 'return_requested' && $ditarik && ($ditarik['return_reason'] ?? '') === 'langganan_berakhir',
            '4.2 Langganan berakhir: alat otomatis "Harus ditarik" & muncul di daftar penarikan', "{$n}/{$kw}");
        $iX3 = $inv->create($x, $paketHw);
        $iX3->markAsPaid();
        app(SubscriptionService::class)->activateFromInvoice($iX3->fresh());
        $this->cek(Device::find($bc1)->status === 'active' && (float) $iX3->total_amount === 20000.0,
            '4.3 Pelanggan membayar lagi sebelum alat diambil: penarikan otomatis dibatalkan, alat aktif kembali');

        [$k1, $j1] = $this->api($su, 'POST', "devices/{$bc1}/receive-return", ['condition' => 'baik', 'notes' => 'Diterima teknisi']);
        $d = Device::find($bc1);
        $tutup = Assignment::where('hardware_device_id', $bc1)->orderByDesc('id')->first();
        [$k2] = $this->api($su, 'POST', "devices/{$bc1}/assign", ['company_id' => $y->id]);
        [$k3] = $this->api($su, 'POST', "devices/{$bc1}/status", ['status' => 'available']);
        [$k4, $j4] = $this->api($su, 'POST', "devices/{$bc1}/assign", ['company_id' => $y->id]);
        [$k5, $j5] = $this->api($su, 'GET', "devices/{$bc1}");
        $this->cek($k1 === 200 && $d->status === 'returned' && $d->company_id === null && $tutup->status === 'returned' && $tutup->open_device_id === null
            && $k2 === 422 && $k3 === 200 && $k4 === 201 && count($j5['data']['assignments'] ?? []) === 2 && count($j5['data']['logs'] ?? []) >= 8,
            '4.4 Diterima kembali -> diperiksa -> Tersedia -> diserahkan ke pelanggan lain; riwayat 2 penyerahan & semua kejadian tersimpan', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");
        [$k1] = $this->api($su, 'POST', "devices/{$bc2}/status", ['status' => 'lost', 'notes' => 'Dilaporkan hilang oleh pelanggan']);
        $this->cek($k1 === 200 && Device::find($bc2)->status === 'lost' && $zA->fresh()->status === 'lost' && $zA->fresh()->open_device_id === null,
            '4.5 Alat hilang di pelanggan: penyerahan ditutup "hilang", alat & riwayat tetap tersimpan', (string) $k1);

        // ---------- 5. Cara absen & paket khusus ----------
        $this->newLine();
        $this->line('<comment>-- 5. Cara absen pelanggan & paket khusus hardware --</comment>');
        [$k1, $j1] = $this->http($this->tok($hrX), 'GET', '/api/v1/subscriptions/plans');
        [$k2, $j2] = $this->http($this->tok($hrY), 'GET', '/api/v1/subscriptions/plans');
        $idX = collect($j1['data'] ?? [])->pluck('id')->all();
        $idY = collect($j2['data'] ?? [])->pluck('id')->all();
        $this->cek($k1 === 200 && in_array($paketHw->id, $idX, true) && !in_array($paketUmum->id, $idX, true)
            && $k2 === 200 && in_array($paketUmum->id, $idY, true) && !in_array($paketHw->id, $idY, true) && !in_array($trialHw->id, $idY, true),
            '5.1 Daftar paket: pelanggan barcode melihat paket khusus barcode; pelanggan software tetap melihat paket umum saja', "{$k1}/{$k2}");
        $w = $this->lembaga('UJI H1 PT Trial Barcode', 'company', 'barcode');
        $v = $this->lembaga('UJI H1 PT Trial Software', 'company', 'software');
        $tW = app(SubscriptionService::class)->startTrial($w);
        $tV = app(SubscriptionService::class)->startTrial($v);
        $this->cek((int) $tW->plan_id === $trialHw->id && (int) $tW->expires_at->diffInDays($tW->started_at, true) === 30 && (int) $tV->plan_id !== $trialHw->id,
            '5.2 Trial: pelanggan barcode dapat trial hardware 30 hari; pelanggan software tetap trial umum', "{$tW->plan_id}/{$tV->plan_id}");
        [$k1] = $this->api($su, 'PUT', "customers/{$s->id}/solution", ['attendance_solution' => 'barcode']);
        [$k2, $j2] = $this->api($su, 'PUT', "customers/{$y->id}/solution", ['attendance_solution' => 'barcode']);
        [$k3] = $this->api($su, 'PUT', "plans/{$paketUmum->id}/solution", ['solution' => 'rfid']);
        $this->cek($k1 === 422 && $k2 === 200 && Company::find($y->id)->attendance_solution === 'barcode' && $k3 === 200 && SubscriptionPlan::find($paketUmum->id)->solution === 'rfid',
            '5.3 Sekolah tidak bisa memakai barcode; company bisa diubah ke barcode; paket bisa ditandai khusus', "{$k1}/{$k2}/{$k3}");
        [$k1, $j1] = $this->api($su, 'PUT', 'prices', ['items' => [['customer_type' => 'company', 'device_type_id' => $tBarcode->id, 'setup_fee' => 150000, 'monthly_fee' => 5000, 'free_months' => 2]]]);
        $this->cek($k1 === 200 && (float) Price::where('customer_type', 'company')->where('device_type_id', $tBarcode->id)->value('setup_fee') === 150000.0
            && (float) $rfA->fresh()->monthly_fee === 15000.0, '5.4 Harga diubah superadmin; penyerahan lama tetap memakai harga saat diserahkan', (string) $k1);

        // ---------- 6. Ringkasan & halaman web ----------
        $this->newLine();
        $this->line('<comment>-- 6. Ringkasan & halaman web superadmin --</comment>');
        $r = app(HardwareQuery::class)->ringkasan();
        $this->cek($r['total'] >= 3 && $r['per_status']['lost'] >= 1, '6.1 Ringkasan inventaris (total, per status, nilai aset)', json_encode(array_slice($r, 0, 3)));
        $halaman = [
            route('superadmin.hardware.index', [], false)                 => 'UJIH1-BC-01',
            route('superadmin.hardware.show', $bc1, false)                => 'Riwayat penyerahan',
            route('superadmin.hardware.withdrawals', [], false)           => 'Harus Ditarik',
            route('superadmin.hardware.prices', [], false)                => 'UJI H1 Hardware Barcode',
            route('superadmin.hardware.customers', [], false)             => 'UJI H1 PT Barcode',
            route('superadmin.hardware.create', [], false)                => 'Kode alat',
            route('superadmin.invoices.show', $iX->id, false)             => 'Biaya awal pendaftaran',
        ];
        foreach ($halaman as $url => $teks) {
            [$k, $isi] = $this->web($su, $url);
            $this->cek($k === 200 && str_contains($isi, $teks), "6.2 Halaman {$url} tampil", "{$k}" . ($k !== 200 ? ' ' . mb_substr(strip_tags($isi), 0, 200) : ' teks tidak ditemukan: ' . $teks));
        }
        [$k] = $this->web($hrX, route('superadmin.hardware.index', [], false));
        $this->cek($k !== 200, '6.3 Selain superadmin tidak bisa membuka halaman hardware', (string) $k);
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function paket(string $nama, int $harga, int $hari, ?string $solusi, bool $gratis): SubscriptionPlan
    {
        $p = SubscriptionPlan::create([
            'name' => $nama, 'slug' => 'uji-h1-' . Str::lower(Str::random(8)), 'description' => 'Paket uji H1', 'duration_days' => $hari,
            'price' => $harga, 'is_free' => $gratis, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250,
        ]);
        $p->forceFill(['solution' => $solusi])->save();

        return $p->fresh();
    }

    private function lembaga(string $nama, string $jenis, string $solusi): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-h1-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji H1',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
            'attendance_solution' => $solusi,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-h1-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-h1'),
        ])->save();

        return $u->fresh();
    }

    private function tok(User $u): string
    {
        return $this->token[$u->id] ??= $u->createToken('uji-h1')->plainTextToken;
    }

    /** @return array{0: int, 1: array} */
    private function api(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->http($this->tok($u), $metode, '/api/system/hardware/' . ltrim($url, '/'), $isi);
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.4'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    /** Buka halaman web (GET) sebagai pengguna tertentu. @return array{0: int, 1: string} */
    private function web(User $u, string $url): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u);
        $res = app(HttpKernel::class)->handle(Request::create($url, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.4']));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent()];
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
