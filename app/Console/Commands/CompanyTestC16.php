<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Shift;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\AttendanceRuleService;
use App\Support\CompanySettings;
use App\Support\JamKerja;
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
use Throwable;

/**
 * Tahap C16: jam kerja per hari (mis. Sabtu 08:00-12:00) untuk perusahaan & pondok / TPQ.
 *
 *   php artisan company:test-c16        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC16 extends Command
{
    protected $signature = 'company:test-c16';

    protected $description = 'Tahap C16: uji jam kerja per hari (perusahaan, pondok / TPQ, API & web; data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C16: jam kerja per hari ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('companies', 'work_hours'), 'Kolom companies.work_hours ada');
        $rute = [];
        foreach ([['GET', '/api/company/hr/attendances/work-hours', 'JamKerjaController@show'], ['PUT', '/api/company/hr/attendances/work-hours', 'JamKerjaController@update'],
            ['GET', '/api/pesantren/attendances/work-hours', 'JamKerjaController@show'], ['PUT', '/api/pesantren/attendances/work-hours', 'JamKerjaController@update'],
            ['PUT', '/hr/pengaturan/jam-per-hari', 'JamKerjaWebController@simpan'], ['PUT', '/pondok/pengaturan/jam-per-hari', 'JamKerjaWebController@simpan']] as [$m, $u, $aksi]) {
            try {
                $r = Route::getRoutes()->match(Request::create($u, $m));
                if (! str_contains((string) $r->getActionName(), $aksi)) {
                    $rute[] = "{$m} {$u} -> " . $r->getActionName();
                }
            } catch (Throwable $e) {
                $rute[] = "{$m} {$u} tidak ada";
            }
        }
        $this->cek(! $rute, 'Route API (HR & ustadz) dan web (HR & pondok) jam per hari terdaftar', implode(' | ', $rute));
        $lama = [];
        foreach (['Services/AttendanceRuleService.php' => ['$shift ? $shift->start_time : $company->time_in', '$shift ? $shift->end_time : $company->time_out'],
            'Http/Controllers/Api/HrCompany/HrCompanyAttendanceController.php' => ['$shift ? $shift->start_time : $company->time_in', '$shift ? $shift->end_time : $company->time_out'],
            'Http/Controllers/Api/Ustadz/PesantrenUstadzAttendanceController.php' => ["Carbon::parse($" . "today . ' ' . $" . "company->time_in)", "Carbon::parse($" . "today . ' ' . $" . "company->time_out)", '= $company->time_in;'],
            'Http/Controllers/Web/Pondok/PondokAbsenWebController.php' => ["Carbon::parse($" . "hari . ' ' . $" . "c->time_in)"]] as $f => $daftar) {
            $kode = (string) @file_get_contents(app_path($f));
            foreach ($daftar as $x) {
                if ($kode === '' || str_contains($kode, $x)) {
                    $lama[] = basename($f) . ': ' . $x;
                }
            }
        }
        $kodeS = (string) @file_get_contents(app_path('Http/Controllers/Api/Santri/SantriAttendanceController.php'));
        $bersihS = preg_replace('~^\s*//.*$~m', '', $kodeS);
        if (! str_contains($kodeS, 'JamKerja::waktuMasuk') || ! str_contains($kodeS, 'JamKerja::waktuPulang') || str_contains((string) $bersihS, "' ' . $" . "company->time_")) {
            $lama[] = 'SantriAttendanceController belum memakai jam per hari';
        }
        $this->cek(! $lama, 'Semua penghitung absen (karyawan, HR tandai, ustadz, santri, web pondok) memakai jam per hari', implode(' | ', $lama));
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
        // Jumat 25 Des 2026, Sabtu 26 Des 2026
        $jumat = '2026-12-25';
        $sabtu = '2026-12-26';
        Carbon::setTestNow(Carbon::parse($jumat . ' 09:00', config('app.timezone')));
        $plan = SubscriptionPlan::create(['name' => 'UJI C16 Bulanan', 'slug' => 'uji-c16-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C16', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 254]);
        $pt = $this->lembaga('UJI C16 PT', 'company');
        $tpq = $this->lembaga('UJI C16 TPQ', 'pesantren');
        foreach ([$pt, $tpq] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $hr = $this->buatUser($pt->id, 'hr', 'HR C16');
        $karyawan = $this->buatUser($pt->id, 'employee', 'Karyawan C16');
        $ust = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C16');
        $santri = $this->buatUser($tpq->id, 'santri', 'Santri C16');

        // ---------- 1. Simpan & baca ----------
        $this->line('<comment>-- 1. Simpan jam per hari --</comment>');
        $isi = [];
        foreach (range(1, 7) as $n) {
            $isi[] = ['day' => $n, 'is_work_day' => $n <= 6, 'time_in' => $n === 6 ? '08:00' : '', 'time_out' => $n === 6 ? '12:00' : ''];
        }
        [$s, $j] = $this->api($hr, 'PUT', '/api/company/hr/attendances/work-hours', ['days' => $isi]);
        $pt = $pt->fresh();
        $hariSabtu = collect($j['data']['days'] ?? [])->firstWhere('day', 6);
        $hariJumat = collect($j['data']['days'] ?? [])->firstWhere('day', 5);
        $this->cek($s === 200 && json_decode((string) $pt->work_hours, true) === ['6' => ['in' => '08:00', 'out' => '12:00']] && CompanySettings::workDays($pt) === [1, 2, 3, 4, 5, 6]
            && ($hariSabtu['custom'] ?? null) === true && ($hariSabtu['time_out'] ?? null) === '12:00' && ($hariJumat['time_out'] ?? null) === '17:00' && ($hariJumat['custom'] ?? null) === false,
            '1.1 HR (aplikasi) menyimpan Sabtu 08:00-12:00 + Sabtu jadi hari kerja; hari lain tetap 08:00-17:00 (hanya Sabtu disimpan)', "{$s} " . json_encode([$pt->work_hours, $hariSabtu]));
        [$s1, $j1] = $this->api($hr, 'PUT', '/api/company/hr/attendances/work-hours', ['days' => [['day' => 6, 'is_work_day' => true, 'time_in' => '08:00', 'time_out' => '']]]);
        [$s2] = $this->api($hr, 'PUT', '/api/company/hr/attendances/work-hours', ['days' => [['day' => 6, 'is_work_day' => false]]]);
        [$s3] = $this->api($hr, 'PUT', '/api/company/hr/attendances/work-hours', ['days' => [['day' => 9, 'is_work_day' => true]]]);
        [$s4] = $this->api($hr, 'PUT', '/api/company/hr/attendances/work-hours', ['days' => [['day' => 6, 'is_work_day' => true, 'time_in' => '25:00', 'time_out' => '12:00']]]);
        $this->cek($s1 === 422 && $s2 === 422 && $s3 === 422 && $s4 === 422 && str_contains((string) ($j1['message'] ?? ''), 'Sabtu')
            && json_decode((string) $pt->fresh()->work_hours, true) === ['6' => ['in' => '08:00', 'out' => '12:00']],
            '1.2 Isian salah ditolak (jam setengah, tanpa hari kerja, hari 9, jam 25:00) dan data lama tidak berubah', "{$s1} {$s2} {$s3} {$s4}");
        [$s] = $this->api($karyawan, 'GET', '/api/company/hr/attendances/work-hours');
        [$s2] = $this->api($santri, 'PUT', '/api/pesantren/attendances/work-hours', ['days' => $isi]);
        [$s3] = $this->api($ust, 'GET', '/api/company/hr/attendances/work-hours');
        $this->cek($s === 403 && $s2 === 403 && in_array($s3, [403, 401], true), '1.3 Karyawan, santri, dan ustadz (ke API HR) tidak bisa membuka / mengubah', "{$s} {$s2} {$s3}");

        // ---------- 2. Perhitungan karyawan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Perhitungan absen karyawan --</comment>');
        $rules = app(AttendanceRuleService::class);
        $kosong = collect();
        $out = $rules->scheduledOut(null, $pt, $sabtu);
        $pulang12 = $rules->calcEarlyLeave(null, $pt, Carbon::parse($sabtu . ' 12:00'), $sabtu, $kosong);
        $pulang12J = $rules->calcEarlyLeave(null, $pt, Carbon::parse($jumat . ' 12:00'), $jumat, $kosong);
        $telat = $rules->calcLate(null, $pt, Carbon::parse($sabtu . ' 08:10'), $sabtu, $kosong);
        $this->cek($out && $out->format('Y-m-d H:i') === $sabtu . ' 12:00' && $pulang12['early_leave_minutes'] === 0 && $pulang12J['early_leave_minutes'] === 300 && $telat['late_minutes'] === 10,
            '2.1 Tanpa shift: Sabtu pulang 12:00 = tidak pulang cepat; Jumat pulang 12:00 = pulang cepat 300 menit; terlambat dihitung dari 08:00 Sabtu',
            json_encode([$out?->format('Y-m-d H:i'), $pulang12, $pulang12J['early_leave_minutes'], $telat['late_minutes']]));
        $bawaan = new Shift(['company_id' => $pt->id, 'name' => 'Bawaan', 'start_time' => '07:30:00', 'end_time' => '16:30:00', 'is_default' => true]);
        $malam = new Shift(['company_id' => $pt->id, 'name' => 'Malam', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_default' => false]);
        $bS = $rules->scheduledOut($bawaan, $pt, $sabtu);
        $bJ = $rules->scheduledOut($bawaan, $pt, $jumat);
        $mIn = $rules->scheduledIn($malam, $pt, $sabtu);
        $mOut = $rules->scheduledOut($malam, $pt, $sabtu);
        $this->cek($bS?->format('H:i') === '12:00' && $rules->scheduledIn($bawaan, $pt, $sabtu)?->format('H:i') === '08:00' && $bJ?->format('H:i') === '16:30'
            && $mIn?->format('Y-m-d H:i') === $sabtu . ' 22:00' && $mOut?->format('Y-m-d H:i') === '2026-12-27 06:00',
            '2.2 Shift bawaan perusahaan ikut jam Sabtu (08:00-12:00), hari lain jam shift; shift malam tetap 22:00-06:00 (besoknya)',
            json_encode([$bS?->format('H:i'), $bJ?->format('H:i'), $mIn?->format('Y-m-d H:i'), $mOut?->format('Y-m-d H:i')]));

        // ---------- 3. Pondok / TPQ ----------
        $this->newLine();
        $this->line('<comment>-- 3. Pondok / TPQ (ustadz & santri) --</comment>');
        $isiP = [];
        foreach (range(1, 7) as $n) {
            $isiP[] = ['day' => $n, 'is_work_day' => $n <= 6, 'time_in' => $n === 6 ? '07:30' : '', 'time_out' => $n === 6 ? '11:00' : ''];
        }
        [$s, $j] = $this->api($ust, 'PUT', '/api/pesantren/attendances/work-hours', ['days' => $isiP]);
        [$sg, $jg] = $this->api($ust, 'GET', '/api/pesantren/attendances/work-hours');
        $tpq = $tpq->fresh();
        $this->cek($s === 200 && $sg === 200 && (collect($jg['data']['days'] ?? [])->firstWhere('day', 6)['time_out'] ?? null) === '11:00'
            && JamKerja::pulang($tpq, $sabtu) === '11:00:00' && JamKerja::pulang($tpq, $jumat) === '17:00:00' && JamKerja::masuk($pt, $sabtu) === '08:00:00',
            '3.1 Ustadz (aplikasi) menyimpan Sabtu 07:30-11:00; tidak mengubah perusahaan lain', "{$s} {$sg}");
        $titik = ['latitude' => '-7.5600000', 'longitude' => '110.8200000'];
        Carbon::setTestNow(Carbon::parse($sabtu . ' 07:40', config('app.timezone')));
        [$s1, $j1] = $this->api($ust, 'POST', '/api/pesantren/attendances/check-in', $titik);
        Carbon::setTestNow(Carbon::parse($sabtu . ' 11:00', config('app.timezone')));
        [$s2, $j2] = $this->api($ust, 'POST', '/api/pesantren/attendances/check-out', $titik);
        $a = Attendance::where('user_id', $ust->id)->whereDate('date', $sabtu)->first();
        $this->cek($s1 === 200 && $s2 === 200 && $a && (int) $a->late_minutes === 10 && (int) $a->early_leave_minutes === 0
            && substr((string) $a->scheduled_in, 0, 5) === '07:30' && substr((string) $a->scheduled_out, 0, 5) === '11:00',
            '3.2 Ustadz Sabtu: masuk 07:40 = terlambat 10 menit (dari 07:30), pulang 11:00 = tidak pulang cepat; jadwal tersimpan 07:30-11:00',
            "{$s1} {$s2} " . json_encode($a?->only(['late_minutes', 'early_leave_minutes', 'scheduled_in', 'scheduled_out'])) . ' ' . substr(json_encode([$j1['message'] ?? '', $j2['message'] ?? '']), 0, 200));
        $mIn = JamKerja::waktuMasuk($tpq, $sabtu);
        $mOut = JamKerja::waktuPulang($tpq, $sabtu);
        $this->cek($mIn?->format('Y-m-d H:i') === $sabtu . ' 07:30' && $mOut?->format('Y-m-d H:i') === $sabtu . ' 11:00' && JamKerja::waktuPulang($tpq, $jumat)?->format('H:i') === '17:00',
            '3.3 Jadwal santri & tandai santri (aplikasi ustadz / web pondok) memakai jam yang sama');

        // ---------- 4. Web ----------
        $this->newLine();
        $this->line('<comment>-- 4. Web HR & pondok --</comment>');
        [$s, $isiHtml] = $this->web($hr, 'GET', '/hr/pengaturan/absensi');
        [$s2, $isiP2] = $this->web($ust, 'GET', '/pondok/pengaturan');
        $this->cek($s === 200 && str_contains($isiHtml, 'Jam kerja per hari') && str_contains($isiHtml, 'name="pulang[6]"') && str_contains($isiHtml, 'value="12:00"')
            && $s2 === 200 && str_contains($isiP2, 'Jam kerja per hari') && str_contains($isiP2, 'value="11:00"'),
            '4.1 Halaman web HR "Lokasi & Jam Absen" dan web pondok "Pengaturan" menampilkan kartu Jam kerja per hari', "{$s} {$s2}");
        $form = ['kerja' => ['1', '2', '3', '4', '5', '6'], 'masuk' => [5 => '08:00', 6 => '08:00'], 'pulang' => [5 => '11:30', 6 => '12:00']];
        [$s, , $ke] = $this->web($hr, 'PUT', '/hr/pengaturan/jam-per-hari', $form);
        $pesan = (string) $this->flash('success');
        $this->cek($s === 302 && json_decode((string) $pt->fresh()->work_hours, true) === ['5' => ['in' => '08:00', 'out' => '11:30'], '6' => ['in' => '08:00', 'out' => '12:00']]
            && str_contains($pesan, 'Jum 08:00-11:30'),
            '4.2 Web HR menyimpan (Jumat 08:00-11:30, Sabtu 08:00-12:00); pesan berisi ringkasan', "{$s} {$pesan}");
        [$s] = $this->web($hr, 'PUT', '/hr/pengaturan/jam-per-hari', ['kerja' => ['6'], 'masuk' => [6 => '08:00'], 'pulang' => [6 => '']]);
        $err = (string) $this->flash('error');
        [$s2] = $this->web($karyawan, 'PUT', '/hr/pengaturan/jam-per-hari', $form);
        [$s3] = $this->web($santri, 'PUT', '/pondok/pengaturan/jam-per-hari', $form);
        $this->cek($s === 302 && str_contains($err, 'Sabtu') && in_array($s2, [302, 403], true) && in_array($s3, [302, 403], true)
            && json_decode((string) $pt->fresh()->work_hours, true)['5']['out'] === '11:30' && JamKerja::pulang($tpq->fresh(), $sabtu) === '11:00:00',
            '4.3 Web: jam tidak lengkap ditolak; karyawan & santri tidak bisa menyimpan', "{$s} {$s2} {$s3} {$err}");
        [$s] = $this->web($ust, 'PUT', '/pondok/pengaturan/jam-per-hari', ['kerja' => ['1', '2', '3', '4', '5'], 'masuk' => [6 => ''], 'pulang' => [6 => '']]);
        $tpq = $tpq->fresh();
        $this->cek($s === 302 && $tpq->work_hours === null && CompanySettings::workDays($tpq) === [1, 2, 3, 4, 5] && JamKerja::pulang($tpq, $sabtu) === '17:00:00',
            '4.4 Web pondok: kosongkan jam & lepas Sabtu = kembali ke jam bawaan, Sabtu libur', "{$s} " . json_encode($tpq->work_hours));
    }

    /** @return array{0: int, 1: string, 2: string, 3: string, 4: string} status, isi, alamat redirect, jenis isi, nama file */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.16', 'HTTP_REFERER' => url('/hr/pengaturan/absensi')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', ''),
            (string) $res->headers->get('Content-Type', ''), (string) $res->headers->get('Content-Disposition', '')];
    }

    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->webFile($u, $metode, $url, $isi, []);
    }

    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** @return array{0: int, 1: array, 2: string, 3: string} */
    private function api(User $u, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c16')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.17', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $teks = (string) $res->getContent();
        $json = json_decode($teks, true);

        return [$res->getStatusCode(), is_array($json) ? $json : [], $teks, (string) $res->headers->get('Content-Type', '')];
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c16-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C16',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C16',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c16-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c16'),
        ])->save();

        return $u->fresh();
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
