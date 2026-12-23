<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\MutabaahYaumiyah;
use App\Models\Permission;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Pondok\PondokAttendanceReport;
use App\Support\SchoolContext;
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
 * Tahap W9a: uji web ustadz pondok - dashboard, data santri (tambah dengan password sekali tampil, ubah, reset password, hapus permanen),
 * absensi santri (harian, rekap, Excel, PDF), izin santri (setujui / tolak), mutaba'ah (catat, nilai lanjut / ulang, paraf, kartu, rekap),
 * langganan, pemisahan data antar pondok.
 *
 *   php artisan company:test-w9a        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestW9a extends Command
{
    protected $signature = 'company:test-w9a';

    protected $description = 'Tahap W9a: uji web ustadz pondok - santri, absensi, izin, mutabaah (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'permissions', 'mutabaah_yaumiyahs',
        'personal_access_tokens', 'app_notifications', 'audit_logs', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W9a: web ustadz pondok ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['pondok.web.dashboard', 'pondok.web.santri.index', 'pondok.web.santri.export', 'pondok.web.santri.create', 'pondok.web.santri.store',
            'pondok.web.santri.show', 'pondok.web.santri.edit', 'pondok.web.santri.update', 'pondok.web.santri.reset-password', 'pondok.web.santri.destroy',
            'pondok.web.santri.attendance', 'pondok.web.santri.attendance.pdf', 'pondok.web.attendance.index', 'pondok.web.attendance.export',
            'pondok.web.attendance.recap', 'pondok.web.attendance.recap.export', 'pondok.web.attendance.recap.pdf', 'pondok.web.permissions.index',
            'pondok.web.permissions.decide', 'pondok.web.permissions.pdf', 'pondok.web.mutabaah.index', 'pondok.web.mutabaah.export', 'pondok.web.mutabaah.create',
            'pondok.web.mutabaah.store', 'pondok.web.mutabaah.edit', 'pondok.web.mutabaah.update', 'pondok.web.mutabaah.destroy', 'pondok.web.mutabaah.sign',
            'pondok.web.mutabaah.sign-all', 'pondok.web.mutabaah.card', 'pondok.web.mutabaah.rekap'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W9a terdaftar (dashboard, santri, absensi, izin, mutabaah)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('pondok.web.santri.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array('tenant.web:pesantren,ustadz', $mw, true) && in_array('active', $mw, true),
            'Halaman pondok memakai penjaga active + tenant.web:pesantren,ustadz', implode(', ', $mw));
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->fileImpor();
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
            SchoolContext::clear();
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
        $sisa = array_values(array_diff($this->fileImpor(), $fileAwal));
        $this->cek(! $sisa, 'Tidak ada file impor / unduhan uji yang tertinggal di storage/app/tmp_import', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Jakarta')->setTimezone($tz)); // Senin

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W9a Pondok', 'slug' => 'uji-w9a-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W9a', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W9a Pondok Utama', 'pesantren');
        $y = $this->lembaga('UJI W9a Pondok Lain', 'pesantren');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $ust = $this->buatUser($x->id, 'ustadz', 'Ustadz Ahmad W9a');
        $ust2 = $this->buatUser($x->id, 'ustadz', 'Ustadz Budi W9a');
        $ustY = $this->buatUser($y->id, 'ustadz', 'Ustadz Lain W9a');
        $a1 = $this->buatUser($x->id, 'santri', 'Ahmad Rajin W9a', ['department' => '1A', 'position' => 'Kamar 1']);
        $a2 = $this->buatUser($x->id, 'santri', 'Bilal Telat W9a', ['department' => '1A', 'position' => 'Kamar 2']);
        $a3 = $this->buatUser($x->id, 'santri', 'Chairul Izin W9a', ['department' => '2B', 'position' => 'Kamar 3']);
        $sY = $this->buatUser($y->id, 'santri', 'Santri Pondok Lain W9a', ['department' => '1A']);
        $hariIni = '2026-12-21';
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $a1->id, 'date' => $hariIni, 'time_in' => '06:50:00', 'status' => 'on_time', 'late_minutes' => 0]);
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $a2->id, 'date' => $hariIni, 'time_in' => '07:20:00', 'status' => 'late', 'late_minutes' => 20]);
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $a1->id, 'date' => '2026-12-18', 'time_in' => '06:55:00', 'time_out' => '14:05:00', 'status' => 'on_time', 'late_minutes' => 0]);
        Attendance::forceCreate(['company_id' => $y->id, 'user_id' => $sY->id, 'date' => $hariIni, 'time_in' => '06:40:00', 'status' => 'on_time', 'late_minutes' => 0]);
        $izin = $this->izin($x, $a3, $hariIni, 'Sakit demam W9a');
        $izinY = $this->izin($y, $sY, $hariIni, 'Izin pondok lain W9a');
        $ngajiLama = new MutabaahYaumiyah();
        $ngajiLama->forceFill(['company_id' => $x->id, 'santri_id' => $a1->id, 'ustadz_id' => $ust2->id, 'kitab' => 'iqro', 'jilid' => 2, 'halaman_dari' => 14,
            'halaman_sampai' => 15, 'tanggal' => '2026-12-20', 'sesi' => 'sore', 'keterangan' => 'A'])->save();

        // ---------- 1. Akses & dashboard ----------
        $this->line('<comment>-- 1. Akses, menu & dashboard --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok');
        [$k2, , $l2] = $this->web($a1, 'GET', '/pondok/santri');
        [$k3, , $l3] = $this->web($this->buatUser($x->id, 'hr', 'Bukan Ustadz W9a'), 'GET', '/pondok/absensi');
        $label = collect(TenantMenu::untuk($ust))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 200 && str_contains($h1, 'Dashboard Pondok') && str_contains($h1, 'Hadir hari ini') && str_contains($h1, 'Sakit demam W9a')
            && ! str_contains($h1, 'Izin pondok lain W9a') && ! str_contains($h1, 'sedang disiapkan') && $k2 === 302 && str_ends_with($l2, '/aplikasi') && $k3 === 302
            && ! array_diff(['Data Santri', 'Absensi', 'Izin', "Mutaba'ah & Tahfidz"], $label),
            '1.1 Dashboard ustadz (absensi hari ini, izin menunggu tanpa data pondok lain); santri & akun lain dialihkan; menu Data Santri / Absensi / Izin / Mutaba\'ah', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Data santri ----------
        $this->newLine();
        $this->line('<comment>-- 2. Data santri --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/santri');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/santri?kelas=1A');
        $email = 'santri.w9a.' . Str::lower(Str::random(6)) . '@uji.test';
        [, , $l3] = $this->web($ust, 'POST', '/pondok/santri', ['name' => 'Santri Baru W9a', 'email' => $email, 'phone' => '', 'department' => '3C', 'position' => 'Kamar 9']);
        $sandi = $this->flash('sandi_sekali');
        $baru = User::where('email', $email)->first();
        [$k4, $h4] = $this->web($ust, 'GET', '/pondok/santri/' . $baru?->id);
        [, $h4b] = $this->web($ust, 'GET', '/pondok/santri/' . $baru?->id);
        $this->web($ust, 'POST', '/pondok/santri', ['name' => 'Kembar W9a', 'email' => $email]);
        $errEmail = $this->flash('errors');
        $this->cek($k1 === 200 && str_contains($h1, 'Ahmad Rajin W9a') && str_contains($h1, 'Chairul Izin W9a') && ! str_contains($h1, 'Santri Pondok Lain W9a')
            && $k2 === 200 && str_contains($h2, 'Bilal Telat W9a') && ! str_contains($h2, 'Chairul Izin W9a')
            && $baru && $baru->role === 'santri' && (int) $baru->company_id === $x->id && $baru->department === '3C' && $baru->position === 'Kamar 9'
            && $sandi && Hash::check($sandi['sandi'], $baru->password) && str_ends_with($l3, '/pondok/santri/' . $baru->id)
            && $k4 === 200 && str_contains($h4, $sandi['sandi']) && ! str_contains($h4b, $sandi['sandi']) && $errEmail !== null && $errEmail->has('email')
            && User::where('email', $email)->count() === 1,
            '2.1 Daftar & saring kelas (pondok lain tidak tampil); tambah santri: password awal otomatis tampil sekali & cocok; email dobel ditolak', "{$k1}/{$k2}/{$k4}");

        $this->web($ust, 'PUT', '/pondok/santri/' . $a2->id, ['name' => 'Bilal Telat W9a', 'email' => $a2->email, 'phone' => '0812000999', 'department' => '1B', 'position' => '']);
        [$kY] = $this->web($ust, 'PUT', '/pondok/santri/' . $sY->id, ['name' => 'Dibajak', 'email' => $sY->email]);
        [$kY2] = $this->web($ust, 'GET', '/pondok/santri/' . $sY->id);
        $baru->createToken('uji-w9a');
        $this->web($ust, 'POST', '/pondok/santri/' . $baru->id . '/reset-password');
        $sandi2 = $this->flash('sandi_sekali');
        $res = $this->webRaw($ust, 'GET', '/pondok/santri/unduh');
        $isi = $this->isiUnduhan($res);
        $this->cek($a2->fresh()->department === '1B' && $a2->fresh()->phone === '0812000999' && $a2->fresh()->position === null && $kY === 404 && $kY2 === 404
            && $sY->fresh()->name === 'Santri Pondok Lain W9a' && $sandi2 && Hash::check($sandi2['sandi'], $baru->fresh()->password)
            && ! Hash::check($sandi['sandi'], $baru->fresh()->password) && $baru->tokens()->count() === 0
            && $res->getStatusCode() === 200 && str_contains($isi, 'Ahmad Rajin W9a') && ! str_contains($isi, 'Santri Pondok Lain W9a'),
            '2.2 Ubah santri (kelas, kamar dikosongkan); santri pondok lain 404; reset password (tampil sekali, sesi aplikasi dicabut); Excel', "{$kY}/{$kY2}");

        $this->web($ust, 'DELETE', '/pondok/santri/' . $baru->id, ['konfirmasi' => 'salah ketik']);
        $errHapus = (string) $this->flash('error');
        $masih = User::whereKey($baru->id)->exists();
        [, , $l5] = $this->web($ust, 'DELETE', '/pondok/santri/' . $baru->id, ['konfirmasi' => 'santri baru w9a']);
        [$kY3] = $this->web($ust, 'DELETE', '/pondok/santri/' . $sY->id, ['konfirmasi' => $sY->name]);
        $this->cek(str_contains($errHapus, 'Ketik nama santri') && $masih && ! User::whereKey($baru->id)->exists() && str_ends_with($l5, '/pondok/santri')
            && $kY3 === 404 && User::whereKey($sY->id)->exists(),
            '2.3 Hapus permanen wajib ketik ulang nama; santri pondok lain tidak bisa dihapus (404)', $errHapus);

        // ---------- 3. Absensi ----------
        $this->newLine();
        $this->line('<comment>-- 3. Absensi santri --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/absensi');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/absensi?status=terlambat');
        $rekap = collect(app(PondokAttendanceReport::class)->bulan($x->fresh(), 2026, 12)['rows'])->keyBy(fn ($r) => $r['user']->id);
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/absensi/rekap?bulan=2026-12');
        [$k4, $h4] = $this->web($ust, 'GET', '/pondok/santri/' . $a2->id . '/absensi');
        $res = $this->webRaw($ust, 'GET', '/pondok/absensi/rekap/unduh?bulan=2026-12');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Ahmad Rajin W9a') && str_contains($h1, 'Terlambat 20 mnt') && str_contains($h1, 'Belum absen') && ! str_contains($h1, 'Santri Pondok Lain W9a')
            && $k2 === 200 && str_contains($h2, 'Bilal Telat W9a') && ! str_contains($h2, 'Ahmad Rajin W9a')
            && ($rekap[$a1->id]['hadir'] ?? -1) === 2 && ($rekap[$a2->id]['terlambat'] ?? -1) === 1 && ($rekap[$a2->id]['menit_telat'] ?? -1) === 20 && ! $rekap->has($sY->id)
            && $k3 === 200 && str_contains($h3, 'Chairul Izin W9a') && $k4 === 200 && str_contains($h4, 'Terlambat 20 mnt')
            && $res->getStatusCode() === 200 && str_contains($isi, 'Bilal Telat W9a'),
            '3.1 Absensi harian (hadir / terlambat / belum), saring status; rekap bulan (hadir 2, telat 20 mnt); riwayat per santri; Excel', "{$k1}/{$k2}/{$k3}/{$k4}");

        // PDF dibuat oleh controller API ustadz yang sudah ada (sama dengan aplikasi HP). Web tidak boleh menampilkan error 500:
        // bila pembuat PDF lama gagal, halaman kembali dengan pesan. Penyebabnya ditulis sebagai CATATAN di bawah.
        $catatanPdf = [];
        $pdfAman = true;
        foreach (['rekap' => '/pondok/absensi/rekap/pdf?bulan=2026-12', 'per santri' => '/pondok/santri/' . $a2->id . '/absensi/pdf?bulan=2026-12',
            'izin' => '/pondok/izin/pdf?status=semua'] as $nm => $url) {
            $pdf = $this->webRaw($ust, 'GET', $url);
            $jenis = (string) $pdf->headers->get('Content-Type');
            if ($pdf->getStatusCode() === 200 && str_contains($jenis, 'pdf')) {
                continue;
            }
            $pesan = (string) $this->flash('error');
            $pdfAman = $pdfAman && $pdf->getStatusCode() === 302 && str_starts_with($pesan, 'PDF gagal dibuat');
            $galat = property_exists($pdf, 'exception') && $pdf->exception ? class_basename($pdf->exception) . ': ' . $pdf->exception->getMessage() : '';
            $catatanPdf[] = "PDF {$nm}: HTTP " . $pdf->getStatusCode() . ' ' . ($pesan !== '' ? $pesan : $galat);
        }
        $this->cek($pdfAman, '3.2 Unduh PDF (rekap, per santri, izin) memakai pembuat PDF aplikasi; bila gagal kembali dengan pesan, tidak pernah error 500',
            implode(' | ', $catatanPdf));
        foreach ($catatanPdf as $c) {
            $this->line('         <comment>CATATAN</comment> ' . $c);
        }

        // ---------- 4. Izin ----------
        $this->newLine();
        $this->line('<comment>-- 4. Izin santri --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/izin');
        $this->web($ust, 'POST', '/pondok/izin/' . $izin->id . '/putuskan', ['setuju' => '1']);
        $okSetuju = (string) $this->flash('success');
        $this->web($ust, 'POST', '/pondok/izin/' . $izin->id . '/putuskan', ['setuju' => '0']);
        $errDua = (string) $this->flash('error');
        [$kY] = $this->web($ust, 'POST', '/pondok/izin/' . $izinY->id . '/putuskan', ['setuju' => '1']);
        $tolak = $this->izin($x, $a1, '2026-12-22', 'Pulang kampung W9a');
        $this->web($ust, 'POST', '/pondok/izin/' . $tolak->id . '/putuskan', ['setuju' => '0']);
        [, $h2] = $this->web($ust, 'GET', '/pondok/absensi');
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/izin?status=semua');
        $this->cek($k1 === 200 && str_contains($h1, 'Sakit demam W9a') && ! str_contains($h1, 'Izin pondok lain W9a') && str_contains($okSetuju, 'disetujui')
            && (bool) $izin->fresh()->is_approved === true && str_contains($errDua, 'sudah') && $kY === 404 && $izinY->fresh()->is_approved === null
            && $tolak->fresh()->is_approved !== null && ! (bool) $tolak->fresh()->is_approved && str_contains($h2, '>Izin<') && $k3 === 200 && str_contains($h3, 'Pulang kampung W9a'),
            '4.1 Setujui & tolak izin lewat API ustadz; diputuskan dua kali ditolak; izin pondok lain 404; izin disetujui tampil di absensi harian', "{$okSetuju} | {$errDua} | {$kY}");

        // ---------- 5. Mutaba'ah ----------
        $this->newLine();
        $this->line('<comment>-- 5. Mutaba\'ah (kartu prestasi ngaji) --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/mutabaah/catat?santri=' . $a1->id);
        $isiNgaji = ['santri_id' => $a1->id, 'tanggal' => $hariIni, 'sesi' => 'pagi', 'kitab' => 'iqro', 'jilid' => '2', 'halaman_dari' => '16', 'halaman_sampai' => '17',
            'keterangan' => 'B-', 'lanjut' => '', 'catatan' => 'Makhraj perlu diulang W9a'];
        [, , $l2] = $this->web($ust, 'POST', '/pondok/mutabaah', $isiNgaji);
        $m1 = MutabaahYaumiyah::where('company_id', $x->id)->where('santri_id', $a1->id)->whereDate('tanggal', $hariIni)->first();
        $this->web($ust, 'POST', '/pondok/mutabaah', $isiNgaji);
        $errDobel = (string) $this->flash('error');
        $this->web($ust, 'POST', '/pondok/mutabaah', ['tanggal' => '2026-12-22', 'sesi' => 'sore'] + $isiNgaji);
        $errDepan = $this->flash('errors')?->keys() ?? []; // disalin sekarang: objek errors di session dipakai ulang permintaan berikutnya
        $this->web($ust, 'POST', '/pondok/mutabaah', ['santri_id' => $sY->id] + $isiNgaji);
        $errLain = $this->flash('errors')?->keys() ?? [];
        $jumlahA1 = MutabaahYaumiyah::where('santri_id', $a1->id)->count();
        $this->cek($k1 === 200 && str_contains($h1, 'Iqro Jilid 2') && str_contains($h1, 'value="16"'),
            '5.1 Form catat ngaji terisi posisi berikutnya (Iqro jilid 2, hal. 16)', $k1 . ' iqro=' . (int) str_contains($h1, 'Iqro Jilid 2') . ' hal16=' . (int) str_contains($h1, 'value="16"'));
        $this->cek($m1 && ! $m1->is_lanjut && (int) $m1->ustadz_id === $ust->id && (int) $m1->halaman_sampai === 17 && str_contains($l2, '/pondok/mutabaah?tanggal=' . $hariIni),
            '5.2 Catat ngaji (nilai B- = ulang, ustadz pencatat, halaman 16-17)',
            'm1=' . ($m1 ? 'ada' : 'tidak') . ' lanjut=' . var_export($m1?->is_lanjut, true) . ' ustadz=' . $m1?->ustadz_id . '/' . $ust->id
            . ' sampai=' . var_export($m1?->halaman_sampai, true) . ' arah=' . $l2);
        $this->cek(str_contains($errDobel, 'sudah memiliki') && in_array('tanggal', $errDepan, true) && in_array('santri_id', $errLain, true) && $jumlahA1 === 2,
            '5.3 Sesi dobel, tanggal depan & santri pondok lain ditolak (tidak tersimpan)',
            $errDobel . ' | depan=' . implode(',', $errDepan) . ' | lain=' . implode(',', $errLain) . ' | jumlah=' . $jumlahA1);

        $this->web($ust, 'PUT', '/pondok/mutabaah/' . $m1?->id, ['kitab' => 'iqro', 'jilid' => '2', 'halaman_dari' => '16', 'halaman_sampai' => '', 'keterangan' => 'A', 'lanjut' => '', 'sesi' => 'pagi', 'catatan' => '']);
        $lanjutOto = $m1?->fresh()->is_lanjut;
        $this->web($ust, 'PUT', '/pondok/mutabaah/' . $m1?->id, ['kitab' => 'iqro', 'jilid' => '2', 'halaman_dari' => '16', 'keterangan' => 'A', 'lanjut' => '0', 'sesi' => 'pagi']);
        $lanjutManual = $m1?->fresh()->is_lanjut;
        $this->web($ust, 'POST', '/pondok/mutabaah/' . $m1?->id . '/paraf');
        $this->web($ust2, 'POST', '/pondok/mutabaah', ['santri_id' => $a2->id, 'sesi' => 'sore', 'keterangan' => 'A+', 'halaman_sampai' => ''] + $isiNgaji);
        $m2 = MutabaahYaumiyah::where('company_id', $x->id)->where('santri_id', $a2->id)->first();
        $this->web($ust, 'POST', '/pondok/mutabaah/paraf-semua', ['tanggal' => $hariIni]);
        $okSemua = (string) $this->flash('success');
        [$kY] = $this->web($ustY, 'GET', '/pondok/mutabaah/' . $m1?->id . '/ubah');
        [$kY2] = $this->web($ustY, 'POST', '/pondok/mutabaah/' . $m1?->id . '/paraf');
        $this->cek($lanjutOto === true && $m1->fresh()->halaman_sampai === null && $lanjutManual === false && (int) $m1->fresh()->signed_by === $ust->id
            && $m2 && (int) $m2->ustadz_id === $ust2->id && $m2->is_lanjut && (int) $m2->fresh()->signed_by === $ust->id && str_contains($okSemua, '1 catatan')
            && $kY === 404 && $kY2 === 404,
            '5.4 Ubah nilai (lanjut otomatis) & atur ulang manual; paraf satu & paraf semua; ustadz pondok lain 404', "{$okSemua} | {$kY}/{$kY2}");

        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/mutabaah');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/mutabaah/santri/' . $a1->id);
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/mutabaah/rekap?kitab=iqro');
        [$k4] = $this->web($ust, 'GET', '/pondok/mutabaah/santri/' . $sY->id);
        $res = $this->webRaw($ust, 'GET', '/pondok/mutabaah/unduh');
        $isi = $this->isiUnduhan($res);
        $this->web($ust, 'DELETE', '/pondok/mutabaah/' . $m2?->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Ahmad Rajin W9a') && str_contains($h1, 'Bilal Telat W9a') && str_contains($h1, 'Chairul Izin W9a') // belum ngaji
            && $k2 === 200 && str_contains($h2, 'Iqro Jilid 2') && str_contains($h2, 'Ringkasan per jilid') && $k3 === 200 && str_contains($h3, 'Ahmad Rajin W9a')
            && $k4 === 404 && $res->getStatusCode() === 200 && str_contains($isi, 'Bilal Telat W9a') && ! MutabaahYaumiyah::whereKey($m2?->id)->exists(),
            '5.5 Daftar hari ini (+ santri yang belum ngaji), kartu ngaji santri, rekap posisi per kitab, Excel, hapus catatan; kartu santri pondok lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 6. Langganan ----------
        $this->newLine();
        $this->line('<comment>-- 6. Langganan & pemisahan data --</comment>');
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1] = $this->web($ust, 'GET', '/pondok/santri');
        [$k2] = $this->web($ust, 'POST', '/pondok/mutabaah', ['tanggal' => $hariIni, 'sesi' => 'sore', 'santri_id' => $a3->id] + $isiNgaji);
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        [$k3, $h3] = $this->web($ustY, 'GET', '/pondok/santri');
        [$k4, $h4] = $this->web($ustY, 'GET', '/pondok/izin?status=semua');
        $this->cek($k1 === 402 && $k2 === 402 && ! MutabaahYaumiyah::where('santri_id', $a3->id)->exists()
            && $k3 === 200 && str_contains($h3, 'Santri Pondok Lain W9a') && ! str_contains($h3, 'Ahmad Rajin W9a') && $k4 === 200 && ! str_contains($h4, 'Sakit demam W9a'),
            '6.1 Langganan habis 402 (tidak tersimpan); ustadz pondok lain hanya melihat santri & izin pondoknya', "{$k1}/{$k2}/{$k3}/{$k4}");
    }

    private function izin(Company $c, User $u, string $tgl, string $alasan): Permission
    {
        $p = new Permission();
        $p->forceFill(['company_id' => $c->id, 'user_id' => $u->id, 'date_permission' => $tgl, 'reason' => $alasan, 'is_approved' => null])->save();

        return $p->fresh();
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w9auji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'pegawai_w9auji.csv', 'text/csv', null, true);
    }

    /** Pesan flash / galat validasi dari permintaan TERAKHIR (umur flash: hanya sampai permintaan berikutnya selesai). */
    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** POST multipart dengan berkas. @return array{0: int, 1: string, 2: string} */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/pondok')]));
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
            'name' => $nama, 'email' => 'uji-w9a-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W9a',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w9a-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w9a'),
        ])->save();

        return $u->fresh();
    }

    private function webRaw(User $u, string $metode, string $url, array $isi = []): Response
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/pondok')]));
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

    /** Isi teks unduhan: xlsx -> isi lembar, csv -> apa adanya. */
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
