<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Note;
use App\Models\PayrollComponent;
use App\Models\Payrool;
use App\Models\PerformanceScore;
use App\Models\Schedule;
use App\Models\ScheduleParticipant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Modules\NameCard\Models\CardDesign;
use App\Modules\NameCard\Models\CardTemplate;
use App\Modules\NameCard\Models\EmployeeCard;
use App\Support\Web\KaryawanMenu;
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
use Throwable;

/**
 * Tahap C9: web karyawan perusahaan — catatan HR, jadwal & undangan, slip gaji, pinjaman, KPI, kartu nama & QR
 * (lewat API karyawan yang sama dengan aplikasi HP).
 *
 *   php artisan company:test-c9        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC9 extends Command
{
    protected $signature = 'company:test-c9';

    protected $description = 'Tahap C9: uji web karyawan catatan, jadwal, slip gaji, pinjaman, KPI, kartu nama (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'notes', 'schedules', 'schedule_participants', 'payrools', 'payroll_components', 'loans', 'loan_payments',
        'performance_scores', 'card_designs', 'employee_cards', 'app_notifications', 'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['karyawan.catatan', 'karyawan.catatan.readall', 'karyawan.catatan.show', 'karyawan.jadwal', 'karyawan.jadwal.show', 'karyawan.jadwal.respond',
        'karyawan.kpi', 'karyawan.kartu', 'karyawan.slip', 'karyawan.slip.show', 'karyawan.pinjaman', 'karyawan.pinjaman.store', 'karyawan.pinjaman.show', 'karyawan.pinjaman.cancel'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    public function handle(): int
    {
        $this->info('=== Uji tahap C9: web karyawan catatan, jadwal, slip gaji, pinjaman, KPI, kartu nama ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route C9 (' . count(self::ROUTE) . ') ada', implode(', ', $hilang));
        $jaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:company,employee', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Semua halaman C9 memakai penjaga tenant.web:company,employee (langganan & peran)', implode(', ', $jaga));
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
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function galat(): string
    {
        return (string) app('session.store')->get('error');
    }

    private function menu(User $u): array
    {
        return collect(KaryawanMenu::untuk($u->fresh()))->flatten(1)->keyBy('label')->all();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', config('app.timezone'))); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C9 Bulanan', 'slug' => 'uji-c9-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C9', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $pt = $this->lembaga('UJI C9 PT Web', 'company');
        CompanySubscription::create(['company_id' => $pt->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        $hr = $this->buatUser($pt->id, 'hr', 'HR C9');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C9');
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C9');
        $andi->forceFill(['salary' => 5000000, 'position' => 'Operator', 'department' => 'Gudang'])->save();
        $budi->forceFill(['salary' => 4000000])->save();

        // ---------- 1. Catatan HR ----------
        $this->line('<comment>-- 1. Catatan HR --</comment>');
        $n1 = Note::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'created_by' => $hr->id, 'type' => 'warning', 'title' => 'Teguran telat C9', 'note' => 'Tiga kali telat minggu ini C9', 'is_read' => false]);
        Note::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'created_by' => $hr->id, 'type' => 'praise', 'title' => 'Apresiasi stok C9', 'note' => 'Rapi sekali C9', 'is_read' => false]);
        $nb = Note::create(['company_id' => $pt->id, 'user_id' => $budi->id, 'created_by' => $hr->id, 'type' => 'general', 'title' => 'Catatan Budi C9', 'note' => 'Untuk Budi C9', 'is_read' => false]);
        $badge1 = (int) ($this->menu($andi)['Catatan HR']['badge'] ?? -1);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/catatan');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/catatan/' . $n1->id);
        [$k3] = $this->web($andi, 'GET', '/karyawan/catatan/' . $nb->id);
        [$k4, $h4] = $this->web($andi, 'GET', '/karyawan/catatan?jenis=praise');
        [$k5] = $this->web($andi, 'POST', '/karyawan/catatan/baca-semua');
        $badge2 = (int) ($this->menu($andi)['Catatan HR']['badge'] ?? -1);
        $this->cek($badge1 === 2 && $k1 === 200 && str_contains($h1, 'Teguran telat C9') && ! str_contains($h1, 'Catatan Budi C9') && str_contains($h1, 'Tandai semua dibaca (2)')
            && $k2 === 200 && str_contains($h2, 'Tiga kali telat minggu ini C9') && str_contains($h2, 'HR C9') && $n1->fresh()->is_read === true && $k3 === 404
            && $k4 === 200 && str_contains($h4, 'Apresiasi stok C9') && ! str_contains($h4, 'Teguran telat C9') && $k5 === 302 && $badge2 === 0 && $nb->fresh()->is_read === false,
            '1.1 Catatan HR: daftar milik sendiri + saring jenis, buka = dibaca, milik orang lain 404, tandai semua dibaca, lencana menu', "{$badge1}/{$badge2} {$k1}/{$k2}/{$k3}/{$k4}/{$k5} {$this->galatTerakhir}");

        // ---------- 2. Jadwal & undangan ----------
        $this->line('<comment>-- 2. Jadwal & undangan --</comment>');
        $jadwal = fn (string $judul, string $mulai, ?int $milik = null) => Schedule::create(['company_id' => $pt->id, 'user_id' => $milik ?? $hr->id, 'created_by' => $hr->id,
            'title' => $judul, 'description' => 'Deskripsi ' . $judul, 'type' => 'meeting', 'start_datetime' => $mulai, 'end_datetime' => Carbon::parse($mulai)->addHour()->format('Y-m-d H:i:s'),
            'status' => 'upcoming', 'is_recurring' => false, 'is_task_duty' => false]);
        $rapat = $jadwal('Rapat stok C9', '2026-12-23 09:00:00');
        ScheduleParticipant::create(['schedule_id' => $rapat->id, 'user_id' => $andi->id, 'status' => 'invited']);
        ScheduleParticipant::create(['schedule_id' => $rapat->id, 'user_id' => $budi->id, 'status' => 'invited']);
        $lama = $jadwal('Rapat lama C9', '2026-12-01 09:00:00');
        ScheduleParticipant::create(['schedule_id' => $lama->id, 'user_id' => $andi->id, 'status' => 'invited']);
        $lain = $jadwal('Rapat HR saja C9', '2026-12-24 09:00:00');
        $badge1 = (int) ($this->menu($andi)['Jadwal & Undangan']['badge'] ?? -1);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/jadwal');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/jadwal/' . $rapat->id);
        [$k3] = $this->web($andi, 'POST', '/karyawan/jadwal/' . $rapat->id . '/jawab', ['status' => 'declined']);
        $g3 = $this->kunciGalat();
        [$k4] = $this->web($andi, 'POST', '/karyawan/jadwal/' . $rapat->id . '/jawab', ['status' => 'accepted', 'note' => 'Siap C9']);
        $sp = ScheduleParticipant::where('schedule_id', $rapat->id)->where('user_id', $andi->id)->first();
        [$k5] = $this->web($andi, 'POST', '/karyawan/jadwal/' . $lama->id . '/jawab', ['status' => 'accepted']);
        $g5 = $this->galat();
        [$k6] = $this->web($andi, 'GET', '/karyawan/jadwal/' . $lain->id);
        [$k7, $h7] = $this->web($andi, 'GET', '/karyawan/jadwal?lihat=semua');
        $this->cek($badge1 === 1 && $k1 === 200 && str_contains($h1, 'Rapat stok C9') && str_contains($h1, 'Undangan menunggu jawaban') && ! str_contains($h1, 'Rapat HR saja C9')
            && $k2 === 200 && str_contains($h2, 'Budi C9') && str_contains($h2, 'Saya hadir') && $k3 === 302 && in_array('note', $g3, true)
            && $k4 === 302 && $sp->status === 'accepted' && $sp->note === 'Siap C9' && $k5 === 302 && str_contains($g5, 'sudah lewat') && $k6 === 404
            && $k7 === 200 && str_contains($h7, 'Rapat lama C9') && (int) ($this->menu($andi)['Jadwal & Undangan']['badge'] ?? -1) === 0,
            '2.1 Jadwal: undangan menunggu (lencana), detail + peserta, tolak wajib alasan, hadir, jadwal lewat ditolak, jadwal tanpa saya 404, lihat semua',
            "{$badge1} {$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} " . implode(',', $g3) . " {$g5} {$this->galatTerakhir}");

        // ---------- 3. Slip gaji ----------
        $this->line('<comment>-- 3. Slip gaji --</comment>');
        [$k0] = $this->web($hr, 'POST', '/hr/payroll/buat-semua', ['bulan' => '2026-12']);
        $pa = Payrool::where('user_id', $andi->id)->whereDate('period_start', '2026-12-01')->first();
        $pb = Payrool::where('user_id', $budi->id)->whereDate('period_start', '2026-12-01')->first();
        if ($pa) {
            $this->web($hr, 'POST', '/hr/payroll/' . $pa->id . '/komponen', ['type' => 'addition', 'name' => 'Tunjangan makan C9', 'amount' => 300000]);
            $this->web($hr, 'POST', '/hr/payroll/' . $pa->id . '/komponen', ['type' => 'deduction', 'name' => 'BPJS C9', 'amount' => 100000]);
            $this->web($hr, 'POST', '/hr/payroll/' . $pa->id . '/setujui');
        }
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/slip-gaji');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/slip-gaji/' . ($pa?->id ?? 0));
        [$k3] = $this->web($andi, 'GET', '/karyawan/slip-gaji/' . ($pb?->id ?? 0));
        $this->cek($k0 === 302 && $pa && $pb && $pa->fresh()->status === 'approved' && $k1 === 200 && str_contains($h1, '01/12/2026') && str_contains($h1, 'Disetujui') && str_contains($h1, 'Rp ' . number_format((float) $pa->fresh()->net_pay, 0, ',', '.'))
            && $k2 === 200 && str_contains($h2, 'SLIP GAJI') && str_contains($h2, 'Andi C9') && str_contains($h2, 'Tunjangan makan C9') && str_contains($h2, 'BPJS C9')
            && str_contains($h2, 'Rp ' . number_format((float) $pa->fresh()->net_pay, 0, ',', '.')) && $k3 === 404,
            '3.1 Slip gaji: daftar per bulan + status, slip siap cetak (tunjangan & potongan dari HR, gaji bersih sama), slip orang lain 404',
            "{$k0}/{$k1}/{$k2}/{$k3} " . json_encode($pa?->fresh()?->only(['status', 'net_pay', 'company_id'])) . ' kolom company_id: ' . (Schema::hasColumn('payrools', 'company_id') ? 'ada' : 'tidak') . " {$this->galatTerakhir}");

        // ---------- 4. Pinjaman ----------
        $this->line('<comment>-- 4. Pinjaman --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/pinjaman');
        [$k2] = $this->web($andi, 'POST', '/karyawan/pinjaman', ['amount' => '5000', 'installments' => '10', 'purpose_category' => 'education', 'payment_type' => 'salary_deduction']);
        $g2 = $this->galat();
        [$k3] = $this->web($andi, 'POST', '/karyawan/pinjaman', ['amount' => '2000000', 'installments' => '10', 'purpose_category' => 'education', 'purpose_note' => 'SPP anak C9',
            'payment_type' => 'salary_deduction', 'payment_date_of_month' => '5']);
        $ln = Loan::where('user_id', $andi->id)->first();
        [$k4] = $this->web($andi, 'POST', '/karyawan/pinjaman', ['amount' => '1000000', 'installments' => '5', 'purpose_category' => 'health', 'payment_type' => 'lump_sum']);
        $g4 = $this->galat();
        [$k5, $h5] = $this->web($andi, 'GET', '/karyawan/pinjaman/' . $ln->id);
        [$k6] = $this->web($budi, 'GET', '/karyawan/pinjaman/' . $ln->id);
        [$k7] = $this->web($andi, 'POST', '/karyawan/pinjaman/' . $ln->id . '/batal', ['reason' => 'Tidak jadi C9']);
        $this->cek($k1 === 200 && str_contains($h1, 'Ajukan pinjaman') && $k2 === 302 && $g2 !== '' && $k3 === 302 && $ln && $ln->status === 'pending'
            && (float) $ln->monthly_installment === 200000.0 && $ln->payment_date_of_month === null && $k4 === 302 && str_contains($g4, 'masih memiliki pinjaman')
            && Loan::where('user_id', $andi->id)->count() === 1 && $k5 === 200 && str_contains($h5, 'Pendidikan') && str_contains($h5, 'SPP anak C9')
            && $k6 === 404 && $k7 === 302 && $ln->fresh()->status === 'canceled' && $ln->fresh()->approval_note === 'Tidak jadi C9',
            '4.1 Pinjaman: jumlah terlalu kecil ditolak, ajukan (cicilan dihitung API), pinjaman kedua ditolak, detail, orang lain 404, batal', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} {$g2} | {$g4} {$this->galatTerakhir}");
        $jalan = Loan::forceCreate(['company_id' => $pt->id, 'user_id' => $andi->id, 'amount' => 1200000, 'balance' => 900000, 'installments' => 4, 'monthly_installment' => 300000,
            'purpose_category' => 'emergency', 'payment_type' => 'salary_deduction', 'status' => 'active', 'approved_by' => $hr->id, 'approved_at' => now()]);
        LoanPayment::create(['loan_id' => $jalan->id, 'user_id' => $andi->id, 'company_id' => $pt->id, 'amount_expected' => 300000, 'amount_paid' => 300000, 'balance_after' => 900000,
            'payment_date' => '2026-12-05', 'method' => 'manual', 'note' => 'Potong gaji C9', 'recorded_by' => $hr->id]);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/pinjaman');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/pinjaman/' . $jalan->id);
        [$k3] = $this->web($andi, 'POST', '/karyawan/pinjaman/' . $jalan->id . '/batal');
        $g3 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'Pinjaman berjalan') && ! str_contains($h1, 'Ajukan pinjaman') && $k2 === 200 && str_contains($h2, 'Potong gaji C9') && str_contains($h2, 'Rp 900.000')
            && $k3 === 302 && str_contains($g3, 'tidak bisa dibatalkan') && $jalan->fresh()->status === 'active',
            '4.2 Pinjaman berjalan: ringkasan di halaman, riwayat bayar & sisa, tidak bisa dibatalkan karyawan', "{$k1}/{$k2}/{$k3} {$g3}");

        // ---------- 5. KPI ----------
        $this->line('<comment>-- 5. KPI --</comment>');
        PerformanceScore::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'year' => 2026, 'month' => 11, 'total_targets' => 20, 'targets_achieved' => 18, 'achievement_rate' => 90, 'final_score' => 88.5]);
        PerformanceScore::create(['company_id' => $pt->id, 'user_id' => $budi->id, 'year' => 2026, 'month' => 11, 'total_targets' => 20, 'targets_achieved' => 19, 'achievement_rate' => 95, 'final_score' => 92]);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/kpi?tahun=2026');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/kpi?tahun=2026&bulan=2026-10');
        $this->cek($k1 === 200 && str_contains($h1, '88.5') && str_contains($h1, 'bulan=2026-11') && str_contains($h1, 'Posisi saya: 2') && str_contains($h1, 'Budi C9')
            && $k2 === 200 && str_contains($h2, 'Belum ada peringkat'),
            '5.1 KPI: skor saya per bulan, peringkat bulan terakhir (posisi saya), bulan tanpa data', "{$k1}/{$k2} {$this->galatTerakhir}");

        // ---------- 6. Kartu nama ----------
        $this->line('<comment>-- 6. Kartu nama & QR --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/kartu-nama');
        $kartu = EmployeeCard::where('company_id', $pt->id)->where('employee_id', $andi->id)->where('active', 1)->first();
        $tpl = CardTemplate::where('is_active', true)->orderBy('sort')->first();
        $ok2 = true;
        $h2 = '';
        if ($tpl) {
            CardDesign::create(['company_id' => $pt->id, 'card_template_id' => $tpl->id, 'name' => 'Desain C9', 'design' => $tpl->design, 'in_app' => true]);
            [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/kartu-nama');
            $ok2 = $k2 === 200 && str_contains($h2, 'NameCard.render') && str_contains($h2, 'Andi C9');
        }
        $this->cek($k1 === 200 && str_contains($h1, 'belum membuat desain') && $kartu && str_contains($h1, $kartu->token) && $ok2
            && EmployeeCard::where('employee_id', $andi->id)->where('active', 1)->count() === 1,
            '6.1 Kartu nama: QR absen (sama dengan aplikasi) tampil walau HR belum membuat desain; desain HR digambar di web' . ($tpl ? '' : ' (tanpa template: bagian desain dilewati)'), "{$k1} {$this->galatTerakhir}");

        // ---------- 7. Menu & akses ----------
        $this->line('<comment>-- 7. Menu & akses --</comment>');
        $menu = array_keys($this->menu($andi));
        [$k1] = $this->web($hr, 'GET', '/karyawan/slip-gaji');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k2] = $this->web($andi, 'GET', '/karyawan/pinjaman');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek(! array_diff(['KPI', 'Catatan HR', 'Jadwal & Undangan', 'Slip Gaji', 'Pinjaman', 'Kartu Nama & QR', 'Izin', 'Laporan Harian', 'Riwayat Absen'], $menu)
            && TenantMenu::untuk($andi->fresh()) === [] && $k1 === 302 && $k2 === 402,
            '7.1 Menu karyawan lengkap (C7 + C8 + C9); HR dialihkan; langganan habis 402', "{$k1}/{$k2} " . implode(',', $menu));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c9');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c9');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c9-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C9',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c9-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c9'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.9', 'HTTP_REFERER' => url('/karyawan')]));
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
