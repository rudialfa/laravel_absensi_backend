<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\OvertimeRequest;
use App\Models\PayrollComponent;
use App\Models\Payrool;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Web\TenantMenu;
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
 * Tahap W3: uji web HR payroll (gaji pokok, buat payroll sebulan, lembur, cicilan pinjaman sebagai potongan, komponen,
 * setujui, dibayar, slip) & pinjaman (buat, setujui/tolak/batalkan, bayar, hapus pembayaran).
 *
 *   php artisan company:test-w3        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestW3 extends Command
{
    protected $signature = 'company:test-w3';

    protected $description = 'Tahap W3: uji web HR payroll & pinjaman (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'payrools', 'payroll_components', 'loans',
        'loan_payments', 'overtime_requests', 'attendances', 'app_notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W3: web HR payroll & pinjaman ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['hr.payrolls.index', 'hr.payrolls.generate', 'hr.payrolls.store', 'hr.payrolls.show', 'hr.payrolls.approve', 'hr.payrolls.paid',
            'hr.payrolls.slip', 'hr.payrolls.salaries', 'hr.payrolls.components.store', 'hr.loans.index', 'hr.loans.store', 'hr.loans.approve',
            'hr.loans.reject', 'hr.loans.cancel', 'hr.loans.pay', 'hr.loans.payments.destroy'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W3 terdaftar (payroll, gaji pokok, slip, pinjaman)', implode(', ', $hilang));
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
            'name' => 'UJI W3 Bulanan', 'slug' => 'uji-w3-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W3', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 253,
        ]);
        $x = $this->lembaga('UJI W3 PT Gaji', 'company');
        $y = $this->lembaga('UJI W3 PT Lain', 'company');
        $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $hr = $this->buatUser($x->id, 'hr', 'HR Gaji W3');
        $hrY = $this->buatUser($y->id, 'hr', 'HR Lain W3');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Tiga', ['position' => 'Operator', 'department' => 'Gudang']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Tiga');
        $e3 = $this->buatUser($x->id, 'employee', 'Citra Nonaktif', ['is_active' => false, 'salary' => 3000000]);
        $e4 = $this->buatUser($x->id, 'employee', 'Dewi Tiga');
        $eY = $this->buatUser($y->id, 'employee', 'Eko PT Lain Tiga', ['salary' => 1000]);

        // ---------- 1. Gaji pokok ----------
        $this->line('<comment>-- 1. Gaji pokok --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/payroll/gaji-pokok');
        [$k2] = $this->web($hr, 'PUT', '/hr/payroll/gaji-pokok', ['gaji' => [$e1->id => '5000000', $e2->id => '4000000', $eY->id => '7']]);
        [$k3] = $this->web($hr, 'PUT', '/hr/payroll/gaji-pokok', ['gaji' => [$e1->id => 'abc']]);
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Tiga') && ! str_contains($h1, 'Citra Nonaktif') && ! str_contains($h1, 'Eko PT Lain')
            && $k2 === 302 && (float) $e1->fresh()->salary === 5000000.0 && (float) $e2->fresh()->salary === 4000000.0 && (float) $eY->fresh()->salary === 1000.0
            && $k3 === 302 && (float) $e1->fresh()->salary === 5000000.0,
            '1.1 Gaji pokok diisi dari web; karyawan perusahaan lain tidak tersentuh; isian bukan angka ditolak', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Pinjaman ----------
        $this->newLine();
        $this->line('<comment>-- 2. Pinjaman --</comment>');
        [$k1, , $l1] = $this->web($hr, 'POST', '/hr/pinjaman', ['user_id' => $e1->id, 'amount' => 1200000, 'installments' => 6,
            'purpose_category' => 'education', 'purpose_note' => 'SPP anak', 'payment_type' => 'salary_deduction']);
        $p1 = Loan::where('user_id', $e1->id)->first();
        [$k2] = $this->web($hr, 'POST', '/hr/pinjaman', ['user_id' => $e1->id, 'amount' => 500000, 'installments' => 2, 'purpose_category' => 'other', 'payment_type' => 'salary_deduction']);
        [$k3] = $this->web($hr, 'POST', '/hr/pinjaman', ['user_id' => $e4->id, 'amount' => 500000, 'installments' => 2, 'purpose_category' => 'other', 'payment_type' => 'scheduled_date']);
        [$k4] = $this->web($hr, 'POST', '/hr/pinjaman', ['user_id' => $eY->id, 'amount' => 500000, 'installments' => 2, 'purpose_category' => 'other', 'payment_type' => 'lump_sum']);
        [$k5] = $this->web($hr, 'POST', '/hr/pinjaman', ['user_id' => $e2->id, 'amount' => 300000, 'installments' => 5, 'purpose_category' => 'health', 'payment_type' => 'lump_sum']);
        $p2 = Loan::where('user_id', $e2->id)->first();
        $this->cek($k1 === 302 && $p1 && str_ends_with($l1, '/hr/pinjaman/' . $p1->id) && $p1->status === 'active' && (float) $p1->balance === 1200000.0
            && (float) $p1->monthly_installment === 200000.0 && (int) $p1->approved_by === (int) $hr->id
            && $k2 === 302 && Loan::where('user_id', $e1->id)->count() === 1 && $k3 === 302 && ! Loan::where('user_id', $e4->id)->exists()
            && $k4 === 302 && ! Loan::where('user_id', $eY->id)->exists() && $k5 === 302 && $p2 && (int) $p2->installments === 1,
            '2.1 Pinjaman dibuat HR langsung berjalan (cicilan otomatis); pinjaman kedua, tanggal bayar kosong, karyawan perusahaan lain ditolak; sekali lunas = 1 cicilan',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        $pend = Loan::forceCreate(['company_id' => $x->id, 'user_id' => $e4->id, 'amount' => 400000, 'balance' => 400000, 'installments' => 4,
            'monthly_installment' => 100000, 'purpose_category' => 'emergency', 'payment_type' => 'salary_deduction', 'status' => 'pending']);
        [$k1] = $this->web($hr, 'POST', '/hr/pinjaman/' . $pend->id . '/tolak', ['approval_note' => '']);
        $masih = $pend->fresh()->status === 'pending';
        [$k2] = $this->web($hr, 'POST', '/hr/pinjaman/' . $pend->id . '/tolak', ['approval_note' => 'Masih ada tunggakan']);
        $pend2 = Loan::forceCreate(['company_id' => $x->id, 'user_id' => $e4->id, 'amount' => 400000, 'balance' => 400000, 'installments' => 4,
            'monthly_installment' => 100000, 'purpose_category' => 'emergency', 'payment_type' => 'salary_deduction', 'status' => 'pending']);
        [$k3] = $this->web($hr, 'POST', '/hr/pinjaman/' . $pend2->id . '/setujui', ['monthly_installment' => 50000, 'approval_note' => 'OK']);
        [$k4] = $this->web($hrY, 'POST', '/hr/pinjaman/' . $pend2->id . '/batal', ['approval_note' => 'Iseng']);
        [$k5] = $this->web($hr, 'POST', '/hr/pinjaman/' . $pend2->id . '/batal', ['approval_note' => 'Karyawan berhenti']);
        $this->cek($k1 === 302 && $masih && $k2 === 302 && $pend->fresh()->status === 'rejected' && $pend->fresh()->approval_note === 'Masih ada tunggakan'
            && $k3 === 302 && (float) $pend2->fresh()->monthly_installment === 50000.0 && $k4 === 404 && $k5 === 302 && $pend2->fresh()->status === 'canceled',
            '2.2 Tolak wajib alasan; setujui dengan cicilan baru; batalkan; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        [$k1] = $this->web($hr, 'POST', '/hr/pinjaman/' . $p1->id . '/bayar', ['amount_paid' => 200000, 'payment_date' => '2026-12-05', 'method' => 'manual', 'note' => 'Transfer']);
        $sesudah = (float) $p1->fresh()->balance;
        $bayar = LoanPayment::where('loan_id', $p1->id)->first();
        [$k2] = $this->web($hr, 'DELETE', '/hr/pinjaman/' . $p1->id . '/bayar/' . $bayar->id);
        [$k3] = $this->web($hr, 'POST', '/hr/pinjaman/' . $p2->id . '/bayar', ['amount_paid' => 500000, 'payment_date' => '2026-12-06', 'method' => 'lump_sum']);
        [$k4, $h4] = $this->web($hr, 'GET', '/hr/pinjaman/' . $p1->id);
        [$k5] = $this->web($hrY, 'GET', '/hr/pinjaman/' . $p1->id);
        $this->cek($k1 === 302 && $sesudah === 1000000.0 && (int) $bayar->recorded_by === (int) $hr->id && $k2 === 302 && (float) $p1->fresh()->balance === 1200000.0
            && LoanPayment::where('loan_id', $p1->id)->count() === 0 && $k3 === 302 && (float) $p2->fresh()->balance === 0.0 && $p2->fresh()->status === 'paid'
            && $k4 === 200 && str_contains($h4, 'SPP anak') && $k5 === 404,
            '2.3 Catat bayar (sisa berkurang), hapus bayar (sisa kembali), bayar lebih dari sisa = lunas; detail; perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/pinjaman');
        $res = $this->webRaw($hr, 'GET', '/hr/pinjaman/unduh');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Tiga') && ! str_contains($h1, 'Eko PT Lain') && $res->getStatusCode() === 200 && str_contains($isi, 'Budi Tiga'),
            '2.4 Daftar & Excel pinjaman', (string) $k1);

        // ---------- 3. Payroll ----------
        $this->newLine();
        $this->line('<comment>-- 3. Payroll --</comment>');
        OvertimeRequest::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => '2026-12-10', 'start_time' => '17:00:00', 'end_time' => '19:00:00',
            'minutes' => 120, 'reason' => 'Uji lembur W3', 'status' => 'approved']);
        [$k1, , $l1] = $this->web($hr, 'POST', '/hr/payroll/buat-semua', ['bulan' => '2026-12', 'upah_lembur_per_jam' => 30000]);
        $py = fn (User $u) => Payrool::where('user_id', $u->id)->where('period_start', '2026-12-01')->first();
        $g1 = $py($e1);
        $g2 = $py($e2);
        $cic = $g1 ? PayrollComponent::where('payroll_id', $g1->id)->where('type', 'deduction')->get() : collect();
        $this->cek($k1 === 302 && str_contains($l1, 'bulan=2026-12') && $g1 && $g2 && (string) $g1->period_end === '2026-12-31'
            && (float) $g1->base_salary === 5000000.0 && (float) $g1->overtime_pay === 60000.0 && $cic->count() === 1 && (float) $cic->first()->amount === 200000.0
            && (float) $g1->fresh()->net_pay === 4860000.0 && (float) $g2->net_pay === 4000000.0 && ! $py($e3) && ! $py($eY) && ! $py($hr)
            && (float) $p1->fresh()->balance === 1200000.0,
            '3.1 Buat payroll sebulan: gaji pokok, lembur disetujui × upah/jam, cicilan "potong gaji" tampil sebagai potongan (saldo pinjaman tetap); karyawan nonaktif, HR & perusahaan lain tidak ikut',
            $g1 ? json_encode(['net' => $g1->fresh()->net_pay, 'ot' => $g1->overtime_pay, 'pot' => $cic->sum('amount')]) : 'tidak ada payroll');
        $n = Payrool::whereIn('user_id', [$e1->id, $e2->id])->count();
        [$k1] = $this->web($hr, 'POST', '/hr/payroll/buat-semua', ['bulan' => '2026-12']);
        $this->cek($k1 === 302 && Payrool::whereIn('user_id', [$e1->id, $e2->id])->count() === $n
            && PayrollComponent::where('payroll_id', $g1->id)->where('type', 'deduction')->count() === 1,
            '3.2 Buat ulang bulan yang sama: tidak ada payroll / potongan dobel', (string) $k1);

        [$k1] = $this->web($hr, 'POST', '/hr/payroll/' . $g1->id . '/komponen', ['type' => 'addition', 'name' => 'Tunjangan makan', 'amount' => 300000]);
        $n1 = (float) $g1->fresh()->net_pay;
        [$k2] = $this->web($hr, 'PUT', '/hr/payroll/' . $g1->id, ['bonus' => 100000, 'overtime_pay' => 60000]);
        $n2 = (float) $g1->fresh()->net_pay;
        $tunj = PayrollComponent::where('payroll_id', $g1->id)->where('type', 'addition')->first();
        [$k3] = $this->web($hr, 'DELETE', '/hr/payroll/' . $g1->id . '/komponen/' . $tunj->id);
        [$k4, $h4] = $this->web($hr, 'GET', '/hr/payroll/' . $g1->id);
        [$k5] = $this->web($hrY, 'GET', '/hr/payroll/' . $g1->id);
        $this->cek($k1 === 302 && $n1 === 5160000.0 && $k2 === 302 && $n2 === 5260000.0 && $k3 === 302 && (float) $g1->fresh()->net_pay === 4960000.0
            && $k4 === 200 && str_contains($h4, 'Cicilan pinjaman') && $k5 === 404,
            '3.3 Tunjangan, bonus, hapus komponen: gaji bersih dihitung ulang; detail; perusahaan lain 404', "{$n1}/{$n2}/{$k3}/{$k4}/{$k5}");

        [$k1] = $this->web($hr, 'POST', '/hr/payroll/' . $g1->id . '/setujui');
        [$k2] = $this->web($hr, 'PUT', '/hr/payroll/' . $g1->id, ['bonus' => 999999, 'overtime_pay' => 0]);
        [$k3] = $this->web($hr, 'POST', '/hr/payroll/' . $g1->id . '/komponen', ['type' => 'addition', 'name' => 'Telat', 'amount' => 1]);
        [$k4] = $this->web($hr, 'POST', '/hr/payroll/' . $g1->id . '/dibayar');
        [$k5] = $this->web($hr, 'DELETE', '/hr/payroll/' . $g1->id);
        $this->cek($k1 === 302 && $k2 === 302 && $k3 === 302 && (float) $g1->fresh()->bonus === 100000.0 && PayrollComponent::where('payroll_id', $g1->id)->count() === 1
            && $k4 === 302 && $g1->fresh()->status === 'paid' && $k5 === 302 && Payrool::find($g1->id) && (float) $p1->fresh()->balance === 1200000.0,
            '3.4 Setujui -> angka terkunci; tandai dibayar; payroll dibayar tidak bisa dihapus; saldo pinjaman tidak berubah otomatis', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        [$k1] = $this->web($hr, 'DELETE', '/hr/payroll/' . $g2->id);
        [$k2, , $l2] = $this->web($hr, 'POST', '/hr/payroll', ['bulan' => '2026-12', 'user_id' => $e2->id, 'bonus' => 50000, 'overtime_pay' => 0]);
        $g2b = $py($e2);
        [$k3] = $this->web($hr, 'POST', '/hr/payroll', ['bulan' => '2026-12', 'user_id' => $e2->id]);
        [$k4] = $this->web($hr, 'POST', '/hr/payroll', ['bulan' => '2026-12', 'user_id' => $eY->id]);
        $this->cek($k1 === 302 && ! Payrool::find($g2->id) && $k2 === 302 && $g2b && str_ends_with($l2, '/hr/payroll/' . $g2b->id) && (float) $g2b->net_pay === 4050000.0
            && $k3 === 302 && Payrool::where('user_id', $e2->id)->count() === 1 && $k4 === 302 && ! $py($eY),
            '3.5 Hapus draft; buat payroll satu karyawan; dobel & karyawan perusahaan lain ditolak', "{$k1}/{$k2}/{$k3}/{$k4}");

        [$k1, $h1] = $this->web($hr, 'GET', '/hr/payroll/' . $g1->id . '/slip');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/payroll?bulan=2026-12');
        $res = $this->webRaw($hr, 'GET', '/hr/payroll/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'SLIP GAJI') && str_contains($h1, 'Andi Tiga') && str_contains($h1, 'Rp 4.960.000') && str_contains($h1, 'Cicilan pinjaman')
            && $k2 === 200 && str_contains($h2, 'Andi Tiga') && str_contains($h2, 'Budi Tiga') && ! str_contains($h2, 'Eko PT Lain')
            && $res->getStatusCode() === 200 && str_contains($isi, 'Andi Tiga') && str_contains($isi, 'Dibayar'),
            '3.6 Slip gaji siap cetak; daftar payroll bulan ini; Excel', "{$k1}/{$k2}");

        // ---------- 4. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 4. Akses & menu --</comment>');
        [$k1, , $l1] = $this->web($e1, 'GET', '/hr/payroll');
        [$k2] = $this->web($e1, 'PUT', '/hr/payroll/gaji-pokok', ['gaji' => [$e1->id => 99999999]]);
        $label = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 302 && str_ends_with($l1, '/aplikasi') && $k2 === 302 && (float) $e1->fresh()->salary === 5000000.0
            && in_array('Payroll', $label, true) && in_array('Pinjaman', $label, true),
            '4.1 Karyawan tidak bisa membuka payroll / mengubah gaji; menu HR menampilkan Payroll & Pinjaman', "{$k1}/{$k2}");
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
            'name' => $nama, 'email' => 'uji-w3-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W3',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w3-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w3'),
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
