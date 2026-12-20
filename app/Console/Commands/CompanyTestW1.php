<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Leaves;
use App\Models\OvertimeRequest;
use App\Models\Permission;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Hr\HrAttendanceReport;
use App\Support\Web\Spreadsheet;
use App\Support\Web\TenantHome;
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
 * Tahap W1: uji web lembaga: arah login per peran, penjaga akses & langganan, dashboard HR,
 * absensi harian / rekap / riwayat karyawan, unduhan Excel & PDF, persetujuan izin / cuti / lembur lewat web.
 *
 *   php artisan company:test-w1        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestW1 extends Command
{
    protected $signature = 'company:test-w1';

    protected $description = 'Tahap W1: uji web dashboard lembaga & HR (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'permissions', 'leaves',
        'overtime_requests', 'company_holidays', 'app_notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> file sementara unduhan yang harus dihapus */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W1: web dashboard lembaga & HR ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['company.dashboard', 'hr.attendance.daily', 'hr.attendance.daily.export', 'hr.attendance.recap', 'hr.attendance.recap.export',
            'hr.attendance.recap.pdf', 'hr.attendance.employee', 'hr.attendance.employee.pdf', 'hr.permissions.index', 'hr.permissions.approve',
            'hr.leaves.reject', 'hr.overtimes.show', 'school.web.dashboard', 'pondok.web.dashboard', 'tenant.app-only'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web HR, sekolah, pondok, dan halaman "aplikasi HP" terdaftar', implode(', ', $hilang));
        $this->cek(! $hilang && trim(parse_url(route('company.dashboard'), PHP_URL_PATH), '/') === 'hr',
            'company.dashboard sekarang halaman /hr sungguhan (cadangan /hr/beranda dari H2 tidak dipakai lagi)');
        $this->cek(isset(app('router')->getMiddleware()['tenant.web']), 'Middleware tenant.web terdaftar');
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
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', $tz)); // Selasa

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W1 Bulanan', 'slug' => 'uji-w1-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W1', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 251,
        ]);
        $x = $this->lembaga('UJI W1 PT Web', 'company');
        $y = $this->lembaga('UJI W1 PT Lain', 'company');
        $s = $this->lembaga('UJI W1 Sekolah', 'school');
        $p = $this->lembaga('UJI W1 Pondok', 'pesantren');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $this->langganan($p, $plan);

        $su = $this->buatUser(null, 'superadmin', 'Superadmin Uji W1');
        $hr = $this->buatUser($x->id, 'hr', 'HR Web W1');
        $hrY = $this->buatUser($y->id, 'hr', 'HR Lain W1');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Web', ['position' => 'Operator', 'department' => 'Gudang']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Web');
        $e3 = $this->buatUser($x->id, 'employee', 'Citra Web');
        $e4 = $this->buatUser($x->id, 'employee', 'Dewi Web');
        $eY = $this->buatUser($y->id, 'employee', 'Eko PT Lain');
        $adm = $this->buatUser($s->id, 'admin', 'Admin Sekolah W1');
        $guru = $this->buatUser($s->id, 'guru', 'Guru W1');
        $wali = $this->buatUser($s->id, 'wali', 'Wali W1');
        $ust = $this->buatUser($p->id, 'ustadz', 'Ustadz W1');
        $santri = $this->buatUser($p->id, 'santri', 'Santri W1');

        // ---------- 1. Arah login ----------
        $this->line('<comment>-- 1. Arah login per peran --</comment>');
        $harap = [
            [$su, route('superadmin.dashboard')], [$hr, route('company.dashboard')], [$e1, route('tenant.app-only')],
            [$adm, route('school.web.dashboard')], [$guru, route('school.web.dashboard')], [$wali, route('tenant.app-only')],
            [$ust, route('pondok.web.dashboard')], [$santri, route('tenant.app-only')],
        ];
        $salah = [];
        foreach ($harap as [$u, $url]) {
            if (TenantHome::rumah($u) !== $url) {
                $salah[] = $u->role . '=' . TenantHome::rumah($u);
            }
        }
        $this->cek(! $salah, '1.1 Halaman awal: superadmin, HR, admin & guru sekolah, ustadz ke web; karyawan, wali, santri ke "aplikasi HP"', implode(', ', $salah));
        $hasil = [];
        foreach ([[$hr, '/hr'], [$e1, '/aplikasi'], [$adm, '/sekolah'], [$ust, '/pondok']] as [$u, $akhir]) {
            [$k, , $lok] = $this->web($u, 'GET', '/login');
            $hasil[] = $k === 302 && str_ends_with(rtrim($lok, '/'), $akhir) ? 'ok' : "{$u->role}:{$k}:{$lok}";
        }
        $this->cek($hasil === ['ok', 'ok', 'ok', 'ok'], '1.2 Membuka /login saat sudah masuk langsung diarahkan ke halaman awal (tidak lagi error / berputar)', implode(' ', $hasil));

        // ---------- 2. Penjaga akses ----------
        $this->newLine();
        $this->line('<comment>-- 2. Penjaga akses & langganan --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr');
        [$k2, , $l2] = $this->web($e1, 'GET', '/hr');
        [$k3, , $l3] = $this->web($adm, 'GET', '/hr/absensi');
        [$k4, , $l4] = $this->web($hr, 'GET', '/sekolah');
        $this->cek($k1 === 200 && str_contains($h1, 'UJI W1 PT Web') && str_contains($h1, 'Absensi Harian') && $k2 === 302 && str_ends_with($l2, '/aplikasi')
            && $k3 === 302 && str_ends_with($l3, '/sekolah') && $k4 === 302 && str_ends_with(rtrim($l4, '/'), '/hr'),
            '2.1 HR membuka /hr; karyawan & admin sekolah dialihkan dari /hr; HR dialihkan dari /sekolah', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1, $h1] = $this->web($e1, 'GET', '/aplikasi');
        [$k2, , $l2] = $this->web($hr, 'GET', '/aplikasi');
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok');
        [$k4, , $l4] = $this->web($santri, 'GET', '/pondok');
        $this->cek($k1 === 200 && str_contains($h1, 'aplikasi Absen Pintar di HP') && $k2 === 302 && $k3 === 200 && str_contains($h3, 'Dashboard Pondok')
            && $k4 === 302 && str_ends_with($l4, '/aplikasi'),
            '2.2 Halaman "gunakan aplikasi HP" untuk karyawan; ustadz membuka /pondok, santri dialihkan', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah');
        [$k2, $h2] = $this->web($guru, 'GET', '/sekolah');
        $this->cek($k1 === 402 && str_contains($h1, 'Akses dikunci') && $k2 === 402, '2.3 Sekolah tanpa langganan: web sekolah terkunci (402)', "{$k1}/{$k2}");
        $this->langganan($s, $plan);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah');
        [$k2] = $this->web($wali, 'GET', '/sekolah');
        $this->cek($k1 === 200 && str_contains($h1, 'Dashboard Sekolah') && $k2 === 302, '2.4 Setelah berlangganan admin sekolah masuk; wali murid tetap ke aplikasi HP', "{$k1}/{$k2}");

        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/izin');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $x->forceFill(['is_active' => false])->save();
        [$k2, $h2] = $this->web($hr, 'GET', '/hr');
        $x->forceFill(['is_active' => true])->save();
        [$k3] = $this->web($hr, 'GET', '/hr');
        $this->cek($k1 === 402 && str_contains($h1, 'Langganan berakhir') && $k2 === 403 && str_contains($h2, 'dinonaktifkan') && $k3 === 200,
            '2.5 Langganan habis -> halaman "langganan berakhir"; lembaga nonaktif -> ditolak; setelah aktif lagi terbuka', "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Absensi harian ----------
        $this->newLine();
        $this->line('<comment>-- 3. Absensi harian & dashboard --</comment>');
        $hariIni = now()->toDateString();
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => $hariIni, 'time_in' => '07:55:00', 'status' => 'on_time',
            'late_minutes' => 0, 'in_method' => 'qr', 'note' => 'Scan di Lobi uji']);
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $e2->id, 'date' => $hariIni, 'time_in' => '08:20:00', 'status' => 'late', 'late_minutes' => 20]);
        Attendance::forceCreate(['company_id' => $y->id, 'user_id' => $eY->id, 'date' => $hariIni, 'time_in' => '07:30:00', 'status' => 'on_time']);
        $izin3 = $this->izin($x, $e3, $hariIni, true);
        $hari = app(HrAttendanceReport::class)->hari($x->fresh(), Carbon::today());
        $kode = collect($hari['rows'])->mapWithKeys(fn ($r) => [$r['user']->name => $r['kode']])->all();
        $this->cek(($kode['Andi Web'] ?? '') === 'hadir' && ($kode['Budi Web'] ?? '') === 'terlambat' && ($kode['Citra Web'] ?? '') === 'izin'
            && ($kode['Dewi Web'] ?? '') === 'belum' && ! isset($kode['Eko PT Lain']) && ! isset($kode['HR Web W1'])
            && $hari['ringkas']['hadir'] === 2 && $hari['ringkas']['terlambat'] === 1 && $hari['ringkas']['izin'] === 1 && $hari['ringkas']['belum'] === 1,
            '3.1 Status hari ini: hadir, terlambat, izin, belum absen; hanya karyawan perusahaan sendiri (HR tidak dihitung)', json_encode($hari['ringkas']));
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/absensi');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/absensi?status=belum');
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/absensi?tanggal=2099-01-01&q=andi');
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Web') && str_contains($h1, 'Terlambat 20 mnt') && str_contains($h1, 'Scan kartu') && ! str_contains($h1, 'Eko PT Lain')
            && $k2 === 200 && str_contains($h2, 'Dewi Web') && ! str_contains($h2, 'Andi Web')
            && $k3 === 200 && str_contains($h3, 'Andi Web') && ! str_contains($h3, 'Budi Web') && str_contains($h3, 'value="' . $hariIni . '"'),
            '3.2 Halaman absensi harian: filter status & cari nama; tanggal masa depan kembali ke hari ini; data perusahaan lain tidak tampil', "{$k1}/{$k2}/{$k3}");
        [$k1, $h1] = $this->web($hr, 'GET', '/hr');
        $this->cek($k1 === 200 && str_contains($h1, 'Budi Web') && str_contains($h1, 'Dewi Web') && str_contains($h1, 'Menunggu persetujuan')
            && (Route::has('hr.payrolls.index') || ! str_contains($h1, 'Payroll')) && str_contains($h1, 'Kartu Nama'),
            '3.3 Dashboard HR: absen terbaru, belum absen, ringkas persetujuan; menu tahap berikutnya belum tampil');

        // ---------- 4. Rekap, riwayat, unduhan ----------
        $this->newLine();
        $this->line('<comment>-- 4. Rekap bulanan, riwayat karyawan, Excel & PDF --</comment>');
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => '2026-12-14', 'time_in' => '08:10:00', 'time_out' => '16:30:00',
            'status' => 'late', 'late_minutes' => 10, 'early_leave_minutes' => 30]);
        Leaves::forceCreate(['company_id' => $x->id, 'user_id' => $e4->id, 'type' => 'annual', 'start_date' => '2026-12-10', 'end_date' => '2026-12-11',
            'reason' => 'Uji cuti W1', 'status' => 'approved', 'approved_by' => $hr->id, 'approved_at' => now()]);
        OvertimeRequest::forceCreate(['company_id' => $x->id, 'user_id' => $e1->id, 'date' => '2026-12-14', 'start_time' => '17:00:00', 'end_time' => '19:00:00',
            'minutes' => 120, 'reason' => 'Uji lembur W1', 'status' => 'approved']);
        $rekap = app(HrAttendanceReport::class)->bulan($x->fresh(), 2026, 12);
        $r = collect($rekap['rows'])->keyBy(fn ($q) => $q['user']->name);
        $a = $r['Andi Web'] ?? [];
        $d = $r['Dewi Web'] ?? [];
        $hk = $rekap['hari_kerja'];
        $this->cek($hk >= 5 && ($a['hadir'] ?? 0) === 2 && ($a['terlambat'] ?? 0) === 1 && ($a['menit_telat'] ?? 0) === 10 && ($a['pulang_cepat'] ?? 0) === 1
            && ($a['menit_lembur'] ?? 0) === 120 && ($a['lewat_scan'] ?? 0) === 1 && ($a['tanpa_keterangan'] ?? -1) === $hk - 2
            && ($d['cuti'] ?? 0) === 2 && ($d['tanpa_keterangan'] ?? -1) === $hk - 3 && (($r['Citra Web'] ?? [])['izin'] ?? 0) === 1 && ! $r->has('Eko PT Lain'),
            '4.1 Rekap Desember: hadir, telat, pulang cepat, lembur disetujui, cuti 2 hari, izin, tanpa keterangan dihitung benar (hari ini belum dihitung)', "hk={$hk} " . json_encode(collect($a)->except('user')));
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/absensi/rekap?bulan=2026-12');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/absensi/rekap?bulan=ngawur');
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/absensi/karyawan/' . $e1->id . '?bulan=2026-12');
        [$k4] = $this->web($hr, 'GET', '/hr/absensi/karyawan/' . $eY->id);
        [$k5] = $this->web($hrY, 'GET', '/hr/absensi/karyawan/' . $e1->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Web') && $k2 === 200 && $k3 === 200 && str_contains($h3, '08:10') && str_contains($h3, 'Scan kartu')
            && $k4 === 404 && $k5 === 404,
            '4.2 Halaman rekap & riwayat per karyawan; bulan salah kembali ke bulan ini; karyawan perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        $res = $this->webRaw($hr, 'GET', '/hr/absensi/rekap/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains($isi, 'Andi Web') && str_contains($isi, 'Tanpa keterangan') && ! str_contains($isi, 'Eko PT Lain')
            && str_contains((string) $res->headers->get('Content-Disposition'), 'rekap-absensi-2026-12.'),
            '4.3 Unduh rekap Excel: berisi karyawan perusahaan sendiri saja', (string) $res->getStatusCode());
        $res = $this->webRaw($hr, 'GET', '/hr/absensi/unduh?tanggal=' . $hariIni);
        $isi = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains($isi, 'Budi Web') && str_contains($isi, 'Belum absen'), '4.4 Unduh absensi harian Excel', (string) $res->getStatusCode());
        $xlsx = Spreadsheet::xlsx('Uji', ['Nama', 'Angka'], [['A & <B>', 5]]);
        $zip = new ZipArchive();
        $okXlsx = $xlsx && $zip->open($xlsx) === true && str_contains((string) $zip->getFromName('xl/worksheets/sheet1.xml'), 'A &amp; &lt;B&gt;')
            && str_contains((string) $zip->getFromName('xl/worksheets/sheet1.xml'), '<v>5</v>');
        if ($xlsx) {
            $zip->close();
            $this->sementara[] = $xlsx;
        }
        $this->cek(! class_exists(ZipArchive::class) || $okXlsx, '4.5 File .xlsx sah: teks aman (&, <, >), angka tetap angka');

        $res = $this->webRaw($hr, 'GET', '/hr/absensi/rekap/pdf?bulan=2026-12');
        $res2 = $this->webRaw($hr, 'GET', '/hr/absensi/karyawan/' . $e1->id . '/pdf?bulan=2026-12');
        $pdf1 = $this->isiUnduhan($res);
        $pdf2 = $this->isiUnduhan($res2);
        $this->cek($res->getStatusCode() === 200 && str_starts_with($pdf1, '%PDF') && $res2->getStatusCode() === 200 && str_starts_with($pdf2, '%PDF'),
            '4.6 PDF rekap & PDF per karyawan dibuat oleh pembuat PDF yang sama dengan aplikasi HP', $res->getStatusCode() . '/' . $res2->getStatusCode());

        // ---------- 5. Persetujuan ----------
        $this->newLine();
        $this->line('<comment>-- 5. Persetujuan izin, cuti, lembur --</comment>');
        $iz = $this->izin($x, $e2, '2026-12-17', null);
        $izTolak = $this->izin($x, $e4, '2026-12-18', null);
        $izY = $this->izin($y, $eY, '2026-12-17', null);
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/izin?status=pending');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/izin/' . $iz->id);
        [$k3] = $this->web($hr, 'GET', '/hr/izin/' . $izY->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Budi Web') && str_contains($h1, 'Dewi Web') && ! str_contains($h1, 'Eko PT Lain') && ! str_contains($h1, 'Citra Web')
            && $k2 === 200 && str_contains($h2, 'Setujui') && str_contains($h2, 'Alasan penolakan') && $k3 === 404,
            '5.1 Daftar izin menunggu & detail; izin perusahaan lain 404', "{$k1}/{$k2}/{$k3}");
        [$k1, , $l1] = $this->web($hr, 'POST', '/hr/izin/' . $iz->id . '/setujui', ['catatan' => 'Oke dari web']);
        $iz->refresh();
        [$k2] = $this->web($hr, 'POST', '/hr/izin/' . $izTolak->id . '/tolak', ['catatan' => '']);
        $masih = $izTolak->fresh()->is_approved === null;
        [$k3] = $this->web($hr, 'POST', '/hr/izin/' . $izTolak->id . '/tolak', ['catatan' => 'Bentrok jadwal']);
        $izTolak->refresh();
        [$k4] = $this->web($hr, 'POST', '/hr/izin/' . $izY->id . '/setujui');
        [$k5, , $l5] = $this->web($hr, 'POST', '/hr/izin/' . $iz->id . '/tolak', ['catatan' => 'Ubah pikiran']);
        $this->cek($k1 === 302 && str_ends_with($l1, '/hr/izin/' . $iz->id) && $iz->is_approved === true && (int) $iz->approved_by === (int) $hr->id
            && $iz->approval_note === 'Oke dari web' && $k2 === 302 && $masih && $k3 === 302 && $izTolak->is_approved === false
            && $izTolak->approval_note === 'Bentrok jadwal' && $k4 === 404 && $izY->fresh()->is_approved === null && $k5 === 302 && $iz->fresh()->is_approved === true,
            '5.2 Izin disetujui dengan catatan; tolak tanpa alasan ditolak; tolak dengan alasan; izin perusahaan lain & yang sudah diputuskan tidak berubah',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        $cuti = Leaves::forceCreate(['company_id' => $x->id, 'user_id' => $e3->id, 'type' => 'sick', 'start_date' => '2026-12-21', 'end_date' => '2026-12-22',
            'reason' => 'Uji cuti sakit W1', 'status' => 'pending']);
        $lembur = OvertimeRequest::forceCreate(['company_id' => $x->id, 'user_id' => $e2->id, 'date' => '2026-12-15', 'start_time' => '17:00:00', 'end_time' => '18:30:00',
            'minutes' => 90, 'reason' => 'Uji lembur pending W1', 'status' => 'pending']);
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/cuti');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/cuti/' . $cuti->id);
        [$k3, $h3] = $this->web($hr, 'GET', '/hr/lembur/' . $lembur->id);
        [$k4] = $this->web($hrY, 'GET', '/hr/lembur/' . $lembur->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Citra Web') && $k2 === 200 && str_contains($h2, 'Uji cuti sakit W1') && $k3 === 200 && str_contains($h3, 'Uji lembur pending W1')
            && $k4 === 404, '5.3 Daftar & detail cuti dan lembur; HR perusahaan lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");
        [$k1] = $this->web($hr, 'POST', '/hr/cuti/' . $cuti->id . '/setujui', ['catatan' => 'Semoga lekas sembuh']);
        [$k2] = $this->web($hr, 'POST', '/hr/lembur/' . $lembur->id . '/tolak', ['catatan' => 'Tidak ada perintah lembur']);
        $cuti->refresh();
        $lembur->refresh();
        $this->cek($k1 === 302 && $cuti->status === 'approved' && $cuti->approval_note === 'Semoga lekas sembuh' && (int) $cuti->approved_by === (int) $hr->id
            && $k2 === 302 && $lembur->status === 'rejected' && $lembur->approval_note === 'Tidak ada perintah lembur',
            '5.4 Cuti disetujui & lembur ditolak lewat web (catatan tersimpan, tercatat siapa yang memutuskan)', "{$k1}/{$k2}");
        [$k1] = $this->web($e2, 'POST', '/hr/izin/' . $izTolak->id . '/setujui');
        $this->cek($k1 === 302 && $izTolak->fresh()->is_approved === false, '5.5 Karyawan tidak bisa memakai tombol persetujuan web', (string) $k1);

        // ---------- 6. Menu ----------
        $this->newLine();
        $this->line('<comment>-- 6. Menu samping --</comment>');
        $mHr = TenantMenu::untuk($hr->fresh());
        $label = collect($mHr)->flatten(1)->pluck('label')->all();
        $badge = collect($mHr['Persetujuan'] ?? [])->pluck('badge', 'label')->all();
        $this->cek(in_array('Rekap Bulanan', $label, true) && in_array('Absen Scan Kartu', $label, true) && (Route::has('hr.payrolls.index') || ! in_array('Payroll', $label, true))
            && ($badge['Izin'] ?? -1) === 0 && ($badge['Cuti'] ?? -1) === 0 && ($badge['Lembur'] ?? -1) === 0
            && TenantMenu::untuk($e1) === [] && (Route::has('school.web.students.index') || array_keys(TenantMenu::untuk($adm)) === ['Utama']),
            '6.1 Menu HR lengkap untuk W1 dengan angka menunggu; menu yang belum dibuat tersembunyi; karyawan tanpa menu', json_encode($badge));
    }

    private function izin(Company $c, User $u, string $tgl, ?bool $setuju): Permission
    {
        $p = new Permission();
        $p->forceFill(['company_id' => $c->id, 'user_id' => $u->id, 'type' => 'tidak_masuk', 'date_permission' => $tgl, 'end_date' => $tgl,
            'reason' => 'Uji izin W1 ' . $u->name, 'is_approved' => $setuju])->save();

        return $p->fresh();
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
            'name' => $nama, 'email' => 'uji-w1-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W1',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w1-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w1'),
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
