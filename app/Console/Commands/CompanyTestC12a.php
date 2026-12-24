<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Schedule;
use App\Models\ScheduleParticipant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\FaceMatch;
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
 * Tahap C12a: uji keamanan API -
 *   1. scan wajah dicocokkan di server (/mark-face santri & karyawan), data wajah tidak dikirim ke aplikasi baru,
 *      masa peralihan (aplikasi lama tetap jalan) dan sesudahnya (FACE_LEGACY_EMBEDDING=false).
 *   2. JSON jadwal santri & ustadz hanya memuat data ringkas orang (tanpa email / HP).
 *
 *   php artisan company:test-c12a        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC12a extends Command
{
    protected $signature = 'company:test-c12a';

    protected $description = 'Tahap C12a: uji pencocokan wajah di server & data peserta jadwal (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'schedules', 'schedule_participants',
        'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C12a: wajah dicocokkan di server & data peserta jadwal ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $ada = Route::has('c12a.face.santri') && Route::has('c12a.face.employee');
        $mw = Route::getRoutes()->getByName('c12a.face.santri')?->gatherMiddleware() ?? [];
        $this->cek($ada && in_array('auth:sanctum', $mw, true) && in_array(\App\Http\Middleware\CheckSubscription::class, $mw, true),
            'Route mark-face (santri & karyawan) terdaftar dengan penjaga login, peran & langganan', implode(', ', $mw));
        $this->cek(abs((float) config('face.threshold') - 0.85) < 1e-9 && config('face.legacy_embedding') === true && class_exists(FaceMatch::class),
            'Pengaturan wajah: ambang 0,85 (sama dengan aplikasi), masa peralihan aktif secara bawaan', json_encode(config('face')));
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfig = [config('cache.default'), config('cache.limiter'), config('face.legacy_embedding')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));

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
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1], 'face.legacy_embedding' => $konfig[2]]);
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
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:15', $tz)); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C12a Bulanan', 'slug' => 'uji-c12a-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C12a', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250]);
        $tpq = $this->lembaga('UJI C12a TPQ', 'pesantren');
        $tpqLain = $this->lembaga('UJI C12a TPQ Lain', 'pesantren');
        $pt = $this->lembaga('UJI C12a PT', 'company');
        $ptLain = $this->lembaga('UJI C12a PT Lain', 'company');
        foreach ([$tpq, $tpqLain, $pt, $ptLain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        [$vA, $vB, $vF, $vE, $vG] = [$this->vektor(0.37, 1.0), $this->vektor(0.91, 0.2), $this->vektor(1.3, 2.4), $this->vektor(0.23, 2.0), $this->vektor(0.61, 3.1)];
        $ust = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C12a', ['email' => 'ustadz-rahasia-c12a@uji.test', 'phone' => '081277770001']);
        $andi = $this->buatUser($tpq->id, 'santri', 'Andi Wajah C12a', ['face_embedding' => $this->csv($vA), 'email' => 'andi-rahasia-c12a@uji.test', 'phone' => '081277770002']);
        $budi = $this->buatUser($tpq->id, 'santri', 'Budi Wajah C12a', ['face_embedding' => $this->csv($vB), 'email' => 'budi-rahasia-c12a@uji.test', 'phone' => '081277770003']);
        $tanpa = $this->buatUser($tpq->id, 'santri', 'Citra Tanpa Wajah C12a');
        $this->buatUser($tpqLain->id, 'santri', 'Santri Pondok Lain C12a', ['face_embedding' => $this->csv($vF)]);
        $hr = $this->buatUser($pt->id, 'hr', 'HR C12a');
        $eko = $this->buatUser($pt->id, 'employee', 'Eko Wajah C12a', ['face_embedding' => $this->csv($vE)]);
        $this->buatUser($ptLain->id, 'employee', 'Karyawan PT Lain C12a', ['face_embedding' => $this->csv($vG)]);
        $di = ['latitude' => '-7.5600100', 'longitude' => '110.8200100'];
        $jauh = ['latitude' => '-7.6000000', 'longitude' => '110.9000000'];

        // ---------- 1. Rumus ----------
        $this->line('<comment>-- 1. Rumus pencocokan (sama dengan aplikasi) --</comment>');
        $dekat = FaceMatch::cari($this->goyang($vA), [$andi->id => $this->csv($vA), $budi->id => $this->csv($vB)]);
        $asing = FaceMatch::cari($vF, [$andi->id => $this->csv($vA), $budi->id => $this->csv($vB)]);
        $skala = FaceMatch::cari(array_map(fn ($x) => $x * 37.5, $vA), [$andi->id => $this->csv($vA)]);
        $this->cek($dekat['cocok'] && $dekat['id'] === (int) $andi->id && $dekat['distance'] < 0.2 && ! $asing['cocok'] && $asing['distance'] > 0.85
            && $skala['cocok'] && $skala['distance'] < 0.0001 && FaceMatch::parse('abc,1') === [] && count(FaceMatch::parse('[' . $this->csv($vA) . ']')) === 192,
            '1.1 Jarak Euclid sesudah normalisasi: wajah sama cocok (skala berbeda tetap cocok), wajah lain > 0,85 ditolak, data rusak ditolak',
            json_encode([$dekat, $asing, $skala]));

        // ---------- 2. Daftar hari ini ----------
        $this->newLine();
        $this->line('<comment>-- 2. Daftar santri / karyawan hari ini --</comment>');
        [$k1, $j1] = $this->api($ust, 'GET', '/api/pesantren/attendances/santri');
        [$k2, $j2] = $this->api($ust, 'GET', '/api/pesantren/attendances/santri', [], ['X-Face-Match' => 'server']);
        [$k3, $j3] = $this->api($hr, 'GET', '/api/company/hr/attendances/employees', [], ['X-Face-Match' => 'server']);
        $lama = collect($j1['data']['santri'] ?? [])->keyBy('id');
        $baru = collect($j2['data']['santri'] ?? [])->keyBy('id');
        $hrBaru = collect($j3['data']['employees'] ?? [])->keyBy('id');
        $this->cek($k1 === 200 && ! empty($lama[$andi->id]['face_embedding']) && $k2 === 200 && $baru->count() === 3
            && $baru->every(fn ($s) => $s['face_embedding'] === null) && $baru[$andi->id]['has_face'] === true && $baru[$tanpa->id]['has_face'] === false
            && $k3 === 200 && $hrBaru[$eko->id]['face_embedding'] === null && $hrBaru[$eko->id]['has_face'] === true,
            '2.1 Aplikasi lama masih menerima data wajah (masa peralihan); aplikasi baru (X-Face-Match: server) tidak, "sudah daftar wajah" tetap ada',
            "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Tandai santri dengan wajah ----------
        $this->newLine();
        $this->line('<comment>-- 3. Ustadz: tandai santri dengan wajah (dicocokkan server) --</comment>');
        [$k1, $j1] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vA))] + $di);
        $a = Attendance::where('user_id', $andi->id)->whereDate('date', '2026-12-21')->first();
        Carbon::setTestNow(Carbon::parse('2026-12-21 16:00', $tz));
        [$k2, $j2] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vA, 0.03))] + $di);
        [$k3, $j3] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vA))] + $di);
        $this->cek($k1 === 200 && ($j1['status'] ?? null) === true && ($j1['match']['user_id'] ?? 0) === (int) $andi->id && ($j1['data']['action'] ?? '') === 'checkin'
            && ($j1['data']['late_minutes'] ?? -1) === 15 && $a && $a->face_verified && (int) $a->marked_by === (int) $ust->id
            && $k2 === 200 && ($j2['data']['action'] ?? '') === 'checkout' && ($j2['data']['early_leave_minutes'] ?? -1) === 60 && $a->fresh()->time_out
            && $k3 === 422 && ($j3['code'] ?? '') === 'WAJAH_TIDAK_DIKENAL',
            '3.1 Wajah Andi: masuk 08:15 (telat 15) lalu pulang 16:00 (cepat 60), tercatat cocok wajah oleh ustadz; sesudah pulang tidak dicari lagi',
            "{$k1}/{$k2}/{$k3} " . json_encode($j1['match'] ?? $j1['message'] ?? null));

        [$k1, $j1] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($vF)] + $di);
        [$k2, $j2] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->vektor(2.9, 0.7))] + $di);
        [$k3, $j3] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => 'abc,def'] + $di);
        [$k4, $j4] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vB))] + $jauh);
        [$k5] = $this->api($andi, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vB))] + $di);
        $this->cek($k1 === 422 && ($j1['code'] ?? '') === 'WAJAH_TIDAK_DIKENAL' && $k2 === 422 && ($j2['code'] ?? '') === 'WAJAH_TIDAK_DIKENAL'
            && $k3 === 422 && ($j3['code'] ?? '') === 'DATA_WAJAH_RUSAK' && $k4 === 422 && str_contains((string) ($j4['message'] ?? ''), 'luar radius')
            && in_array($k5, [401, 403], true) && ! Attendance::where('user_id', $budi->id)->exists(),
            '3.2 Ditolak: wajah santri pondok lain, wajah tak dikenal, data kamera rusak, ustadz di luar radius, akun santri; Budi belum tercatat',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        // ---------- 4. HR ----------
        $this->newLine();
        $this->line('<comment>-- 4. HR: tandai karyawan dengan wajah --</comment>');
        [$k1, $j1] = $this->api($hr, 'POST', '/api/company/hr/attendances/employees/mark-face', ['face_embedding' => $this->csv($this->goyang($vE))] + $di);
        [$k2, $j2] = $this->api($hr, 'POST', '/api/company/hr/attendances/employees/mark-face', ['face_embedding' => $this->csv($vG)] + $di);
        $e = Attendance::where('user_id', $eko->id)->whereDate('date', '2026-12-21')->first();
        $this->cek($k1 === 200 && ($j1['match']['user_id'] ?? 0) === (int) $eko->id && ($j1['data']['action'] ?? '') === 'checkin' && $e && $e->face_verified
            && $k2 === 422 && ($j2['code'] ?? '') === 'WAJAH_TIDAK_DIKENAL',
            '4.1 HR: wajah Eko dikenali & masuk tercatat cocok wajah; wajah karyawan perusahaan lain tidak dikenali', "{$k1}/{$k2} " . json_encode($j1['match'] ?? $j1['message'] ?? null));

        // ---------- 5. Sesudah masa peralihan ----------
        $this->newLine();
        $this->line('<comment>-- 5. Sesudah masa peralihan (FACE_LEGACY_EMBEDDING=false) --</comment>');
        config(['face.legacy_embedding' => false]);
        [$k1, $j1] = $this->api($ust, 'GET', '/api/pesantren/attendances/santri');
        [$k2, $j2] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark', ['santri_id' => $budi->id, 'action' => 'checkin'] + $di);
        [$k3, $j3] = $this->api($hr, 'POST', '/api/company/hr/attendances/employees/mark', ['employee_id' => $eko->id, 'action' => 'checkout'] + $di);
        [$k4, $j4] = $this->api($ust, 'POST', '/api/pesantren/attendances/santri/mark-face', ['face_embedding' => $this->csv($this->goyang($vB))] + $di);
        [$k5, $j5] = $this->api($hr, 'GET', '/api/company/hr/attendances/employees');
        config(['face.legacy_embedding' => true]);
        $this->cek($k1 === 200 && collect($j1['data']['santri'] ?? [])->every(fn ($s) => $s['face_embedding'] === null)
            && $k2 === 422 && ($j2['code'] ?? '') === 'PERBARUI_APLIKASI' && $k3 === 422 && ($j3['code'] ?? '') === 'PERBARUI_APLIKASI'
            && $k4 === 200 && ($j4['match']['user_id'] ?? 0) === (int) $budi->id && Attendance::where('user_id', $budi->id)->value('face_verified')
            && $k5 === 200 && collect($j5['data']['employees'] ?? [])->every(fn ($s) => $s['face_embedding'] === null) && ! $e->fresh()->time_out,
            '5.1 Data wajah tidak dikirim ke aplikasi mana pun; tombol tandai lama ditolak "perbarui aplikasi"; scan wajah lewat server tetap jalan',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        // ---------- 6. Jadwal ----------
        $this->newLine();
        $this->line('<comment>-- 6. Data peserta jadwal --</comment>');
        $j = Schedule::create(['company_id' => $tpq->id, 'user_id' => $ust->id, 'created_by' => $ust->id, 'title' => 'Kajian C12a', 'type' => 'meeting',
            'start_datetime' => '2026-12-22 19:00', 'status' => 'upcoming']);
        foreach ([$andi, $budi] as $p) {
            ScheduleParticipant::create(['schedule_id' => $j->id, 'user_id' => $p->id, 'status' => 'invited']);
        }
        $rahasia = ['ustadz-rahasia-c12a@uji.test', 'andi-rahasia-c12a@uji.test', 'budi-rahasia-c12a@uji.test', '081277770001', '081277770002', '081277770003', 'face_embedding', 'password'];
        $hasil = [];
        foreach ([[$budi, '/api/pesantren/santri/schedules'], [$budi, '/api/pesantren/santri/schedules/today'], [$budi, '/api/pesantren/santri/schedules/' . $j->id],
            [$budi, '/api/pesantren/santri/schedules/invitations'], [$ust, '/api/pesantren/schedules'], [$ust, '/api/pesantren/schedules/' . $j->id],
            [$ust, '/api/pesantren/schedules/' . $j->id . '/participants']] as [$u, $url]) {
            Carbon::setTestNow(Carbon::parse('2026-12-22 08:00', $tz));
            [$k, , $teks] = $this->api($u, 'GET', $url);
            $bocor = array_values(array_filter($rahasia, fn ($r) => str_contains($teks, $r)));
            $hasil[] = $url . ' ' . $k . ($bocor ? ' BOCOR:' . implode('|', $bocor) : '') . (str_contains($url, 'invitations') || str_contains($teks, 'Andi Wajah C12a') ? '' : ' TANPA-NAMA');
        }
        $ok = collect($hasil)->every(fn ($h) => preg_match('/ 200$/', $h) === 1);
        $this->cek($ok, '6.1 Jadwal santri (daftar, hari ini, detail, undangan) & jadwal ustadz (daftar, detail, peserta): nama peserta tampil, email / HP / data wajah tidak',
            implode(' ; ', array_filter($hasil, fn ($h) => preg_match('/ 200$/', $h) !== 1)));
    }

    // ---------------------------------------------------------------- pembantu

    /** Vektor 192 angka yang berbeda-beda per (a, b). @return array<int, float> */
    private function vektor(float $a, float $b): array
    {
        $v = [];
        for ($i = 0; $i < 192; $i++) {
            $v[] = round(sin($i * $a + $b) + 0.35 * cos($i * $a * 2.3 + $b * 1.7), 6);
        }

        return $v;
    }

    /** Wajah yang sama dari kamera (sedikit berbeda). */
    private function goyang(array $v, float $besar = 0.02): array
    {
        return array_map(fn ($x, $i) => round($x * 1.08 + $besar * sin($i * 7.1), 6), $v, array_keys($v));
    }

    private function csv(array $v): string
    {
        return implode(',', array_map(fn ($x) => number_format($x, 6, '.', ''), $v));
    }

    /** @return array{0: int, 1: array, 2: string} */
    private function api(User $u, string $metode, string $url, array $isi = [], array $header = []): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c12a')->plainTextToken;
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.12', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        foreach ($header as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();
        $teks = (string) $res->getContent();
        $json = json_decode($teks, true);

        return [$res->getStatusCode(), is_array($json) ? $json : [], $teks];
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c12a-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C12a',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c12a-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c12a'),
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
