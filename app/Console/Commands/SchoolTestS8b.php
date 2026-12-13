<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\Payment\SubscriptionController;
use App\Http\Controllers\Api\Payment\SubscriptionQrisController;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\QrisPayment;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\VaPayment;
use App\Services\InvoiceService;
use App\Services\Payment\MidtransQrisGateway;
use App\Services\Payment\QrisGateway;
use App\Services\QrisPaymentService;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S8b: uji pembayaran langganan lewat QRIS.
 *
 *   php artisan school:test-s8b        (target: "Gagal: 0")
 *
 * Tidak memanggil Midtrans: gateway diganti gateway palsu selama uji.
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class SchoolTestS8b extends Command
{
    protected $signature = 'school:test-s8b';

    protected $description = 'Tahap S8b: uji pembayaran langganan QRIS (gateway palsu, data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'subscription_invoices', 'subscription_discounts',
        'va_payments', 'va_payment_logs', 'qris_payments', 'school_units', 'students', 'app_notifications', 'jobs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** Gateway palsu yang mencatat semua panggilan */
    private $palsu;

    public function handle(): int
    {
        $this->info('=== Uji tahap S8b: pembayaran langganan QRIS ===');
        $this->line('Midtrans TIDAK dipanggil (gateway palsu). Semua data uji DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasTable('qris_payments'), 'Tabel qris_payments ada');
        $rute = ['subscriptions.select-qris', 'subscriptions.qris', 'subscriptions.check-qris'];
        $kurang = array_filter($rute, fn ($r) => !Route::has($r));
        $this->cek(!$kurang, 'Route QRIS terdaftar (select-qris, qris, check-qris)', 'kurang: ' . implode(', ', $kurang));
        $callback = (string) @file_get_contents(app_path('Http/Controllers/Api/Payment/MidtransCallbackController.php'));
        $this->cek(str_contains($callback, 'QrisPayment') && str_contains($callback, 'S8b'), 'Callback Midtrans sudah menangani order QRIS');
        $kernel = (string) @file_get_contents(app_path('Console/Kernel.php'));
        $this->cek(str_contains($kernel, 'subscriptions:qris-sync'), 'Scheduler subscriptions:qris-sync terdaftar');
        $this->cek($this->gatewayDari(app(QrisPaymentService::class)) instanceof MidtransQrisGateway, 'Tanpa uji, layanan QRIS memakai gateway Midtrans asli');
        if (!Schema::hasTable('qris_payments')) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigBilling = config('subscription.billing_roles');
        $konfigQris = config('qris');

        $this->palsu = $this->gatewayPalsu();
        app()->instance(QrisGateway::class, $this->palsu);

        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            app()->forgetInstance(QrisGateway::class);
            SchoolContext::clear();
            Carbon::setTestNow();
            config(['subscription.billing_roles' => $konfigBilling, 'qris' => $konfigQris]);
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
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));
        config([
            'subscription.billing_roles.company' => config('subscription.billing_roles.company') ?? 'hr',
            'subscription.billing_roles.school'  => config('subscription.billing_roles.school') ?? 'admin',
            'qris.enabled'        => true,
            'qris.expiry_minutes' => 30,
            'qris.max_amount'     => 10000000,
            'qris.acquirer'       => 'gopay',
        ]);

        $paket = $this->paket(['name' => 'UJI S8b Bulanan', 'price' => 100000, 'duration_days' => 30]);
        $p = $this->lembaga('company', 'UJI S8b Perusahaan');
        $hr = $this->buatUser($p->id, 'hr', 'HR Uji S8b');
        $t0 = now()->copy();

        // ---------- 1. Pilih paket bayar QRIS ----------
        $this->line('<comment>-- 1. Pilih paket, bayar dengan QRIS --</comment>');
        $r = $this->panggil('select', $hr, ['plan_slug' => $paket->slug]);
        $d = $r->getData(true)['data'] ?? [];
        $nomor1 = $d['invoice']['invoice_number'] ?? '';
        $this->cek($r->getStatusCode() === 201 && ($d['qris']['order_id'] ?? '') === $nomor1 . '-Q1' && !empty($d['qris']['qr_url']) && !empty($d['qris']['qr_string']) && ($d['invoice']['status'] ?? '') === 'pending',
            '1.1 Invoice baru + kode QR dibuat (order_id = nomor invoice + -Q1, ada qr_url & qr_string)', $r->getStatusCode() . ' ' . json_encode($r->getData(true)['message'] ?? ''));
        $c = $this->palsu->charge[0] ?? [];
        $this->cek(($c['payment_type'] ?? '') === 'qris' && ($c['transaction_details']['gross_amount'] ?? 0) === 100000 && ($c['custom_expiry']['expiry_duration'] ?? 0) === 30
            && ($c['qris']['acquirer'] ?? '') === 'gopay' && str_starts_with($c['item_details'][0]['name'] ?? '', 'Langganan UJI S8b'),
            '1.2 Permintaan ke Midtrans benar (qris, nominal, berlaku 30 menit, acquirer gopay)', json_encode($c['custom_expiry'] ?? null));
        $this->cek(($d['qris']['sisa_detik'] ?? 0) === 1800 && Carbon::parse($d['qris']['expired_at'] ?? 'now')->equalTo($t0->copy()->addMinutes(30)), '1.3 Masa berlaku QR 30 menit', (string) ($d['qris']['sisa_detik'] ?? '-'));
        $st = app(SubscriptionController::class)->status($this->req('/api/v1/subscriptions/status', 'GET', [], $hr))->getData(true)['data'] ?? [];
        $inv1 = SubscriptionInvoice::where('invoice_number', $nomor1)->first();
        $detail = app(SubscriptionController::class)->invoiceDetail($this->req('/api/v1/subscriptions/invoices/' . ($inv1->id ?? 0), 'GET', [], $hr), (int) ($inv1->id ?? 0))->getData(true)['data'] ?? [];
        $this->cek(($st['pending_invoice']['qris']['order_id'] ?? '') === $nomor1 . '-Q1' && array_key_exists('va', $st['pending_invoice'] ?? []) && $st['pending_invoice']['va'] === null && ($detail['qris']['order_id'] ?? '') === $nomor1 . '-Q1',
            '1.4 Endpoint status & detail invoice menampilkan QRIS yang aktif');
        $r = $this->panggil('pay', $hr, []);
        $this->cek($r->getStatusCode() === 200 && ($r->getData(true)['data']['qris']['order_id'] ?? '') === $nomor1 . '-Q1' && count($this->palsu->charge) === 1,
            '1.5 Minta QRIS lagi saat kode masih berlaku: kode yang sama dipakai (tidak membuat transaksi baru)');

        // ---------- 2. Ganti dari VA ke QRIS ----------
        $this->newLine();
        $this->line('<comment>-- 2. Ganti invoice ber-VA ke QRIS --</comment>');
        $inv2 = app(InvoiceService::class)->create($p, $paket);
        $va = VaPayment::create([
            'invoice_id' => $inv2->id, 'company_id' => $p->id, 'bank' => 'bca', 'va_number' => 'UJIS8B' . random_int(100000, 999999),
            'va_name' => $p->name, 'amount' => $inv2->total_amount, 'status' => 'pending', 'created_va_at' => now(), 'expired_at' => $inv2->due_at,
        ]);
        $r = $this->panggil('pay', $hr, ['invoice_number' => $inv2->invoice_number]);
        $this->cek($r->getStatusCode() === 201 && ($r->getData(true)['data']['qris']['order_id'] ?? '') === $inv2->invoice_number . '-Q1'
            && $va->fresh()->status === 'cancelled' && in_array($inv2->invoice_number, $this->palsu->expire, true),
            '2.1 VA lama ditutup (di Midtrans & database) lalu kode QR dibuat', $r->getStatusCode() . ' VA=' . $va->fresh()->status);
        $r = $this->panggil('pay', $hr, ['invoice_number' => $inv2->invoice_number, 'baru' => true]);
        $q21 = QrisPayment::where('order_id', $inv2->invoice_number . '-Q1')->first();
        $this->cek($r->getStatusCode() === 201 && ($r->getData(true)['data']['qris']['order_id'] ?? '') === $inv2->invoice_number . '-Q2'
            && $q21?->status === 'cancelled' && in_array($inv2->invoice_number . '-Q1', $this->palsu->expire, true),
            '2.2 Minta kode QR baru: kode lama ditutup, order_id berikutnya -Q2');

        // ---------- 3. Lunas ----------
        $this->newLine();
        $this->line('<comment>-- 3. Pembayaran lunas --</comment>');
        $svc = app(QrisPaymentService::class);
        $q11 = QrisPayment::where('order_id', $nomor1 . '-Q1')->firstOrFail();
        $svc->proses($q11, $this->lunasData($q11), 'callback');
        $sub = CompanySubscription::where('company_id', $p->id)->first();
        $this->cek($q11->fresh()->status === 'paid' && $q11->fresh()->paid_via === 'callback' && $inv1->fresh()->status === 'paid' && $sub?->status === 'active'
            && $sub->expires_at->equalTo($t0->copy()->addDays(30)) && (int) $sub->last_invoice_id === (int) $inv1->id,
            '3.1 Callback lunas: QRIS & invoice lunas, langganan aktif 30 hari', 'sub=' . ($sub?->status ?? '-') . ' s/d ' . ($sub?->expires_at ?? '-'));
        $svc->proses($q11->fresh(), $this->lunasData($q11), 'callback');
        $this->cek($sub->fresh()->expires_at->equalTo($t0->copy()->addDays(30)), '3.2 Callback dobel tidak memperpanjang dua kali');
        $q22 = QrisPayment::where('order_id', $inv2->invoice_number . '-Q2')->firstOrFail();
        $svc->proses($q22, $this->lunasData($q22), 'callback');
        $this->cek($inv2->fresh()->status === 'paid' && $sub->fresh()->expires_at->equalTo($t0->copy()->addDays(60)),
            '3.3 Invoice kedua lunas: langganan diperpanjang dari tanggal berakhir lama (+30 hari lagi)', (string) $sub->fresh()->expires_at);
        $svc->proses($q21->fresh(), $this->lunasData($q21), 'callback');
        $this->cek($q21->fresh()->status === 'paid' && str_contains((string) $inv2->fresh()->notes, 'Pembayaran ganda') && $sub->fresh()->expires_at->equalTo($t0->copy()->addDays(60)),
            '3.4 Kode lama ternyata ikut dibayar: dicatat "Pembayaran ganda" untuk refund, langganan tidak bertambah');

        // ---------- 4. Nominal, kedaluwarsa, cek status, scheduler ----------
        $this->newLine();
        $this->line('<comment>-- 4. Nominal, kedaluwarsa, cek status, scheduler --</comment>');
        $inv3 = app(InvoiceService::class)->create($p, $paket);
        $q31 = $svc->buat($inv3);
        $salah = $this->lunasData($q31);
        $salah['gross_amount'] = '99999.00';
        $svc->proses($q31, $salah, 'callback');
        $this->cek($q31->fresh()->status === 'pending' && $inv3->fresh()->status === 'pending', '4.1 Nominal dari Midtrans tidak sama: TIDAK dianggap lunas');
        $svc->proses($q31, ['transaction_status' => 'expire', 'gross_amount' => '100000.00'], 'callback');
        $this->cek($q31->fresh()->status === 'expired' && $inv3->fresh()->status === 'pending', '4.2 QR kedaluwarsa: invoice tetap menunggu bayar (bisa buat QR baru)');
        $q32 = $svc->buat($inv3);
        $this->palsu->statusData[$q32->order_id] = $this->lunasData($q32);
        $r = $this->panggil('check', $hr, ['invoice_number' => $inv3->invoice_number]);
        $this->cek(($r->getData(true)['data']['status'] ?? '') === 'paid' && ($r->getData(true)['data']['invoice_status'] ?? '') === 'paid' && $q32->fresh()->paid_via === 'cek_status',
            '4.3 Tombol cek status: Midtrans bilang lunas -> invoice lunas walaupun callback tidak datang', json_encode($r->getData(true)['data']['status'] ?? $r->getData(true)));

        $inv4 = app(InvoiceService::class)->create($p, $paket);
        $q41 = $svc->buat($inv4);
        Carbon::setTestNow(now()->addMinutes(40));
        Artisan::call('subscriptions:qris-sync');
        $o = Artisan::output();
        $this->cek($q41->fresh()->status === 'expired' && $inv4->fresh()->status === 'pending' && str_contains($o, 'kedaluwarsa: 1'),
            '4.4 Scheduler: QR lewat masa berlaku & belum dibayar -> kedaluwarsa', trim($o));
        $inv5 = app(InvoiceService::class)->create($p, $paket);
        $q51 = $svc->buat($inv5);
        $this->palsu->statusData[$q51->order_id] = $this->lunasData($q51);
        Carbon::setTestNow(now()->addMinutes(40));
        Artisan::call('subscriptions:qris-sync');
        $o = Artisan::output();
        $this->cek($q51->fresh()->status === 'paid' && $q51->fresh()->paid_via === 'scheduler' && $inv5->fresh()->status === 'paid' && str_contains($o, 'lunas: 1'),
            '4.5 Scheduler: callback hilang tapi sudah dibayar -> diproses lunas', trim($o));

        // ---------- 5. Penjagaan ----------
        $this->newLine();
        $this->line('<comment>-- 5. Penjagaan --</comment>');
        $karyawan = $this->buatUser($p->id, 'employee', 'Karyawan Uji S8b');
        $this->cek($this->panggil('select', $karyawan, ['plan_slug' => $paket->slug])->getStatusCode() === 403, '5.1 Bukan penanggung jawab billing: ditolak (403)');

        $jumlahInvoice = SubscriptionInvoice::where('company_id', $p->id)->count();
        config(['qris.max_amount' => 50000]);
        $r = $this->panggil('select', $hr, ['plan_slug' => $paket->slug]);
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'Virtual Account') && SubscriptionInvoice::where('company_id', $p->id)->count() === $jumlahInvoice,
            '5.2 Nominal di atas batas QRIS: ditolak, diarahkan ke VA, invoice tidak tertinggal', (string) ($r->getData(true)['message'] ?? ''));
        config(['qris.max_amount' => 10000000]);

        $this->palsu->gagal = true;
        $r = $this->panggil('select', $hr, ['plan_slug' => $paket->slug]);
        $this->palsu->gagal = false;
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'QRIS gagal dibuat') && SubscriptionInvoice::where('company_id', $p->id)->count() === $jumlahInvoice,
            '5.3 Midtrans menolak (mis. kanal QRIS belum aktif): pesan jelas, invoice tidak tertinggal', (string) ($r->getData(true)['message'] ?? ''));

        config(['qris.enabled' => false]);
        $r = $this->panggil('select', $hr, ['plan_slug' => $paket->slug]);
        config(['qris.enabled' => true]);
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'tidak tersedia'), '5.4 QRIS dimatikan lewat QRIS_ENABLED=false: ditolak dengan pesan jelas');

        $s = $this->lembaga('school', 'UJI S8b Sekolah');
        $adminS = $this->buatUser($s->id, 'admin', 'Admin Sekolah S8b');
        $paketSekolah = $this->paket(['name' => 'UJI S8b Sekolah 1 Siswa', 'price' => 50000, 'company_type' => 'school', 'max_students' => 1]);
        $unit = SchoolUnit::forSchool($s->id)->value('id');
        foreach (['S8B-1', 'S8B-2'] as $nis) {
            SchoolContext::run($s->id, fn () => Student::create(['school_unit_id' => $unit, 'nis' => $nis, 'name' => "Siswa {$nis}", 'gender' => 'L']));
        }
        $r = $this->panggil('select', $adminS, ['plan_slug' => $paketSekolah->slug]);
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'lebih besar'), '5.5 Sekolah: paket QRIS tetap mengikuti kuota siswa (S8a)', (string) ($r->getData(true)['message'] ?? ''));

        $inv6 = app(InvoiceService::class)->create($p, $paket);
        $inv6->forceFill(['due_at' => now()->addMinutes(10)])->save();
        $r = $this->panggil('pay', $hr, ['invoice_number' => $inv6->invoice_number]);
        $akhir = end($this->palsu->charge) ?: [];
        $this->cek($r->getStatusCode() === 201 && ($akhir['custom_expiry']['expiry_duration'] ?? 0) === 10, '5.6 Masa berlaku QR tidak melewati batas bayar invoice (10 menit tersisa -> QR 10 menit)');
        $inv6->forceFill(['due_at' => now()->subMinute()])->save();
        $r = $this->panggil('pay', $hr, ['invoice_number' => $inv6->invoice_number, 'baru' => true]);
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'Batas waktu'), '5.7 Invoice lewat batas bayar: tidak bisa dibuatkan QR', (string) ($r->getData(true)['message'] ?? ''));
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function gatewayPalsu(): QrisGateway
    {
        return new class implements QrisGateway {
            public array $charge = [];
            public array $expire = [];
            public array $statusData = [];
            public bool $gagal = false;
            private int $n = 0;

            public function charge(array $params): array
            {
                if ($this->gagal) {
                    throw new \RuntimeException('Payment channel is not activated.');
                }
                $this->charge[] = $params;
                $this->n++;

                return [
                    'status_code'        => '201',
                    'transaction_id'     => 'uji-s8b-trx-' . $this->n,
                    'order_id'           => $params['transaction_details']['order_id'],
                    'gross_amount'       => $params['transaction_details']['gross_amount'] . '.00',
                    'payment_type'       => 'qris',
                    'transaction_status' => 'pending',
                    'qr_string'          => '00020101021226UJIS8B' . $this->n,
                    'actions'            => [['name' => 'generate-qr-code', 'method' => 'GET', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/uji-s8b-' . $this->n . '/qr-code']],
                ];
            }

            public function status(string $orderId): array
            {
                if (!isset($this->statusData[$orderId])) {
                    throw new \RuntimeException("404 Transaction doesn't exist.");
                }

                return $this->statusData[$orderId];
            }

            public function expire(string $orderId): void
            {
                $this->expire[] = $orderId;
            }
        };
    }

    private function gatewayDari(QrisPaymentService $svc): ?object
    {
        $prop = new \ReflectionProperty(QrisPaymentService::class, 'gateway');
        $prop->setAccessible(true);

        return $prop->getValue($svc);
    }

    private function lunasData(QrisPayment $q): array
    {
        return [
            'transaction_status' => 'settlement',
            'gross_amount'       => number_format((float) $q->amount, 2, '.', ''),
            'transaction_id'     => 'uji-s8b-bayar-' . $q->id,
            'status_code'        => '200',
        ];
    }

    private function req(string $url, string $metode, array $isi, User $user): Request
    {
        $req = Request::create($url, $metode, $isi);
        $req->setUserResolver(fn () => $user);

        return $req;
    }

    private function panggil(string $aksi, User $user, array $isi): JsonResponse
    {
        $url = ['select' => 'select-qris', 'pay' => 'qris', 'check' => 'check-qris'][$aksi];

        return app(SubscriptionQrisController::class)->{$aksi}($this->req('/api/v1/subscriptions/' . $url, 'POST', $isi, $user));
    }

    private function paket(array $isi): SubscriptionPlan
    {
        return SubscriptionPlan::create($isi + [
            'slug'          => 'uji-s8b-' . Str::lower(Str::random(8)),
            'description'   => 'Paket uji S8b',
            'duration_days' => 30,
            'is_free'       => false,
            'is_popular'    => false,
            'is_active'     => true,
            'sort_order'    => 251,
        ]);
    }

    private function lembaga(string $jenis, string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-s8b-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S8b',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '07:00',
            'time_out'    => '15:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => $jenis,
            'is_boarding' => false,
            'is_active'   => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s8b-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s8b',
        ])->save();

        return $user->fresh();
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
