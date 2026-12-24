<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\DailyReport;
use App\Models\Leaves;
use App\Models\MonthlyReport;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Web\KaryawanMenu;
use App\Support\Web\TenantMenu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap C8: web karyawan perusahaan — izin, cuti, lembur, laporan harian & bulanan (lewat API karyawan yang sama dengan aplikasi HP).
 *
 *   php artisan company:test-c8        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; lampiran uji dihapus di akhir.
 */
class CompanyTestC8 extends Command
{
    protected $signature = 'company:test-c8';

    protected $description = 'Tahap C8: uji web karyawan izin, cuti, lembur, laporan harian & bulanan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'permissions', 'leaves', 'overtime_requests', 'daily_reports', 'monthly_reports', 'attendances',
        'app_notifications', 'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['karyawan.izin', 'karyawan.izin.store', 'karyawan.izin.cancel', 'karyawan.cuti', 'karyawan.cuti.store', 'karyawan.cuti.cancel',
        'karyawan.lembur', 'karyawan.lembur.store', 'karyawan.lembur.cancel', 'karyawan.harian', 'karyawan.harian.export', 'karyawan.harian.store',
        'karyawan.harian.update', 'karyawan.bulanan', 'karyawan.bulanan.export', 'karyawan.bulanan.create', 'karyawan.bulanan.store',
        'karyawan.bulanan.edit', 'karyawan.bulanan.update', 'karyawan.bulanan.destroy'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> */
    private array $berkas = [];

    /** @var array<int, int> */
    private array $uid = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C8: web karyawan izin, cuti, lembur, laporan harian & bulanan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; lampiran uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route C8 (' . count(self::ROUTE) . ') ada', implode(', ', $hilang));
        $jaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:company,employee', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Semua halaman C8 memakai penjaga tenant.web:company,employee (langganan & peran)', implode(', ', $jaga));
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
            $this->catatBerkas();
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_unique(array_filter($this->berkas)) as $f) {
                if (File::exists(public_path($f))) {
                    File::delete(public_path($f));
                }
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_filter(array_unique($this->berkas), fn ($f) => $f && File::exists(public_path($f)));
        $this->cek(! $sisa, 'Lampiran uji sudah dihapus dari public/image', implode(', ', $sisa));

        return $this->ringkasan();
    }

    /** Catat semua lampiran milik pengguna uji (supaya bisa dihapus sesudah rollback). */
    private function catatBerkas(): void
    {
        if (! $this->uid) {
            return;
        }
        foreach ([[Permission::class, 'image'], [Leaves::class, 'attachment'], [OvertimeRequest::class, 'evidence_image'], [DailyReport::class, 'attachment'], [MonthlyReport::class, 'attachment']] as [$m, $k]) {
            foreach ($m::whereIn('user_id', $this->uid)->pluck($k)->filter()->all() as $p) {
                $this->berkas[] = (string) $p;
            }
        }
    }

    private function galat(): string
    {
        return (string) app('session.store')->get('error');
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:15', config('app.timezone'))); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C8 Bulanan', 'slug' => 'uji-c8-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C8', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $pt = $this->lembaga('UJI C8 PT Web', 'company');
        CompanySubscription::create(['company_id' => $pt->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        $hr = $this->buatUser($pt->id, 'hr', 'HR C8');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C8');
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C8');
        $this->uid = [(int) $andi->id, (int) $budi->id];

        // ---------- 1. Izin ----------
        $this->line('<comment>-- 1. Izin --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/izin');
        [$k2, , $l2] = $this->web($andi, 'POST', '/karyawan/izin', ['type' => 'tidak_masuk', 'date_permission' => '2026-12-22', 'end_date' => '2026-12-23', 'start_time' => '10:00', 'reason' => 'Acara keluarga C8'], ['image' => $this->gambar('surat.png')]);
        $iz = Permission::where('user_id', $andi->id)->where('type', 'tidak_masuk')->first();
        $this->catatBerkas();
        [$k3] = $this->web($andi, 'POST', '/karyawan/izin', ['type' => 'tidak_masuk', 'date_permission' => '2026-12-22', 'reason' => 'Dobel izin C8']);
        $g3 = $this->galat();
        [$k4] = $this->web($andi, 'POST', '/karyawan/izin', ['type' => 'keluar_kantor', 'date_permission' => '2026-12-21', 'end_time' => '11:00', 'reason' => 'Ke bank C8']);
        $g4 = $this->kunciGalat();
        [$k5] = $this->web($andi, 'POST', '/karyawan/izin', ['type' => 'datang_terlambat', 'date_permission' => '2026-12-24', 'end_date' => '2026-12-26', 'end_time' => '09:30', 'reason' => 'Antar anak C8']);
        $tl = Permission::where('user_id', $andi->id)->where('type', 'datang_terlambat')->first();
        [$k6, $h6] = $this->web($andi, 'GET', '/karyawan/izin?status=pending');
        $this->cek($k1 === 200 && str_contains($h1, 'Ajukan izin') && str_contains($h1, 'Izin keluar kantor') && $k2 === 302 && str_ends_with($l2, '/karyawan/izin')
            && $iz && $iz->is_approved === null && $iz->end_date?->toDateString() === '2026-12-23' && $iz->start_time === null && $iz->image && File::exists(public_path($iz->image))
            && $k3 === 302 && str_contains($g3, 'sudah punya izin') && $k4 === 302 && in_array('start_time', $g4, true) && $k5 === 302 && $tl && $tl->end_date === null
            && substr((string) $tl->end_time, 0, 5) === '09:30' && Permission::where('user_id', $andi->id)->count() === 2
            && $k6 === 200 && str_contains($h6, 'Acara keluarga C8') && str_contains($h6, 'Menunggu HR'),
            '1.1 Ajukan izin dengan lampiran (field yang tidak sesuai jenis dibuang), izin ganda & jam wajib ditolak, daftar & saring status', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$g3} " . implode(',', $g4) . " {$this->galatTerakhir}");
        [$k1] = $this->web($budi, 'POST', '/karyawan/izin/' . $iz->id . '/batal');
        $iz->update(['is_approved' => true, 'approved_by' => $hr->id, 'approved_at' => now()]);
        [$k2] = $this->web($andi, 'POST', '/karyawan/izin/' . $iz->id . '/batal');
        $g2 = $this->galat();
        [$k3] = $this->web($andi, 'POST', '/karyawan/izin/' . $tl->id . '/batal');
        $this->cek($k1 === 404 && $k2 === 302 && str_contains($g2, 'sudah disetujui') && Permission::whereKey($iz->id)->exists() && ! Permission::whereKey($tl->id)->exists(),
            '1.2 Batal izin: milik orang lain 404, sudah disetujui HR ditolak, yang masih menunggu terhapus', "{$k1}/{$k2}/{$k3} {$g2}");

        // ---------- 2. Cuti ----------
        $this->line('<comment>-- 2. Cuti --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/cuti');
        [$k2] = $this->web($andi, 'POST', '/karyawan/cuti', ['type' => 'annual', 'start_date' => '2026-12-28', 'end_date' => '2026-12-30', 'reason' => 'Liburan akhir tahun C8'], ['attachment' => $this->gambar('tiket.png')]);
        $ct = Leaves::where('user_id', $andi->id)->first();
        $this->catatBerkas();
        [$k3] = $this->web($andi, 'POST', '/karyawan/cuti', ['type' => 'annual', 'start_date' => '2026-12-29', 'end_date' => '2026-12-31', 'reason' => 'Bentrok C8']);
        $g3 = $this->galat();
        [$k4] = $this->web($andi, 'POST', '/karyawan/cuti', ['type' => 'sick', 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'reason' => 'Terlalu lama C8']);
        $g4 = $this->kunciGalat();
        [$k5, $h5] = $this->web($andi, 'GET', '/karyawan/cuti');
        [$k6] = $this->web($andi, 'POST', '/karyawan/cuti/' . $ct->id . '/batal');
        $this->cek($k1 === 200 && str_contains($h1, 'Ajukan cuti') && str_contains($h1, 'Cuti tahunan') && $k2 === 302 && $ct && $ct->status === 'pending' && $ct->attachment && File::exists(public_path($ct->attachment))
            && $k3 === 302 && str_contains($g3, 'bentrok') && $k4 === 302 && in_array('start_date', $g4, true) && Leaves::where('user_id', $andi->id)->count() === 1
            && $k5 === 200 && str_contains($h5, 'Liburan akhir tahun C8') && $k6 === 302 && $ct->fresh()->status === 'canceled',
            '2.1 Ajukan cuti + lampiran; tanggal bentrok & lebih dari 30 hari ke belakang ditolak; daftar; batal jadi "dibatalkan"', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$g3} " . implode(',', $g4) . " {$this->galatTerakhir}");

        // ---------- 3. Lembur ----------
        $this->line('<comment>-- 3. Lembur --</comment>');
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/lembur');
        [$k2] = $this->web($andi, 'POST', '/karyawan/lembur', ['date' => '2026-12-21', 'start_time' => '17:00', 'end_time' => '19:30', 'reason' => 'Stok opname akhir tahun C8'], ['evidence_image' => $this->gambar('bukti.png')]);
        $lb = OvertimeRequest::where('user_id', $andi->id)->whereDate('date', '2026-12-21')->first();
        $this->catatBerkas();
        [$k3] = $this->web($andi, 'POST', '/karyawan/lembur', ['date' => '2026-12-21', 'start_time' => '20:00', 'end_time' => '21:00', 'reason' => 'Dobel C8']);
        $g3 = $this->galat();
        [$k4] = $this->web($andi, 'POST', '/karyawan/lembur', ['date' => '2026-12-22', 'start_time' => '22:00', 'end_time' => '01:00', 'reason' => 'Lembur malam C8']);
        $mlm = OvertimeRequest::where('user_id', $andi->id)->whereDate('date', '2026-12-22')->first();
        [$k5] = $this->web($andi, 'POST', '/karyawan/lembur', ['date' => '2026-12-23', 'start_time' => '17:00', 'end_time' => '17:10', 'reason' => 'Terlalu singkat C8']);
        $g5 = $this->galat();
        [$k6, $h6] = $this->web($andi, 'GET', '/karyawan/lembur');
        [$k7] = $this->web($andi, 'POST', '/karyawan/lembur/' . $lb->id . '/batal');
        $this->cek($k1 === 200 && str_contains($h1, 'Ajukan lembur') && $k2 === 302 && $lb && (int) $lb->minutes === 150 && $lb->status === 'pending' && $lb->evidence_image && File::exists(public_path($lb->evidence_image))
            && $k3 === 302 && str_contains($g3, 'sudah punya pengajuan lembur') && $k4 === 302 && $mlm && (int) $mlm->minutes === 180 && $k5 === 302 && str_contains($g5, '15 menit')
            && $k6 === 200 && str_contains($h6, '2 jam 30 menit') && str_contains($h6, '+1 hari') && $k7 === 302 && $lb->fresh()->status === 'canceled',
            '3.1 Ajukan lembur + foto bukti (durasi dihitung API), satu per tanggal, lewat tengah malam, durasi < 15 menit ditolak, batal', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} {$g3} {$g5} {$this->galatTerakhir}");

        // ---------- 4. Laporan harian ----------
        $this->line('<comment>-- 4. Laporan harian --</comment>');
        DailyReport::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'date' => '2026-12-20', 'target' => 'Target kemarin C8']);
        $lama = DailyReport::create(['company_id' => $pt->id, 'user_id' => $andi->id, 'date' => '2026-12-17', 'target' => 'Target lama C8']);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/laporan-harian');
        [$k2] = $this->web($andi, 'POST', '/karyawan/laporan-harian', ['target' => 'Menyelesaikan rekap stok C8'], ['attachment' => $this->gambar('foto.png')]);
        $dr = DailyReport::where('user_id', $andi->id)->whereDate('date', '2026-12-21')->first();
        $this->catatBerkas();
        [$k3] = $this->web($andi, 'POST', '/karyawan/laporan-harian', ['target' => 'Target kedua C8']);
        $g3 = $this->galat();
        [$k4] = $this->web($andi, 'POST', '/karyawan/laporan-harian/' . $dr->id, ['mode' => 'target', 'target' => 'Menyelesaikan rekap stok gudang C8']);
        [$k5] = $this->web($andi, 'POST', '/karyawan/laporan-harian/' . $dr->id, ['mode' => 'sore', 'achievement' => 'Rekap baru separuh C8', 'is_achieved' => '0']);
        $g5 = $this->galat();
        Carbon::setTestNow(Carbon::parse('2026-12-21 16:45', config('app.timezone')));
        [$k6] = $this->web($andi, 'POST', '/karyawan/laporan-harian/' . $dr->id, ['mode' => 'sore', 'achievement' => 'Rekap baru separuh C8', 'is_achieved' => '0', 'reason_not_achieved' => 'Server gudang mati C8']);
        [$k7] = $this->web($andi, 'POST', '/karyawan/laporan-harian/' . $dr->id, ['mode' => 'target', 'target' => 'Ganti target sesudah sore C8']);
        $g7 = $this->galat();
        [$k8] = $this->web($andi, 'POST', '/karyawan/laporan-harian/' . $lama->id, ['mode' => 'sore', 'achievement' => 'Telat sekali C8', 'is_achieved' => '1']);
        $g8 = $this->galat();
        [$k9, $h9] = $this->web($andi, 'GET', '/karyawan/laporan-harian?bulan=2026-12');
        [$k10, , , , $t10] = $this->web($andi, 'GET', '/karyawan/laporan-harian/unduh?bulan=2026-12');
        $dr = $dr->fresh();
        $this->cek($k1 === 200 && str_contains($h1, 'Simpan target') && str_contains($h1, 'Target kemarin C8') && $k2 === 302 && $dr && $dr->attachment && File::exists(public_path($dr->attachment))
            && $k3 === 302 && str_contains($g3, 'sudah mengisi target') && $k4 === 302 && $k5 === 302 && str_contains($g5, 'Alasan wajib') && $k6 === 302
            && $dr->target === 'Menyelesaikan rekap stok gudang C8' && $dr->achievement === 'Rekap baru separuh C8' && $dr->is_achieved === false && $dr->reason_not_achieved === 'Server gudang mati C8'
            && $k7 === 302 && str_contains($g7, 'tidak bisa diubah') && $k8 === 302 && str_contains($g8, 'sudah tidak bisa diubah') && $lama->fresh()->achievement === null
            && $k9 === 200 && str_contains($h9, 'Target tidak tercapai') && str_contains($h9, 'Server gudang mati C8') && $k10 === 200 && str_contains($t10, 'pdf'),
            '4.1 Laporan harian: target pagi + lampiran, edit target, pencapaian sore (alasan wajib bila tidak tercapai), kunci sesudah sore & lewat batas, laporan kemarin, PDF',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}/{$k8}/{$k9}/{$k10} {$g3} | {$g5} | {$g7} | {$g8} {$this->galatTerakhir}");

        // ---------- 5. Laporan bulanan ----------
        $this->line('<comment>-- 5. Laporan bulanan --</comment>');
        $isiLap = ['target' => 'Target Desember C8', 'achievement' => 'Pencapaian Desember C8', 'problem' => 'Masalah C8', 'solution' => 'Solusi C8'];
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/laporan-bulanan');
        [$k2, $h2] = $this->web($andi, 'GET', '/karyawan/laporan-bulanan/baru?bulan=2026-12');
        [$k3] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan', $isiLap + ['bulan' => '2027-01', 'submit' => '0']);
        $g3 = $this->galat();
        [$k4, , $l4] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan', $isiLap + ['bulan' => '2026-12', 'submit' => '0'], ['attachment' => $this->gambar('lampiran.png')]);
        $mr = MonthlyReport::where('user_id', $andi->id)->where('year', 2026)->where('month', 12)->first();
        $this->catatBerkas();
        [$k5] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan', $isiLap + ['bulan' => '2026-12', 'submit' => '0']);
        $g5 = $this->galat();
        [$k6] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan/' . $mr->id, ['solution' => 'Solusi baru C8', 'submit' => '1']);
        [$k7, $h7] = $this->web($andi, 'GET', '/karyawan/laporan-bulanan/' . $mr->id);
        [$k8] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan/' . $mr->id, ['solution' => 'Ubah sesudah kirim C8']);
        $g8 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'Desember 2026') && $k2 === 200 && str_contains($h2, 'value="2026-12"') && $k3 === 302 && str_contains($g3, 'belum berjalan')
            && $k4 === 302 && $mr && str_ends_with($l4, '/karyawan/laporan-bulanan/' . $mr->id) && $mr->status === 'draft' && $mr->attachment && File::exists(public_path($mr->attachment))
            && $k5 === 302 && str_contains($g5, 'sudah ada') && $k6 === 302 && $mr->fresh()->status === 'submitted' && $mr->fresh()->solution === 'Solusi baru C8'
            && $k7 === 200 && str_contains($h7, 'Menunggu review HR') && ! str_contains($h7, 'Simpan draft') && $k8 === 302 && str_contains($g8, 'tidak bisa diedit'),
            '5.1 Laporan bulanan: bulan depan ditolak, draft + lampiran, dobel bulan ditolak, kirim ke HR, sesudah dikirim tidak bisa diedit',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}/{$k8} {$g3} | {$g5} | {$g8} {$this->galatTerakhir}");
        $mr->update(['status' => 'rejected', 'approval_note' => 'Kurang detail C8', 'approved_by' => $hr->id, 'approved_at' => now()]);
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan/laporan-bulanan/' . $mr->id);
        [$k2] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan/' . $mr->id, ['achievement' => 'Pencapaian rinci C8', 'submit' => '0']);
        $s2 = $mr->fresh()->status;
        [$k3] = $this->web($andi, 'POST', '/karyawan/laporan-bulanan', $isiLap + ['bulan' => '2026-11', 'submit' => '0']);
        $nov = MonthlyReport::where('user_id', $andi->id)->where('month', 11)->first();
        [$k4] = $this->web($budi, 'GET', '/karyawan/laporan-bulanan/' . $nov->id);
        [$k5] = $this->web($andi, 'DELETE', '/karyawan/laporan-bulanan/' . $nov->id);
        [$k6, , , , $t6] = $this->web($andi, 'GET', '/karyawan/laporan-bulanan/unduh?tahun=2026');
        $this->cek($k1 === 200 && str_contains($h1, 'Kurang detail C8') && str_contains($h1, 'Simpan draft') && $k2 === 302 && $s2 === 'draft' && $k3 === 302 && $nov
            && $k4 === 404 && $k5 === 302 && ! MonthlyReport::whereKey($nov->id)->exists() && $k6 === 200 && str_contains($t6, 'pdf'),
            '5.2 Ditolak HR: catatan tampil & bisa diperbaiki (kembali draft); laporan orang lain 404; hapus draft; PDF', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$s2} {$this->galatTerakhir}");

        // ---------- 6. Menu & akses ----------
        $this->line('<comment>-- 6. Menu & akses --</comment>');
        $menu = collect(KaryawanMenu::untuk($andi->fresh()))->flatten(1)->pluck('label')->all();
        [$k1, $h1] = $this->web($andi, 'GET', '/karyawan');
        [$k2] = $this->web($hr, 'GET', '/karyawan/izin');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k3] = $this->web($andi, 'GET', '/karyawan/laporan-harian');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek(! array_diff(['Izin', 'Cuti', 'Lembur', 'Laporan Harian', 'Laporan Bulanan', 'Riwayat Absen'], $menu) && TenantMenu::untuk($andi->fresh()) === []
            && $k1 === 200 && str_contains($h1, 'Pengajuan & laporan') && str_contains($h1, route('karyawan.harian')) && $k2 === 302 && $k3 === 402,
            '6.1 Menu karyawan: Izin / Cuti / Lembur / Laporan Harian / Bulanan; pintasan di beranda; HR dialihkan; langganan habis 402', "{$k1}/{$k2}/{$k3} " . implode(',', $menu));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c8');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c8');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c8-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C8',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c8-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c8'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.8', 'HTTP_REFERER' => url('/karyawan')]));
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
