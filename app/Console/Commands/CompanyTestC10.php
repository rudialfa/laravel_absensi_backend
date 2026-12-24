<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyHoliday;
use App\Models\CompanySubscription;
use App\Models\DailyReport;
use App\Models\MonthlyReport;
use App\Models\MutabaahYaumiyah;
use App\Models\Note;
use App\Models\PerformanceScore;
use App\Models\Permission;
use App\Models\Prayer;
use App\Models\Schedule;
use App\Models\ScheduleParticipant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Web\SantriMenu;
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
 * Tahap C10: web santri pondok / TPQ — beranda, kehadiran, izin, laporan harian & bulanan, mutaba'ah ngaji, Al-Qur'an,
 * catatan ustadz, jadwal & undangan, prestasi, hari libur, jadwal sholat (lewat API santri yang sama dengan aplikasi HP).
 *
 *   php artisan company:test-c10        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; lampiran uji dihapus. Tidak memanggil internet
 * (jadwal sholat & surah disiapkan di database / cache uji).
 */
class CompanyTestC10 extends Command
{
    protected $signature = 'company:test-c10';

    protected $description = 'Tahap C10: uji web santri pondok / TPQ (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'attendances', 'permissions', 'daily_reports', 'monthly_reports', 'mutabaah_yaumiyahs', 'notes', 'schedules',
        'schedule_participants', 'performance_scores', 'company_holidays', 'prayers', 'app_notifications', 'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['santri.web.home', 'santri.web.kehadiran', 'santri.web.sholat', 'santri.web.prestasi', 'santri.web.libur', 'santri.web.catatan',
        'santri.web.catatan.show', 'santri.web.jadwal', 'santri.web.jadwal.show', 'santri.web.jadwal.respond', 'santri.web.izin', 'santri.web.izin.store',
        'santri.web.izin.cancel', 'santri.web.harian', 'santri.web.harian.export', 'santri.web.harian.store', 'santri.web.harian.update', 'santri.web.bulanan',
        'santri.web.bulanan.export', 'santri.web.bulanan.create', 'santri.web.bulanan.store', 'santri.web.bulanan.edit', 'santri.web.bulanan.update',
        'santri.web.bulanan.destroy', 'santri.web.ngaji', 'santri.web.ngaji.export', 'santri.web.quran', 'santri.web.quran.surah'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> */
    private array $berkas = [];

    /** @var array<int, int> */
    private array $uid = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C10: web santri pondok / TPQ ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; lampiran uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route C10 (' . count(self::ROUTE) . ') ada', implode(', ', $hilang));
        $jaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:pesantren,santri', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $jaga, 'Semua halaman C10 memakai penjaga tenant.web:pesantren,santri (langganan & peran)', implode(', ', $jaga));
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

    private function catatBerkas(): void
    {
        if ($this->uid) {
            foreach ([[Permission::class, 'image'], [DailyReport::class, 'attachment'], [MonthlyReport::class, 'attachment']] as [$m, $k]) {
                foreach ($m::whereIn('user_id', $this->uid)->pluck($k)->filter()->all() as $p) {
                    $this->berkas[] = (string) $p;
                }
            }
        }
    }

    private function galat(): string
    {
        return (string) app('session.store')->get('error');
    }

    private function menu(User $u): array
    {
        return collect(SantriMenu::untuk($u->fresh()))->flatten(1)->keyBy('label')->all();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', $tz)); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C10 Bulanan', 'slug' => 'uji-c10-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C10', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $tpq = $this->lembaga('UJI C10 TPQ Web', 'pesantren');
        $tpq->forceFill(['city' => 'KotaUjiC10'])->save();
        CompanySubscription::create(['company_id' => $tpq->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        $ustadz = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C10');
        $fadil = $this->buatUser($tpq->id, 'santri', 'Fadil C10');
        $gita = $this->buatUser($tpq->id, 'santri', 'Gita C10');
        $fadil->forceFill(['department' => 'Kelas A', 'position' => 'Kamar 1'])->save();
        $this->uid = [(int) $fadil->id, (int) $gita->id];

        Prayer::updateOrCreate(['date' => '2026-12-21', 'city' => 'KotaUjiC10'], ['fajr' => '04:11', 'dzuhur' => '11:42', 'ashar' => '15:07', 'maghrib' => '17:58', 'isya' => '19:12', 'source' => 'uji']);
        Attendance::forceCreate(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-21', 'time_in' => '06:45:00', 'status' => 'on_time', 'latlon_in' => '-7.56,110.82']);
        Attendance::forceCreate(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-18', 'time_in' => '07:20:00', 'time_out' => '11:00:00', 'status' => 'late', 'late_minutes' => 20, 'latlon_in' => '-7.56,110.82']);
        MutabaahYaumiyah::create(['company_id' => $tpq->id, 'santri_id' => $fadil->id, 'ustadz_id' => $ustadz->id, 'kitab' => 'iqro', 'jilid' => 2, 'halaman_dari' => 15, 'halaman_sampai' => 16,
            'tanggal' => '2026-12-21', 'sesi' => 'pagi', 'keterangan' => 'A', 'catatan' => 'Lancar C10']);
        $libur = CompanyHoliday::forceCreate(['company_id' => $tpq->id, 'name' => 'Libur Akhir Tahun C10', 'start_date' => '2026-12-31', 'end_date' => '2027-01-01', 'type' => 'company', 'note' => 'Uji C10']);

        // ---------- 1. Beranda, kehadiran, sholat ----------
        $this->line('<comment>-- 1. Beranda, kehadiran, jadwal sholat, hari libur --</comment>');
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri');
        [$k2, $h2] = $this->web($fadil, 'GET', '/santri/kehadiran?bulan=2026-12');
        [$k3, $h3] = $this->web($fadil, 'GET', '/santri/sholat');
        [$k4, $h4] = $this->web($fadil, 'GET', '/santri/libur?tahun=2026');
        $this->cek($k1 === 200 && str_contains($h1, '06:45') && str_contains($h1, 'Iqro jilid 2') && str_contains($h1, '04:11') && str_contains($h1, 'aplikasi HP')
            && $k2 === 200 && str_contains($h2, '06:45') && str_contains($h2, '18/12/2026') && str_contains($h2, '20 mnt')
            && $k3 === 200 && str_contains($h3, '11:42') && str_contains($h3, 'KotaUjiC10') && $k4 === 200 && str_contains($h4, 'Libur Akhir Tahun C10'),
            '1.1 Beranda (absen hari ini, ngaji, jadwal sholat), kehadiran per bulan, jadwal sholat kota lembaga, hari libur', "{$k1}/{$k2}/{$k3}/{$k4} {$this->galatTerakhir}");

        // ---------- 2. Izin ----------
        $this->line('<comment>-- 2. Izin --</comment>');
        [$k1] = $this->web($fadil, 'POST', '/santri/izin', ['date_permission' => '2026-12-22', 'reason' => 'Pulang ke rumah C10'], ['image' => $this->gambar('surat.png')]);
        $iz = Permission::where('user_id', $fadil->id)->first();
        $this->catatBerkas();
        $gambarAda = $iz?->image && File::exists(public_path($iz->image)); // diperiksa sebelum dibatalkan (batal ikut menghapus lampiran)
        [$k2, $h2] = $this->web($fadil, 'GET', '/santri/izin');
        [$k3] = $this->web($gita, 'POST', '/santri/izin/' . $iz->id . '/batal');
        $iz2 = Permission::forceCreate(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date_permission' => '2026-12-10', 'reason' => 'Sakit C10', 'is_approved' => true, 'approved_by' => $ustadz->id]);
        [$k4] = $this->web($fadil, 'POST', '/santri/izin/' . $iz2->id . '/batal');
        $g4 = $this->galat();
        [$k5] = $this->web($fadil, 'POST', '/santri/izin/' . $iz->id . '/batal');
        $this->cek($k1 === 302 && $iz && $iz->is_approved === null && $gambarAda && $k2 === 200 && str_contains($h2, 'Pulang ke rumah C10')
            && str_contains($h2, 'Menunggu ustadz') && $k3 === 404 && $k4 === 302 && str_contains($g4, 'sudah disetujui') && $k5 === 302 && ! Permission::whereKey($iz->id)->exists(),
            '2.1 Izin + lampiran diajukan ke ustadz; daftar; izin santri lain 404; yang sudah disetujui tidak bisa dibatalkan; batal', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} {$g4} " . json_encode([
                'ada' => (bool) $iz, 'menunggu' => $iz?->is_approved === null, 'nilai_is_approved' => $iz?->getRawOriginal('is_approved'), 'gambar' => $iz?->image,
                'gambar_ada' => $gambarAda, 'daftar_alasan' => str_contains($h2, 'Pulang ke rumah C10'),
                'daftar_menunggu' => str_contains($h2, 'Menunggu ustadz'), 'terhapus' => $iz ? ! Permission::whereKey($iz->id)->exists() : null]) . " {$this->galatTerakhir}");

        // ---------- 3. Laporan harian ----------
        $this->line('<comment>-- 3. Laporan harian --</comment>');
        $lama = DailyReport::create(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-17', 'target' => 'Target lama C10']);
        DailyReport::create(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'date' => '2026-12-20', 'target' => 'Target kemarin C10']);
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/laporan-harian');
        [$k2] = $this->web($fadil, 'POST', '/santri/laporan-harian', ['target' => 'Hafalan An-Naba C10']);
        $dr = DailyReport::where('user_id', $fadil->id)->whereDate('date', '2026-12-21')->first();
        [$k3] = $this->web($fadil, 'POST', '/santri/laporan-harian', ['target' => 'Target kedua C10']);
        $g3 = $this->galat();
        [$k4] = $this->web($fadil, 'POST', '/santri/laporan-harian/' . $dr->id, ['achievement' => 'Baru 10 ayat C10', 'is_achieved' => '0']);
        $g4 = $this->kunciGalat();
        [$k5] = $this->web($fadil, 'POST', '/santri/laporan-harian/' . $dr->id, ['achievement' => 'Baru 10 ayat C10', 'is_achieved' => '0', 'reason_not_achieved' => 'Sakit kepala C10']);
        [$k6] = $this->web($fadil, 'POST', '/santri/laporan-harian/' . $lama->id, ['achievement' => 'Telat C10', 'is_achieved' => '1']);
        $g6 = $this->galat();
        [$k7] = $this->web($gita, 'POST', '/santri/laporan-harian/' . $dr->id, ['achievement' => 'Iseng C10', 'is_achieved' => '1']);
        [$k8, $h8] = $this->web($fadil, 'GET', '/santri/laporan-harian?bulan=2026-12');
        [$k9, , , , $t9] = $this->web($fadil, 'GET', '/santri/laporan-harian/unduh?bulan=2026-12');
        $g9 = $this->galat();
        $dr = $dr->fresh();
        $this->cek($k1 === 200 && str_contains($h1, 'Simpan target') && str_contains($h1, 'Target kemarin C10') && $k2 === 302 && $dr && $k3 === 302 && str_contains($g3, 'sudah submit')
            && $k4 === 302 && in_array('reason_not_achieved', $g4, true) && $k5 === 302 && $dr->achievement === 'Baru 10 ayat C10' && $dr->is_achieved === false
            && $dr->reason_not_achieved === 'Sakit kepala C10' && $k6 === 302 && str_contains($g6, 'sudah tidak bisa diubah') && $lama->fresh()->achievement === null && $k7 === 404
            && $k8 === 200 && str_contains($h8, 'Target tidak tercapai') && str_contains($h8, 'Sakit kepala C10') && $k9 === 200 && str_contains($t9, 'pdf'),
            '3.1 Laporan harian: target pagi, dobel ditolak, alasan wajib bila tidak tercapai, lewat batas ditolak, milik santri lain 404, laporan kemarin, PDF',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}/{$k8}/{$k9} {$g3} | " . implode(',', $g4) . " | {$g6} | {$g9} {$this->galatTerakhir}");

        // ---------- 4. Laporan bulanan ----------
        $this->line('<comment>-- 4. Laporan bulanan --</comment>');
        $isiLap = ['target' => 'Target Desember C10', 'achievement' => 'Pencapaian C10', 'problem' => 'Masalah C10', 'solution' => 'Solusi C10'];
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/laporan-bulanan');
        [$k2] = $this->web($fadil, 'POST', '/santri/laporan-bulanan', $isiLap + ['bulan' => '2027-01', 'submit' => '0']);
        $g2 = $this->galat();
        [$k3, , $l3] = $this->web($fadil, 'POST', '/santri/laporan-bulanan', $isiLap + ['bulan' => '2026-12', 'submit' => '0']);
        $mr = MonthlyReport::where('user_id', $fadil->id)->where('month', 12)->where('year', 2026)->first();
        [$k4] = $this->web($fadil, 'POST', '/santri/laporan-bulanan', $isiLap + ['bulan' => '2026-12', 'submit' => '0']);
        $g4 = $this->galat();
        [$k5] = $this->web($fadil, 'POST', '/santri/laporan-bulanan/' . $mr->id, ['solution' => 'Solusi baru C10', 'submit' => '1']);
        [$k6, $h6] = $this->web($fadil, 'GET', '/santri/laporan-bulanan/' . $mr->id);
        [$k7] = $this->web($fadil, 'POST', '/santri/laporan-bulanan/' . $mr->id, ['solution' => 'Ubah sesudah kirim C10']);
        $g7 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'Belum ada laporan') && $k2 === 302 && str_contains($g2, 'belum berjalan') && $k3 === 302 && $mr && str_ends_with($l3, '/santri/laporan-bulanan/' . $mr->id)
            && $k4 === 302 && str_contains($g4, 'sudah ada') && $k5 === 302 && $mr->fresh()->status === 'submitted' && $mr->fresh()->solution === 'Solusi baru C10'
            && $k6 === 200 && str_contains($h6, 'Menunggu review ustadz') && ! str_contains($h6, 'Simpan draft') && $k7 === 302 && str_contains($g7, 'tidak bisa diedit'),
            '4.1 Laporan bulanan: bulan depan ditolak, draft, dobel ditolak, simpan & kirim ke ustadz, sesudah dikirim tidak bisa diedit', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} {$g2} | {$g4} | {$g7} {$this->galatTerakhir}");
        $mr->update(['status' => 'rejected', 'approval_note' => 'Kurang rinci C10', 'approved_by' => $ustadz->id]);
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/laporan-bulanan/' . $mr->id);
        [$k2] = $this->web($fadil, 'POST', '/santri/laporan-bulanan/' . $mr->id, ['achievement' => 'Pencapaian rinci C10', 'submit' => '0']);
        $s2 = $mr->fresh()->status;
        [$k3] = $this->web($fadil, 'POST', '/santri/laporan-bulanan', $isiLap + ['bulan' => '2026-11', 'submit' => '0']);
        $nov = MonthlyReport::where('user_id', $fadil->id)->where('month', 11)->first();
        [$k4] = $this->web($gita, 'GET', '/santri/laporan-bulanan/' . $nov->id);
        [$k5] = $this->web($fadil, 'DELETE', '/santri/laporan-bulanan/' . $nov->id);
        [$k6, , , , $t6] = $this->web($fadil, 'GET', '/santri/laporan-bulanan/unduh?tahun=2026');
        $g6 = $this->galat();
        $this->cek($k1 === 200 && str_contains($h1, 'Kurang rinci C10') && str_contains($h1, 'Simpan draft') && $k2 === 302 && $s2 === 'draft' && $k3 === 302 && $nov
            && $k4 === 404 && $k5 === 302 && ! MonthlyReport::whereKey($nov->id)->exists() && $k6 === 200 && str_contains($t6, 'pdf'),
            '4.2 Ditolak ustadz: catatan tampil & bisa diperbaiki (kembali draft); laporan santri lain 404; hapus draft; PDF', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6} {$s2} {$g6} {$this->galatTerakhir}");

        // ---------- 5. Ngaji & Al-Qur'an ----------
        $this->line("<comment>-- 5. Mutaba'ah ngaji & Al-Qur'an --</comment>");
        $siapkanQuran = function () {
            Cache::put('quran:surah_list', [['number' => 1, 'name' => 'الفاتحة', 'englishName' => 'Al-Faatiha', 'englishNameTranslation' => 'The Opening', 'numberOfAyahs' => 7, 'revelationType' => 'Meccan']], 600);
            Cache::put('quran:surah:1:audio_', [
                ['number' => 1, 'name' => 'الفاتحة', 'englishName' => 'Al-Faatiha', 'englishNameTranslation' => 'The Opening', 'numberOfAyahs' => 7, 'revelationType' => 'Meccan',
                    'ayahs' => [['number' => 1, 'numberInSurah' => 1, 'juz' => 1, 'page' => 1, 'text' => 'بِسْمِ ٱللَّهِ ٱلرَّحْمَٰنِ ٱلرَّحِيمِ']]],
                ['ayahs' => [['text' => 'Dengan nama Allah Yang Maha Pengasih lagi Maha Penyayang (uji C10).']]],
            ], 600);
        };
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/ngaji');
        [$k2, , , , $t2] = $this->web($fadil, 'GET', '/santri/ngaji/unduh');
        $g2 = $this->galat();
        $siapkanQuran(); // cache uji dikosongkan sesudah setiap permintaan
        [$k3, $h3] = $this->web($fadil, 'GET', '/santri/quran');
        $siapkanQuran();
        [$k4, $h4] = $this->web($fadil, 'GET', '/santri/quran/1');
        [$k5] = $this->web($fadil, 'GET', '/santri/quran/115');
        $this->cek($k1 === 200 && str_contains($h1, 'Jilid 2') && str_contains($h1, 'Hal. 15') && str_contains($h1, 'Lancar C10') && str_contains($h1, 'Ustadz C10') && $k2 === 200 && str_contains($t2, 'pdf')
            && $k3 === 200 && str_contains($h3, 'Al-Faatiha') && $k4 === 200 && str_contains($h4, 'Maha Penyayang (uji C10)') && $k5 === 404,
            "5.1 Mutaba'ah: posisi terakhir & halaman berikutnya, riwayat (nilai, ustadz), PDF; daftar surah & baca surah dengan terjemahan", "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} {$g2} {$this->galatTerakhir}");

        // ---------- 6. Catatan, jadwal, prestasi ----------
        $this->line('<comment>-- 6. Catatan ustadz, jadwal & undangan, prestasi --</comment>');
        $n1 = Note::create(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'created_by' => $ustadz->id, 'type' => 'praise', 'title' => 'Hafalan bagus C10', 'note' => 'Pertahankan C10', 'is_read' => false]);
        $ng = Note::create(['company_id' => $tpq->id, 'user_id' => $gita->id, 'created_by' => $ustadz->id, 'type' => 'general', 'title' => 'Catatan Gita C10', 'note' => 'Untuk Gita C10', 'is_read' => false]);
        $b1 = (int) ($this->menu($fadil)['Catatan Ustadz']['badge'] ?? -1);
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/catatan');
        [$k2, $h2] = $this->web($fadil, 'GET', '/santri/catatan/' . $n1->id);
        [$k3] = $this->web($fadil, 'GET', '/santri/catatan/' . $ng->id);
        $this->cek($b1 === 1 && $k1 === 200 && str_contains($h1, 'Hafalan bagus C10') && ! str_contains($h1, 'Catatan Gita C10') && $k2 === 200 && str_contains($h2, 'Pertahankan C10')
            && str_contains($h2, 'Ustadz C10') && $n1->fresh()->is_read === true && $k3 === 404 && (int) ($this->menu($fadil)['Catatan Ustadz']['badge'] ?? -1) === 0,
            '6.1 Catatan ustadz: milik sendiri (lencana menu), buka = dibaca, catatan santri lain 404', "{$b1} {$k1}/{$k2}/{$k3}");
        $jadwal = fn (string $judul, string $mulai) => Schedule::create(['company_id' => $tpq->id, 'user_id' => $ustadz->id, 'created_by' => $ustadz->id, 'title' => $judul,
            'description' => 'Deskripsi ' . $judul, 'type' => 'meeting', 'start_datetime' => $mulai, 'end_datetime' => Carbon::parse($mulai)->addHour()->format('Y-m-d H:i:s'),
            'status' => 'upcoming', 'is_recurring' => false, 'is_task_duty' => false]);
        $kajian = $jadwal('Kajian Ahad C10', '2026-12-27 08:00:00');
        ScheduleParticipant::create(['schedule_id' => $kajian->id, 'user_id' => $fadil->id, 'status' => 'invited']);
        ScheduleParticipant::create(['schedule_id' => $kajian->id, 'user_id' => $gita->id, 'status' => 'invited']);
        $lalu = $jadwal('Kajian lalu C10', '2026-12-07 08:00:00');
        ScheduleParticipant::create(['schedule_id' => $lalu->id, 'user_id' => $fadil->id, 'status' => 'invited']);
        $lain = $jadwal('Rapat ustadz C10', '2026-12-28 08:00:00');
        $b1 = (int) ($this->menu($fadil)['Jadwal & Undangan']['badge'] ?? -1);
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/jadwal');
        [$k2, $h2] = $this->web($fadil, 'GET', '/santri/jadwal/' . $kajian->id);
        [$k3] = $this->web($fadil, 'POST', '/santri/jadwal/' . $kajian->id . '/jawab', ['status' => 'declined']);
        $g3 = $this->kunciGalat();
        [$k4] = $this->web($fadil, 'POST', '/santri/jadwal/' . $kajian->id . '/jawab', ['status' => 'accepted', 'note' => 'Insya Allah C10']);
        $sp = ScheduleParticipant::where('schedule_id', $kajian->id)->where('user_id', $fadil->id)->first();
        [$k5] = $this->web($fadil, 'POST', '/santri/jadwal/' . $lalu->id . '/jawab', ['status' => 'accepted']);
        $g5 = $this->galat();
        [$k6] = $this->web($fadil, 'GET', '/santri/jadwal/' . $lain->id);
        [$k7, $h7] = $this->web($fadil, 'GET', '/santri/jadwal?lihat=semua');
        $this->cek($b1 === 1 && $k1 === 200 && str_contains($h1, 'Kajian Ahad C10') && ! str_contains($h1, 'Kajian lalu C10') && ! str_contains($h1, 'Rapat ustadz C10')
            && $k2 === 200 && str_contains($h2, 'Gita C10') && str_contains($h2, 'Saya hadir') && $k3 === 302 && in_array('note', $g3, true)
            && $k4 === 302 && $sp->status === 'accepted' && $sp->note === 'Insya Allah C10' && $k5 === 302 && str_contains($g5, 'sudah lewat')
            && ScheduleParticipant::where('schedule_id', $lalu->id)->value('status') === 'invited' && $k6 === 404 && $k7 === 200 && str_contains($h7, 'Kajian lalu C10'),
            '6.2 Jadwal: undangan (lencana), peserta, tidak hadir wajib alasan, hadir, jadwal lewat ditolak, jadwal tanpa saya 404, lihat semua',
            "{$b1} {$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7} " . implode(',', $g3) . " {$g5} {$this->galatTerakhir}");
        PerformanceScore::create(['company_id' => $tpq->id, 'user_id' => $fadil->id, 'year' => 2026, 'month' => 11, 'total_targets' => 20, 'targets_achieved' => 17, 'achievement_rate' => 85, 'final_score' => 84.5]);
        PerformanceScore::create(['company_id' => $tpq->id, 'user_id' => $gita->id, 'year' => 2026, 'month' => 11, 'total_targets' => 20, 'targets_achieved' => 19, 'achievement_rate' => 95, 'final_score' => 93]);
        [$k1, $h1] = $this->web($fadil, 'GET', '/santri/prestasi?tahun=2026');
        $this->cek($k1 === 200 && str_contains($h1, '84.5') && str_contains($h1, 'Posisi saya: 2') && str_contains($h1, 'Gita C10'), '6.3 Prestasi: nilai per bulan & peringkat santri', "{$k1} {$this->galatTerakhir}");

        // ---------- 7. Menu & akses ----------
        $this->line('<comment>-- 7. Menu & akses --</comment>');
        $menu = array_keys($this->menu($fadil));
        [$k1] = $this->web($ustadz, 'GET', '/santri');
        [$k2, $h2] = $this->web($fadil, 'GET', '/aplikasi');
        [$k3] = $this->web($fadil, 'GET', '/pondok');
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k4] = $this->web($fadil, 'GET', '/santri/izin');
        CompanySubscription::where('company_id', $tpq->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $this->cek(! array_diff(['Beranda', 'Kehadiran', 'Jadwal Sholat', "Mutaba'ah Ngaji", "Al-Qur'an", 'Izin', 'Laporan Harian', 'Laporan Bulanan', 'Catatan Ustadz',
            'Jadwal & Undangan', 'Prestasi', 'Hari Libur'], $menu) && TenantMenu::untuk($fadil->fresh()) === [] && $k1 === 302 && $k2 === 200 && str_contains($h2, route('santri.web.home'))
            && $k3 === 302 && $k4 === 402,
            '7.1 Menu santri lengkap; ustadz dialihkan dari web santri; halaman "aplikasi HP" punya tombol web santri; santri tidak bisa membuka web ustadz; langganan habis 402',
            "{$k1}/{$k2}/{$k3}/{$k4} " . implode(',', $menu));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c10');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c10-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C10',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c10-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c10'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.10', 'HTTP_REFERER' => url('/santri')]));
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
