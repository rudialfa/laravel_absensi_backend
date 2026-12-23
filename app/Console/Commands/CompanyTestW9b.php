<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyHoliday;
use App\Models\CompanySubscription;
use App\Models\DailyReport;
use App\Models\MonthlyReport;
use App\Models\Note;
use App\Models\PerformanceScore;
use App\Models\Schedule;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Pondok\PondokAttendanceReport;
use App\Support\CompanySettings;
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
 * Tahap W9b: uji web ustadz pondok - catatan santri, laporan harian / bulanan & nilai, jadwal kegiatan (peserta),
 * hari libur, pengaturan pondok (profil, lokasi & jam absen, hari kerja), perbaikan PDF rekap absensi santri,
 * langganan, pemisahan data antar pondok.
 *
 *   php artisan company:test-w9b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestW9b extends Command
{
    protected $signature = 'company:test-w9b';

    protected $description = 'Tahap W9b: uji web ustadz pondok - catatan, laporan & nilai, jadwal, hari libur, pengaturan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'permissions', 'notes', 'daily_reports',
        'monthly_reports', 'performance_scores', 'schedules', 'schedule_participants', 'company_holidays', 'personal_access_tokens', 'app_notifications', 'audit_logs', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W9b: web ustadz pondok (lanjutan) ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['pondok.web.notes.index', 'pondok.web.notes.create', 'pondok.web.notes.store', 'pondok.web.notes.pdf', 'pondok.web.notes.edit',
            'pondok.web.notes.update', 'pondok.web.notes.destroy', 'pondok.web.reports.index', 'pondok.web.reports.daily.show', 'pondok.web.reports.monthly.index',
            'pondok.web.reports.monthly.show', 'pondok.web.reports.monthly.approve', 'pondok.web.reports.monthly.reject', 'pondok.web.reports.kpi',
            'pondok.web.reports.kpi.generate', 'pondok.web.reports.pdf', 'pondok.web.schedules.index', 'pondok.web.schedules.create', 'pondok.web.schedules.store',
            'pondok.web.schedules.pdf', 'pondok.web.schedules.show', 'pondok.web.schedules.edit', 'pondok.web.schedules.update', 'pondok.web.schedules.status',
            'pondok.web.schedules.destroy', 'pondok.web.schedules.participants.store', 'pondok.web.schedules.participants.destroy', 'pondok.web.holidays.index',
            'pondok.web.holidays.store', 'pondok.web.holidays.pdf', 'pondok.web.holidays.edit', 'pondok.web.holidays.update', 'pondok.web.holidays.destroy',
            'pondok.web.settings.index', 'pondok.web.settings.update', 'pondok.web.settings.attendance', 'pondok.web.settings.workdays'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W9b terdaftar (catatan, laporan & nilai, jadwal, hari libur, pengaturan)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('pondok.web.schedules.index')?->gatherMiddleware() ?? [];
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
            'name' => 'UJI W9b Pondok', 'slug' => 'uji-w9b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W9b', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W9b Pondok Utama', 'pesantren');
        $y = $this->lembaga('UJI W9b Pondok Lain', 'pesantren');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $ust = $this->buatUser($x->id, 'ustadz', 'Ustadz Hasan W9b');
        $ustY = $this->buatUser($y->id, 'ustadz', 'Ustadz Lain W9b');
        $a1 = $this->buatUser($x->id, 'santri', 'Fadil Rajin W9b', ['department' => '1A', 'position' => 'Kamar 1']);
        $a2 = $this->buatUser($x->id, 'santri', 'Gilang Santri W9b', ['department' => '1A', 'position' => 'Kamar 2']);
        $sY = $this->buatUser($y->id, 'santri', 'Santri Pondok Lain W9b', ['department' => '1A']);
        $lapor = fn (User $u, Company $c, string $tgl, string $target, ?string $capai, ?bool $ok) => DailyReport::forceCreate([
            'company_id' => $c->id, 'user_id' => $u->id, 'date' => $tgl, 'target' => $target, 'achievement' => $capai, 'is_achieved' => (bool) $ok]);
        $dA1 = $lapor($a1, $x, '2026-12-21', 'Hafal An-Naba W9b', 'Selesai 40 ayat', true);
        $lapor($a1, $x, '2026-12-18', 'Murojaah juz 30', 'Selesai', true);
        $lapor($a1, $x, '2026-12-19', 'Hafal An-Naziat', 'Baru separuh', false);
        $lapor($a2, $x, '2026-12-21', 'Target Gilang W9b', null, null);
        $dY = $lapor($sY, $y, '2026-12-21', 'Target pondok lain W9b', null, null);
        $bulanan = fn (User $u, Company $c, string $target) => MonthlyReport::forceCreate([
            'company_id' => $c->id, 'user_id' => $u->id, 'month' => 12, 'year' => 2026, 'target' => $target, 'achievement' => 'Capaian ' . $target,
            'status' => 'submitted', 'submitted_at' => now()]);
        $mA1 = $bulanan($a1, $x, 'Bulanan Fadil W9b');
        $mA2 = $bulanan($a2, $x, 'Bulanan Gilang W9b');
        $mY = $bulanan($sY, $y, 'Bulanan pondok lain W9b');
        Attendance::forceCreate(['company_id' => $x->id, 'user_id' => $a1->id, 'date' => '2026-12-18', 'time_in' => '06:55:00', 'status' => 'on_time', 'late_minutes' => 0]);

        // ---------- 1. Akses & menu ----------
        $this->line('<comment>-- 1. Akses & menu --</comment>');
        $label = collect(TenantMenu::untuk($ust))->flatten(1)->pluck('label')->all();
        [$k1, , $l1] = $this->web($a1, 'GET', '/pondok/catatan');
        [$k2] = $this->web($ust, 'GET', '/pondok/pengaturan');
        $this->cek(! array_diff(['Data Santri', 'Catatan Santri', 'Laporan & Nilai', 'Jadwal', 'Hari Libur', 'Pengaturan'], $label) && $k1 === 302 && str_ends_with($l1, '/aplikasi') && $k2 === 200,
            '1.1 Menu ustadz: Catatan Santri, Laporan & Nilai, Jadwal, Hari Libur, Pengaturan; santri dialihkan ke aplikasi HP', "{$k1}/{$k2}");

        // ---------- 2. Catatan santri ----------
        $this->newLine();
        $this->line('<comment>-- 2. Catatan santri --</comment>');
        $this->web($ust, 'POST', '/pondok/catatan', ['user_id' => $a1->id, 'type' => 'praise', 'title' => 'Hafalan lancar W9b', 'note' => 'Pertahankan ya W9b', 'target_achievement' => '', 'reason' => '']);
        $okNote = (string) $this->flash('success');
        $n = Note::where('company_id', $x->id)->where('user_id', $a1->id)->first();
        $this->web($ust, 'POST', '/pondok/catatan', ['user_id' => $sY->id, 'type' => 'warning', 'title' => 'Bajak W9b', 'note' => 'x']);
        $errLain = (string) $this->flash('error');
        $this->web($ust, 'POST', '/pondok/catatan', ['user_id' => $a2->id, 'type' => 'jelek', 'title' => 'Salah W9b', 'note' => 'x']);
        $okSalah = $this->galat();
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/catatan?jenis=praise');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/catatan?jenis=warning');
        $this->web($ust, 'PUT', '/pondok/catatan/' . $n?->id, ['type' => 'performance', 'title' => 'Hafalan sangat lancar W9b', 'note' => 'Ditingkatkan W9b']);
        [$kY] = $this->web($ustY, 'PUT', '/pondok/catatan/' . $n?->id, ['type' => 'warning', 'title' => 'Dibajak', 'note' => 'x']);
        [$kY2] = $this->web($ustY, 'GET', '/pondok/catatan/' . $n?->id . '/ubah');
        $this->cek($n && (int) $n->created_by === $ust->id && $n->type === 'praise' && ! $n->is_read && str_contains($okNote, 'berhasil')
            && str_contains($errLain, 'santri dari pondok ini') && ! Note::where('user_id', $sY->id)->exists() && $okSalah !== '' && ! Note::where('user_id', $a2->id)->exists()
            && $k1 === 200 && str_contains($h1, 'Hafalan lancar W9b') && $k2 === 200 && ! str_contains($h2, 'Hafalan lancar W9b')
            && $n->fresh()->title === 'Hafalan sangat lancar W9b' && $n->fresh()->type === 'performance' && $kY === 404 && $kY2 === 404,
            '2.1 Tulis catatan (dikirim ke santri, belum dibaca); santri pondok lain & jenis salah ditolak; saring jenis; ubah; ustadz pondok lain 404', "{$errLain} | {$okSalah} | {$kY}/{$kY2}");
        $this->web($ust, 'DELETE', '/pondok/catatan/' . $n?->id);
        $this->cek(! Note::whereKey($n?->id)->exists(), '2.2 Hapus catatan');

        // ---------- 3. Laporan & nilai ----------
        $this->newLine();
        $this->line('<comment>-- 3. Laporan harian, bulanan & nilai --</comment>');
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/laporan?tanggal=2026-12-21');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/laporan/harian/' . $dA1->id);
        [$kY] = $this->web($ust, 'GET', '/pondok/laporan/harian/' . $dY->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Hafal An-Naba W9b') && str_contains($h1, 'belum diisi sore') && ! str_contains($h1, 'Target pondok lain W9b')
            && $k2 === 200 && str_contains($h2, 'Selesai 40 ayat') && str_contains($h2, 'Hafal An-Naziat') && $kY === 404,
            '3.1 Laporan harian per tanggal (tercapai / belum diisi sore) & detail dengan riwayat; laporan pondok lain 404', "{$k1}/{$k2}/{$kY}");

        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/laporan/bulanan?bulan=2026-12');
        $this->web($ust, 'POST', '/pondok/laporan/bulanan/' . $mA1->id . '/setujui', ['score' => '88']);
        $okSetuju = (string) $this->flash('success');
        $this->web($ust, 'POST', '/pondok/laporan/bulanan/' . $mA1->id . '/setujui', ['score' => '70']);
        $errDua = (string) $this->flash('error');
        $this->web($ust, 'POST', '/pondok/laporan/bulanan/' . $mA2->id . '/setujui', ['score' => '150']);
        $errNilai = $this->galat();
        $masihMenunggu = $mA2->fresh()->status === 'submitted';
        $this->web($ust, 'POST', '/pondok/laporan/bulanan/' . $mA2->id . '/tolak');
        [$kY] = $this->web($ust, 'POST', '/pondok/laporan/bulanan/' . $mY->id . '/setujui', ['score' => '90']);
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/laporan/bulanan/' . $mA1->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Bulanan Fadil W9b') && ! str_contains($h1, 'pondok lain') && $mA1->fresh()->status === 'approved'
            && (float) $mA1->fresh()->score === 88.0 && (int) $mA1->fresh()->approved_by === $ust->id && str_contains($okSetuju, 'berhasil')
            && str_contains($errDua, 'submitted') && (float) $mA1->fresh()->score === 88.0 && $errNilai !== '' && $masihMenunggu && $mA2->fresh()->status === 'rejected'
            && $kY === 404 && $mY->fresh()->status === 'submitted' && $k3 === 200 && str_contains($h3, '88.0'),
            '3.2 Laporan bulanan: setujui dengan nilai 88; tidak bisa dinilai dua kali; nilai 150 ditolak; tolak; laporan pondok lain 404', "{$okSetuju} | {$errDua} | {$errNilai} | {$kY}");

        $this->web($ust, 'POST', '/pondok/laporan/nilai/hitung', ['bulan' => '2026-12']);
        $okHitung = (string) $this->flash('success');
        $skor = PerformanceScore::where('company_id', $x->id)->where('user_id', $a1->id)->where('year', 2026)->where('month', 12)->first();
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/laporan/nilai?bulan=2026-12');
        $catatanPdf = [];
        $pdfAman = true;
        foreach (['harian', 'bulanan', 'nilai'] as $j) {
            $pdf = $this->webRaw($ust, 'GET', '/pondok/laporan/pdf/' . $j . '?bulan=2026-12');
            if ($pdf->getStatusCode() === 200 && str_contains((string) $pdf->headers->get('Content-Type'), 'pdf')) {
                continue;
            }
            $pesan = (string) $this->flash('error');
            $pdfAman = $pdfAman && $pdf->getStatusCode() === 302 && str_starts_with($pesan, 'PDF gagal dibuat');
            $catatanPdf[] = "PDF {$j}: HTTP " . $pdf->getStatusCode() . ' ' . $pesan;
        }
        $this->cek($skor && (int) $skor->total_targets === 3 && (int) $skor->targets_achieved === 2 && abs((float) $skor->final_score - 66.67) < 0.02
            && $k1 === 200 && str_contains($h1, 'Fadil Rajin W9b') && $pdfAman,
            '3.3 Nilai dari capaian harian (2 dari 3 = 66,67; laporan tanpa capaian sore tidak dihitung); PDF harian / bulanan / nilai tidak pernah error 500',
            $okHitung . ' | ' . implode(' | ', $catatanPdf));
        foreach ($catatanPdf as $c) {
            $this->line('         <comment>CATATAN</comment> ' . $c);
        }

        // ---------- 4. Jadwal ----------
        $this->newLine();
        $this->line('<comment>-- 4. Jadwal kegiatan --</comment>');
        $isi = ['title' => 'Rapat wali santri W9b', 'type' => 'meeting', 'start_datetime' => '2026-12-22T09:00', 'end_datetime' => '2026-12-22T10:30',
            'user_id' => $ust->id, 'location_name' => 'Aula W9b', 'description' => '', 'reminder_offsets' => [60], 'participants' => [$a1->id, $a2->id]];
        [, , $l1] = $this->web($ust, 'POST', '/pondok/jadwal', $isi);
        $s = Schedule::where('company_id', $x->id)->where('title', 'Rapat wali santri W9b')->first();
        $this->web($ust, 'POST', '/pondok/jadwal', ['title' => 'Jadwal bajak W9b', 'participants' => [$a1->id, $sY->id]] + $isi);
        $errLain = (string) $this->flash('error');
        [$k2, $h2] = $this->web($ust, 'GET', '/pondok/jadwal/' . $s?->id);
        $this->web($ust, 'DELETE', '/pondok/jadwal/' . $s?->id . '/peserta/' . $a2->id);
        $this->web($ust, 'PUT', '/pondok/jadwal/' . $s?->id, ['title' => 'Rapat wali santri (ubah) W9b', 'type' => 'meeting', 'start_datetime' => '2026-12-22T13:00',
            'end_datetime' => '2026-12-22T14:00', 'user_id' => $ust->id, 'location_name' => 'Masjid W9b']);
        $this->web($ust, 'POST', '/pondok/jadwal/' . $s?->id . '/status', ['status' => 'done']);
        [$kY] = $this->web($ustY, 'GET', '/pondok/jadwal/' . $s?->id);
        [$k3, $h3] = $this->web($ust, 'GET', '/pondok/jadwal?tampil=semua');
        $s2 = $s?->fresh();
        $this->cek($s && (int) $s->created_by === $ust->id && $s->location['name'] === 'Aula W9b' && $s->start_datetime?->format('Y-m-d H:i') === '2026-12-22 09:00'
            && str_ends_with($l1, '/pondok/jadwal/' . $s->id) && str_contains($errLain, 'pondok ini') && ! Schedule::where('title', 'Jadwal bajak W9b')->exists()
            && $k2 === 200 && str_contains($h2, 'Fadil Rajin W9b') && str_contains($h2, 'Gilang Santri W9b')
            && $s2->participants()->pluck('user_id')->map(fn ($v) => (int) $v)->all() === [$a1->id] && $s2->title === 'Rapat wali santri (ubah) W9b'
            && $s2->start_datetime?->format('H:i') === '13:00' && $s2->status === 'done' && $kY === 404 && $k3 === 200 && str_contains($h3, 'Rapat wali santri (ubah) W9b'),
            '4.1 Buat jadwal dengan peserta santri; peserta pondok lain ditolak; hapus peserta; ubah; tandai selesai; jadwal pondok lain 404', "{$errLain} | {$kY}");
        $this->web($ust, 'DELETE', '/pondok/jadwal/' . $s?->id);
        $pdf = $this->webRaw($ust, 'GET', '/pondok/jadwal/pdf');
        $pdfJadwal = $pdf->getStatusCode() === 200 || ($pdf->getStatusCode() === 302 && str_starts_with((string) $this->flash('error'), 'PDF gagal dibuat'));
        $this->cek(! Schedule::whereKey($s?->id)->exists() && $pdfJadwal, '4.2 Hapus jadwal; PDF jadwal tidak error 500', (string) $pdf->getStatusCode());

        // ---------- 5. Hari libur ----------
        $this->newLine();
        $this->line('<comment>-- 5. Hari libur --</comment>');
        $this->web($ust, 'POST', '/pondok/libur', ['name' => 'Libur Natal W9b', 'start_date' => '2026-12-25', 'end_date' => '', 'type' => 'national', 'note' => '']);
        $h = CompanyHoliday::where('company_id', $x->id)->where('name', 'Libur Natal W9b')->first();
        $this->web($ust, 'POST', '/pondok/libur', ['name' => 'Terbalik W9b', 'start_date' => '2026-12-28', 'end_date' => '2026-12-26', 'type' => 'company']);
        $errBalik = $this->galat();
        $liburNatal = app(PondokAttendanceReport::class)->libur($x->fresh(), Carbon::parse('2026-12-25'));
        $this->web($ust, 'PUT', '/pondok/libur/' . $h?->id, ['name' => 'Hari Natal W9b', 'start_date' => '2026-12-25', 'end_date' => '2026-12-26', 'type' => 'national']);
        [$kY] = $this->web($ustY, 'DELETE', '/pondok/libur/' . $h?->id);
        [$k1, $h1] = $this->web($ust, 'GET', '/pondok/libur?tahun=2026');
        $pdf = $this->webRaw($ust, 'GET', '/pondok/libur/pdf?tahun=2026');
        $this->cek($h && $h->end_date?->format('Y-m-d') === '2026-12-25' && $errBalik !== '' && ! CompanyHoliday::where('name', 'Terbalik W9b')->exists() && str_contains((string) $liburNatal, 'Natal')
            && $h->fresh()->name === 'Hari Natal W9b' && $h->fresh()->end_date?->format('Y-m-d') === '2026-12-26' && $kY === 404 && $k1 === 200 && str_contains($h1, 'Hari Natal W9b')
            && $pdf->getStatusCode() === 200,
            '5.1 Tambah libur (selesai kosong = 1 hari, langsung dipakai absensi); tanggal terbalik ditolak; ubah; pondok lain 404; PDF', $errBalik . ' | ' . $liburNatal . ' | ' . $pdf->getStatusCode());
        $this->web($ust, 'DELETE', '/pondok/libur/' . $h?->id);
        $this->cek(! CompanyHoliday::whereKey($h?->id)->exists(), '5.2 Hapus hari libur');

        // ---------- 6. Pengaturan ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pengaturan pondok --</comment>');
        $this->web($ust, 'PUT', '/pondok/pengaturan/profil', ['name' => 'UJI W9b Pondok Baru', 'email' => $x->email, 'address' => 'Jl. Pondok W9b', 'city' => 'Bandung', 'timezone' => 'Asia/Jakarta']);
        $this->web($ust, 'PUT', '/pondok/pengaturan/absen', ['latitude' => '-6.9', 'longitude' => '107.6', 'radius_km' => '0.25', 'time_in' => '05:30', 'time_out' => '21:00']);
        $this->web($ust, 'PUT', '/pondok/pengaturan/absen', ['latitude' => '-6.9', 'longitude' => '107.6', 'radius_km' => '0', 'time_in' => '05:30', 'time_out' => '21:00']);
        $errRadius = $this->galat();
        $this->web($ust, 'PUT', '/pondok/pengaturan/hari-kerja', ['hari' => [1, 2, 3, 4, 5, 6, 7]]);
        $this->web($ust, 'PUT', '/pondok/pengaturan/hari-kerja', []);
        $errHari = (string) $this->flash('error');
        $c = $x->fresh();
        $this->cek($c->name === 'UJI W9b Pondok Baru' && $c->city === 'Bandung' && abs((float) $c->radius_km - 0.25) < 0.0001 && substr((string) $c->time_in, 0, 5) === '05:30'
            && $errRadius !== '' && CompanySettings::workDays($c) === [1, 2, 3, 4, 5, 6, 7] && str_contains($errHari, 'minimal satu')
            && $y->fresh()->name === 'UJI W9b Pondok Lain',
            '6.1 Profil, lokasi & jam absen (radius 0 ditolak), hari kerja 7 hari; pondok lain tidak tersentuh', $errRadius . ' | ' . $errHari);

        // ---------- 7. PDF rekap absensi (perbaikan view lama) ----------
        $this->newLine();
        $this->line('<comment>-- 7. PDF rekap absensi santri (view lama diperbaiki) --</comment>');
        $pdf = $this->webRaw($ust, 'GET', '/pondok/absensi/rekap/pdf?bulan=2026-12');
        $pesan = $pdf->getStatusCode() === 302 ? (string) $this->flash('error') : '';
        $this->cek($pdf->getStatusCode() === 200 && str_contains((string) $pdf->headers->get('Content-Type'), 'pdf'),
            '7.1 PDF rekap absensi seluruh santri berhasil dibuat (sama dengan tombol di aplikasi HP ustadz)', $pdf->getStatusCode() . ' ' . $pesan);

        // ---------- 8. Langganan ----------
        $this->newLine();
        $this->line('<comment>-- 8. Langganan --</comment>');
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1] = $this->web($ust, 'GET', '/pondok/jadwal');
        [$k2] = $this->web($ust, 'POST', '/pondok/libur', ['name' => 'Terkunci W9b', 'start_date' => '2026-12-30', 'type' => 'company']);
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $this->cek($k1 === 402 && $k2 === 402 && ! CompanyHoliday::where('name', 'Terkunci W9b')->exists(), '8.1 Langganan habis: halaman & simpan terkunci (402)', "{$k1}/{$k2}");
    }

    /** Galat dari permintaan TERAKHIR: pesan flash 'error' atau nama kolom galat validasi (disalin segera; tas galat dipakai ulang antar permintaan). */
    private function galat(): string
    {
        $pesan = (string) $this->flash('error');
        $kolom = $this->flash('errors')?->keys() ?? [];

        return trim($pesan . ($kolom ? ' [' . implode(',', $kolom) . ']' : ''));
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w9buji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'pegawai_w9buji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w9b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W9b',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w9b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w9b'),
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
