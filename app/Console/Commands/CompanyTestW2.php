<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyHoliday;
use App\Models\CompanySubscription;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftGroup;
use App\Models\ShiftGroupAssignment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserShiftOverride;
use App\Services\AttendanceRuleService;
use App\Services\Hr\HrAttendanceReport;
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
 * Tahap W2: uji web HR untuk data karyawan, shift & grup shift, shift khusus, hari libur, jadwal/agenda.
 *
 *   php artisan company:test-w2        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Notifikasi uji tidak dikirim ke HP siapa pun.
 */
class CompanyTestW2 extends Command
{
    protected $signature = 'company:test-w2';

    protected $description = 'Tahap W2: uji web HR karyawan, shift, jadwal, hari libur (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'shifts', 'shift_groups',
        'shift_group_users', 'shift_group_assignments', 'user_shift_overrides', 'schedules', 'schedule_participants', 'company_holidays',
        'attendances', 'app_notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W2: web HR karyawan, shift, jadwal, hari libur ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['hr.employees.index', 'hr.employees.store', 'hr.employees.update', 'hr.employees.status', 'hr.employees.export', 'hr.employees.override.store',
            'hr.employees.override.cancel', 'hr.shifts.index', 'hr.shifts.default', 'hr.shifts.groups.show', 'hr.shifts.groups.attach',
            'hr.shifts.groups.assignments.store', 'hr.schedules.index', 'hr.schedules.store', 'hr.schedules.participants.store', 'hr.holidays.index', 'hr.holidays.notify'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W2 terdaftar (karyawan, shift, grup, jadwal, hari libur)', implode(', ', $hilang));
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
        Carbon::setTestNow(Carbon::parse('2026-12-15 09:00', $tz)); // Selasa
        $aturan = app(AttendanceRuleService::class);
        $shiftOf = fn (User $u, string $d) => (int) ($aturan->resolveShift($u->fresh(), $d)?->id ?? 0);

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W2 Bulanan', 'slug' => 'uji-w2-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W2', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 252,
        ]);
        $x = $this->lembaga('UJI W2 PT Web', 'company');
        $y = $this->lembaga('UJI W2 PT Lain', 'company');
        $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $hr = $this->buatUser($x->id, 'hr', 'HR Web W2');
        $hrY = $this->buatUser($y->id, 'hr', 'HR Lain W2');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Dua', ['position' => 'Operator', 'department' => 'Gudang']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Dua', ['department' => 'Kantor']);
        $e3 = $this->buatUser($x->id, 'employee', 'Citra Dua');
        $eY = $this->buatUser($y->id, 'employee', 'Eko PT Lain Dua');

        // ---------- 1. Karyawan ----------
        $this->line('<comment>-- 1. Data karyawan --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/karyawan');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/karyawan?q=Budi');
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/karyawan?departemen=Gudang');
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Dua') && str_contains($h1, 'Citra Dua') && ! str_contains($h1, 'Eko PT Lain')
            && $k2 === 200 && str_contains($h2, 'Budi Dua') && ! str_contains($h2, 'Andi Dua') && $k3 === 200 && str_contains($h3, 'Andi Dua') && ! str_contains($h3, 'Budi Dua'),
            '1.1 Daftar karyawan: hanya karyawan perusahaan sendiri; cari & filter departemen', "{$k1}/{$k2}/{$k3}");

        $email = 'uji-w2-baru-' . Str::lower(Str::random(6)) . '@uji.test';
        $isi = ['name' => 'Eka Baru W2', 'email' => $email, 'phone' => '0811', 'position' => 'Staf', 'department' => 'Gudang', 'password' => 'rahasia1'];
        [$k1, , $l1] = $this->web($hr, 'POST', '/hr/karyawan', $isi);
        $baru = User::where('email', $email)->first();
        $jumlah = User::where('company_id', $x->id)->count();
        [$k2] = $this->web($hr, 'POST', '/hr/karyawan', ['name' => 'Kembar', 'email' => $email, 'password' => 'rahasia1']);
        [$k3] = $this->web($hr, 'POST', '/hr/karyawan', ['name' => 'Tanpa Sandi', 'email' => 'uji-w2-x-' . Str::lower(Str::random(6)) . '@uji.test', 'password' => '12']);
        $this->cek($k1 === 302 && $baru && str_ends_with($l1, '/hr/karyawan/' . $baru->id) && $baru->role === 'employee' && (int) $baru->company_id === (int) $x->id
            && Hash::check('rahasia1', $baru->password) && (bool) $baru->is_active && $k2 === 302 && $k3 === 302 && User::where('company_id', $x->id)->count() === $jumlah,
            '1.2 Tambah karyawan (role employee, password ter-hash, aktif); email kembar & password pendek ditolak', "{$k1}/{$k2}/{$k3}");

        [$k1] = $this->web($hr, 'PUT', '/hr/karyawan/' . $baru->id, ['name' => 'Eka Baru W2', 'email' => $email, 'position' => 'Supervisor', 'department' => 'Gudang', 'password' => '']);
        $ok1 = $baru->fresh()->position === 'Supervisor' && Hash::check('rahasia1', $baru->fresh()->password);
        [$k2] = $this->web($hr, 'PUT', '/hr/karyawan/' . $baru->id, ['name' => 'Eka Baru W2', 'email' => $email, 'position' => 'Supervisor', 'password' => 'gantiBaru9']);
        [$k3] = $this->web($hrY, 'PUT', '/hr/karyawan/' . $e1->id, ['name' => 'Dibajak', 'email' => $e1->email]);
        [$k4] = $this->web($hrY, 'GET', '/hr/karyawan/' . $e1->id);
        $this->cek($k1 === 302 && $ok1 && $k2 === 302 && Hash::check('gantiBaru9', $baru->fresh()->password) && $k3 === 404 && $k4 === 404 && $e1->fresh()->name === 'Andi Dua',
            '1.3 Ubah karyawan: password kosong = tidak diganti, diisi = diganti; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        $e3->createToken('uji-w2');
        [$k1] = $this->web($hr, 'POST', '/hr/karyawan/' . $e3->id . '/status', ['aktif' => 0]);
        $mati = ! $e3->fresh()->is_active && $e3->tokens()->count() === 0;
        [, $h2] = $this->web($hr, 'GET', '/hr/karyawan');
        [, $h3] = $this->web($hr, 'GET', '/hr/karyawan?status=nonaktif');
        $dihitung = collect(app(HrAttendanceReport::class)->karyawan($x->fresh()))->pluck('id')->contains($e3->id);
        [$k4] = $this->web($hr, 'POST', '/hr/karyawan/' . $e3->id . '/status', ['aktif' => 1]);
        [$k5] = $this->web($hr, 'POST', '/hr/karyawan/' . $hr->id . '/status', ['aktif' => 0]);
        $baris = 'href="' . route('hr.employees.show', $e3->id) . '"'; // baris tabel, bukan pesan flash yang menyebut nama
        $this->cek($k1 === 302 && $mati && ! str_contains($h2, $baris) && str_contains($h3, $baris) && ! $dihitung && $k4 === 302 && $e3->fresh()->is_active
            && $k5 === 404 && $hr->fresh()->is_active,
            '1.4 Nonaktifkan: sesi aplikasi dicabut, hilang dari daftar aktif & absensi; aktif lagi; akun HR tidak bisa dinonaktifkan dari sini', "{$k1}/{$k4}/{$k5}");

        $res = $this->webRaw($hr, 'GET', '/hr/karyawan/unduh?status=semua');
        $isiX = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains($isiX, 'Andi Dua') && str_contains($isiX, 'Eka Baru W2') && ! str_contains($isiX, 'Eko PT Lain'),
            '1.5 Unduh daftar karyawan (Excel)', (string) $res->getStatusCode());

        // ---------- 2. Shift ----------
        $this->newLine();
        $this->line('<comment>-- 2. Shift --</comment>');
        $this->web($hr, 'POST', '/hr/shift', ['name' => 'Pagi W2', 'start_time' => '08:00', 'end_time' => '16:00', 'grace_period_minutes' => 10, 'is_default' => 1]);
        $this->web($hr, 'POST', '/hr/shift', ['name' => 'Siang W2', 'start_time' => '13:00', 'end_time' => '21:00']);
        $this->web($hr, 'POST', '/hr/shift', ['name' => 'Malam W2', 'start_time' => '22:00', 'end_time' => '06:00']);
        $sA = Shift::where('company_id', $x->id)->where('name', 'Pagi W2')->first();
        $sB = Shift::where('company_id', $x->id)->where('name', 'Siang W2')->first();
        $sC = Shift::where('company_id', $x->id)->where('name', 'Malam W2')->first();
        [$k1] = $this->web($hr, 'POST', '/hr/shift', ['name' => 'Rusak', 'start_time' => '25:00', 'end_time' => '06:00']);
        $this->cek($sA && $sB && $sC && $sA->is_default && ! $sB->is_default && (int) $sA->grace_period_minutes === 10 && (int) $sB->grace_period_minutes === 15
            && $k1 === 302 && ! Shift::where('company_id', $x->id)->where('name', 'Rusak')->exists(),
            '2.1 Shift dibuat (default, toleransi, shift malam); jam tidak valid ditolak');
        [$k1] = $this->web($hr, 'POST', '/hr/shift/' . $sB->id . '/default');
        [$k2] = $this->web($hr, 'PUT', '/hr/shift/' . $sB->id, ['name' => 'Siang W2', 'start_time' => '12:30', 'end_time' => '21:00', 'grace_period_minutes' => 5]);
        [$k3] = $this->web($hrY, 'GET', '/hr/shift/' . $sA->id . '/ubah');
        $this->cek($k1 === 302 && $sB->fresh()->is_default && ! $sA->fresh()->is_default && $k2 === 302 && substr((string) $sB->fresh()->start_time, 0, 5) === '12:30'
            && $sB->fresh()->is_default && $k3 === 404,
            '2.2 Ganti shift default; ubah jam tidak menghapus status default; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}");
        $this->web($hr, 'POST', '/hr/shift', ['name' => 'Sementara W2', 'start_time' => '07:00', 'end_time' => '15:00']);
        $sD = Shift::where('company_id', $x->id)->where('name', 'Sementara W2')->first();
        [$k1] = $this->web($hr, 'DELETE', '/hr/shift/' . $sB->id);
        [$k2] = $this->web($hr, 'DELETE', '/hr/shift/' . $sD->id);
        $this->cek($k1 === 302 && Shift::find($sB->id) && $k2 === 302 && ! Shift::find($sD->id), '2.3 Shift default tidak bisa dihapus; shift yang tidak dipakai terhapus', "{$k1}/{$k2}");

        // ---------- 3. Grup shift & shift khusus ----------
        $this->newLine();
        $this->line('<comment>-- 3. Grup shift & shift khusus --</comment>');
        [$k1] = $this->web($hr, 'POST', '/hr/shift/grup', ['name' => 'Regu A W2', 'description' => 'Gudang']);
        [$k2] = $this->web($hr, 'POST', '/hr/shift/grup', ['name' => 'Regu A W2']);
        $g = ShiftGroup::where('company_id', $x->id)->where('name', 'Regu A W2')->first();
        $this->cek($k1 === 302 && $g && $k2 === 302 && ShiftGroup::where('company_id', $x->id)->count() === 1, '3.1 Grup shift dibuat; nama kembar ditolak', "{$k1}/{$k2}");
        [$k1] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/anggota', ['user_ids' => [$e1->id, $e2->id]]);
        [$k2] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/anggota', ['user_ids' => [$eY->id]]);
        [$k3] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/anggota', ['user_ids' => [$hr->id]]);
        $this->cek($k1 === 302 && $g->users()->count() === 2 && $k2 === 302 && $k3 === 302, '3.2 Anggota ditambahkan; karyawan perusahaan lain & akun HR ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/jadwal', ['shift_id' => $sA->id, 'start_date' => '2026-12-01', 'notify' => 0]);
        [$k2] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/jadwal', ['shift_id' => $sC->id, 'start_date' => '2026-12-10', 'notify' => 0]);
        [$k3] = $this->web($hr, 'POST', '/hr/shift/grup/' . $g->id . '/jadwal', ['shift_id' => $sD->id, 'start_date' => '2026-12-20']);
        $this->cek($k1 === 302 && $k2 === 302 && $k3 === 302 && ShiftGroupAssignment::where('shift_group_id', $g->id)->count() === 1
            && $shiftOf($e1, '2026-12-15') === (int) $sA->id && $shiftOf($e3, '2026-12-15') === (int) $sB->id,
            '3.3 Jadwal shift grup: anggota memakai shift Pagi; jadwal bertumpuk & shift tak dikenal ditolak; bukan anggota memakai shift default', "{$k1}/{$k2}/{$k3}");
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/shift/grup/' . $g->id);
        [$k2] = $this->web($hrY, 'GET', '/hr/shift/grup/' . $g->id);
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/shift');
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Dua') && str_contains($h1, 'berlaku') && $k2 === 404 && $k3 === 200 && str_contains($h3, 'Regu A W2'),
            '3.4 Halaman grup & daftar shift; grup perusahaan lain 404', "{$k1}/{$k2}/{$k3}");

        [$k1] = $this->web($hr, 'POST', '/hr/karyawan/' . $e1->id . '/shift-khusus', ['shift_id' => $sC->id, 'start_date' => '2026-12-15', 'end_date' => '2026-12-16', 'reason' => 'Tukar shift', 'notify' => 0]);
        $ov = UserShiftOverride::where('user_id', $e1->id)->first();
        $saatKhusus = $shiftOf($e1, '2026-12-15');
        [$k2] = $this->web($hr, 'POST', '/hr/karyawan/' . $e1->id . '/shift-khusus', ['shift_id' => $sB->id, 'start_date' => '2026-12-16', 'notify' => 0]);
        [$k3] = $this->web($hr, 'POST', '/hr/karyawan/' . $eY->id . '/shift-khusus', ['shift_id' => $sB->id, 'start_date' => '2026-12-16']);
        [$k4, $h4] = $this->web($hr, 'GET', '/hr/karyawan/' . $e1->id);
        [$k5] = $this->web($hr, 'POST', '/hr/karyawan/shift-khusus/' . $ov->id . '/batal');
        $this->cek($k1 === 302 && $ov && $saatKhusus === (int) $sC->id && $shiftOf($e2, '2026-12-15') === (int) $sA->id && $k2 === 302 && $k3 === 404
            && UserShiftOverride::where('user_id', $e1->id)->count() === 1 && $k4 === 200 && str_contains($h4, 'Tukar shift')
            && $k5 === 302 && $ov->fresh()->status === 'cancelled' && $shiftOf($e1, '2026-12-15') === (int) $sA->id,
            '3.5 Shift khusus mengalahkan shift grup; bertumpuk ditolak; dibatalkan -> kembali ke shift grup', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        [$k1] = $this->web($hr, 'DELETE', '/hr/shift/' . $sA->id);
        $a = ShiftGroupAssignment::where('shift_group_id', $g->id)->first();
        [$k2] = $this->web($hr, 'GET', '/hr/shift/jadwal-grup/' . $a->id . '/ubah');
        [$k3] = $this->web($hr, 'PUT', '/hr/shift/jadwal-grup/' . $a->id, ['shift_id' => $sA->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'notify' => 0]);
        [$k4] = $this->web($hr, 'DELETE', '/hr/shift/grup/' . $g->id . '/anggota/' . $e2->id);
        $this->cek($k1 === 302 && Shift::find($sA->id) && $k2 === 200 && $k3 === 302 && optional($a->fresh()->end_date)->format('Y-m-d') === '2026-12-31'
            && $k4 === 302 && $shiftOf($e2, '2026-12-15') !== (int) $sA->id && $shiftOf($e1, '2027-01-02') !== (int) $sA->id,
            '3.6 Shift yang dipakai tidak bisa dihapus; jadwal grup diberi tanggal akhir; anggota dikeluarkan kembali ke default', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1] = $this->web($hr, 'DELETE', '/hr/shift/grup/' . $g->id);
        $this->cek($k1 === 302 && ! ShiftGroup::find($g->id) && ShiftGroupAssignment::where('shift_group_id', $g->id)->count() === 0
            && DB::table('shift_group_users')->where('shift_group_id', $g->id)->count() === 0 && $shiftOf($e1, '2026-12-15') !== (int) $sA->id,
            '3.7 Hapus grup: jadwal shift grup ikut dihapus & anggota dilepas (shift grup tidak berlaku diam-diam)', (string) $k1);

        // ---------- 4. Hari libur ----------
        $this->newLine();
        $this->line('<comment>-- 4. Hari libur --</comment>');
        [$k1] = $this->web($hr, 'POST', '/hr/libur', ['name' => 'Cuti bersama W2', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'type' => 'company', 'notify' => 0]);
        $hl = CompanyHoliday::where('company_id', $x->id)->where('name', 'Cuti bersama W2')->first();
        [$k2] = $this->web($hr, 'POST', '/hr/libur', ['name' => 'Bentrok', 'start_date' => '2026-12-25', 'end_date' => '2026-12-25', 'type' => 'company', 'notify' => 0]);
        [$k3] = $this->web($hr, 'POST', '/hr/libur', ['name' => 'Terbalik', 'start_date' => '2026-12-28', 'end_date' => '2026-12-27', 'type' => 'company', 'notify' => 0]);
        $this->cek($k1 === 302 && $hl && app(HrAttendanceReport::class)->libur($x->fresh(), Carbon::parse('2026-12-25')) === 'Cuti bersama W2'
            && $k2 === 302 && $k3 === 302 && CompanyHoliday::where('company_id', $x->id)->count() === 1,
            '4.1 Hari libur tersimpan & langsung dipakai laporan absensi; tanggal bentrok / terbalik ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->web($hr, 'PUT', '/hr/libur/' . $hl->id, ['name' => 'Cuti bersama Natal W2', 'start_date' => '2026-12-24', 'end_date' => '2026-12-24', 'type' => 'company', 'notify' => 0]);
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/libur?tahun=2026');
        [$k3] = $this->web($hrY, 'GET', '/hr/libur/' . $hl->id . '/ubah');
        [$k4] = $this->web($hr, 'DELETE', '/hr/libur/' . $hl->id, ['notify' => 0]);
        $this->cek($k1 === 302 && $k2 === 200 && str_contains($h2, 'Cuti bersama Natal W2') && $k3 === 404 && $k4 === 302 && ! CompanyHoliday::find($hl->id),
            '4.2 Ubah, daftar per tahun, hapus; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 5. Jadwal / agenda ----------
        $this->newLine();
        $this->line('<comment>-- 5. Jadwal & agenda --</comment>');
        [$k1, , $l1] = $this->web($hr, 'POST', '/hr/jadwal', ['title' => 'Rapat W2', 'type' => 'meeting', 'user_id' => $e1->id, 'start_datetime' => '2026-12-16T09:00',
            'end_datetime' => '2026-12-16T10:00', 'location_name' => 'Ruang A', 'reminder_offsets' => [60, 15, 999], 'participants' => [$e2->id, $e1->id]]);
        $j = Schedule::where('company_id', $x->id)->where('title', 'Rapat W2')->first();
        $this->cek($k1 === 302 && $j && str_ends_with($l1, '/hr/jadwal/' . $j->id) && $j->start_datetime?->format('Y-m-d H:i') === '2026-12-16 09:00'
            && ($j->location['name'] ?? '') === 'Ruang A' && $j->reminder_offsets == [60, 15] && (int) $j->created_by === (int) $hr->id
            && $j->participants()->pluck('user_id')->map(fn ($v) => (int) $v)->all() === [(int) $e2->id],
            '5.1 Jadwal dibuat: waktu WIB, tempat, pengingat, peserta (pemilik tidak diundang dobel)', (string) $k1);
        $n = Schedule::where('company_id', $x->id)->count();
        [$k1] = $this->web($hr, 'POST', '/hr/jadwal', ['title' => 'Lewat', 'type' => 'meeting', 'user_id' => $e1->id, 'start_datetime' => '2026-12-14T09:00']);
        [$k2] = $this->web($hr, 'POST', '/hr/jadwal', ['title' => 'Asing', 'type' => 'meeting', 'user_id' => $e1->id, 'start_datetime' => '2026-12-17T09:00', 'participants' => [$eY->id]]);
        [$k3] = $this->web($hr, 'POST', '/hr/jadwal', ['title' => 'Asing 2', 'type' => 'meeting', 'user_id' => $eY->id, 'start_datetime' => '2026-12-17T09:00']);
        $this->cek($k1 === 302 && $k2 === 302 && $k3 === 302 && Schedule::where('company_id', $x->id)->count() === $n,
            '5.2 Waktu lampau, peserta / pemilik dari perusahaan lain ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/jadwal/' . $j->id);
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/jadwal');
        [$k3] = $this->web($hrY, 'GET', '/hr/jadwal/' . $j->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Rapat W2') && str_contains($h1, 'Budi Dua') && $k2 === 200 && str_contains($h2, 'Rapat W2') && $k3 === 404,
            '5.3 Detail & daftar jadwal; jadwal perusahaan lain 404', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->web($hr, 'POST', '/hr/jadwal/' . $j->id . '/peserta', ['participants' => [$e3->id]]);
        [$k2] = $this->web($hr, 'DELETE', '/hr/jadwal/' . $j->id . '/peserta/' . $e2->id);
        $this->cek($k1 === 302 && $k2 === 302 && $j->participants()->pluck('user_id')->map(fn ($v) => (int) $v)->all() === [(int) $e3->id],
            '5.4 Tambah & hapus peserta', "{$k1}/{$k2}");
        [$k1] = $this->web($hr, 'PUT', '/hr/jadwal/' . $j->id, ['title' => 'Rapat W2 diubah', 'type' => 'meeting', 'user_id' => $e1->id,
            'start_datetime' => '2026-12-16T13:00', 'end_datetime' => '2026-12-16T14:00', 'location_name' => '', 'reminder_offsets' => [30]]);
        $j->refresh();
        [$k2] = $this->web($hr, 'POST', '/hr/jadwal/' . $j->id . '/status', ['status' => 'canceled']);
        $this->cek($k1 === 302 && $j->title === 'Rapat W2 diubah' && $j->start_datetime?->format('H:i') === '13:00' && $j->location === null && $j->reminder_offsets == [30]
            && $j->participants()->count() === 1 && $k2 === 302 && $j->fresh()->status === 'canceled',
            '5.5 Ubah jadwal (peserta tetap); dibatalkan', "{$k1}/{$k2}");
        [$k1] = $this->web($hrY, 'DELETE', '/hr/jadwal/' . $j->id);
        [$k2] = $this->web($hr, 'DELETE', '/hr/jadwal/' . $j->id);
        $this->cek($k1 === 404 && $k2 === 302 && ! Schedule::find($j->id) && Schedule::withTrashed()->find($j->id),
            '5.6 Hapus jadwal (arsip, bukan hapus permanen); HR perusahaan lain 404', "{$k1}/{$k2}");

        // ---------- 6. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 6. Akses & menu --</comment>');
        [$k1, , $l1] = $this->web($e1, 'GET', '/hr/karyawan');
        [$k2] = $this->web($e1, 'POST', '/hr/shift', ['name' => 'Iseng', 'start_time' => '08:00', 'end_time' => '16:00']);
        $label = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 302 && str_ends_with($l1, '/aplikasi') && $k2 === 302 && ! Shift::where('name', 'Iseng')->exists()
            && ! array_diff(['Data Karyawan', 'Shift & Grup', 'Jadwal', 'Hari Libur'], $label),
            '6.1 Karyawan tidak bisa membuka / mengubah data HR; menu HR menampilkan Data Karyawan, Shift & Grup, Jadwal, Hari Libur', "{$k1}/{$k2}");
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
            'name' => $nama, 'email' => 'uji-w2-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W2',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w2-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w2'),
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
