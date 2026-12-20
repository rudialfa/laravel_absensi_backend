<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\CompanySubscription;
use App\Models\Hardware\DeviceType;
use App\Models\Shift;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Modules\NameCard\Services\QrCardService;
use App\Services\CompanyScan\ScanPolicy;
use App\Services\CompanyScan\StationService;
use App\Services\Hardware\InventoryService;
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
 * Tahap H3: uji absen company dengan scan QR kartu nama: stasiun & kunci, mati secara bawaan,
 * masuk / pulang otomatis (telat, pulang cepat, shift malam), scan ulang, antrean offline (batch),
 * kartu diganti / karyawan nonaktif / langganan habis / alat ditarik, batas absen HP, halaman HR, kios, superadmin.
 *
 *   php artisan company:test-h3        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Foto uji dihapus lagi.
 */
class CompanyTestH3 extends Command
{
    protected $signature = 'company:test-h3';

    protected $description = 'Tahap H3: uji absen scan QR kartu nama (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'attendances', 'shifts',
        'user_shift_overrides', 'employee_cards', 'company_scan_settings', 'company_scan_stations', 'company_scan_logs',
        'hardware_devices', 'hardware_assignments', 'hardware_device_logs', 'app_notifications', 'audit_logs'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    /** @var array<int, string> foto uji yang harus dihapus */
    private array $foto = [];

    private int $ujiCompany = 0;

    public function handle(): int
    {
        $this->info('=== Uji tahap H3: absen scan QR kartu nama ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasTable('company_scan_settings') && Schema::hasTable('company_scan_stations') && Schema::hasTable('company_scan_logs')
            && Schema::hasColumn('attendances', 'in_method') && Schema::hasColumn('attendances', 'out_station_id'), 'Tabel & kolom H3 ada (migrasi)');
        $this->cek(Route::has('company.scan.kiosk') && Route::has('company.scan.index') && Route::has('superadmin.scan.index') && Route::has('company.scan.api.scan'),
            'Route kios, HR, superadmin, dan API stasiun terdaftar');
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
            if ($this->ujiCompany) {
                $this->foto = array_merge($this->foto, DB::table('company_scan_logs')->where('company_id', $this->ujiCompany)->whereNotNull('photo')->pluck('photo')->all());
            }
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
        }
        $sisa = 0;
        foreach (array_unique($this->foto) as $f) {
            if ($f && str_starts_with($f, 'image/attendance/') && is_file(public_path($f))) {
                @unlink(public_path($f));
                $sisa += is_file(public_path($f)) ? 1 : 0;
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $this->cek($sisa === 0, 'Foto uji dari kios sudah dihapus');

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-15 07:50', $tz));
        $stasiun = app(StationService::class);
        $qr = app(QrCardService::class);

        $plan = SubscriptionPlan::create([
            'name' => 'UJI H3 Bulanan', 'slug' => 'uji-h3-' . Str::lower(Str::random(8)), 'description' => 'Paket uji H3', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 250,
        ]);
        $x = $this->lembaga('UJI H3 PT Scan', 'company');
        $y = $this->lembaga('UJI H3 PT Lain', 'company');
        $this->ujiCompany = (int) $x->id;
        $subX = CompanySubscription::create(['company_id' => $x->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        CompanySubscription::create(['company_id' => $y->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        $su = $this->buatUser(null, 'superadmin', 'Superadmin Uji H3');
        $hr = $this->buatUser($x->id, 'hr', 'HR Scan H3');
        $e1 = $this->buatUser($x->id, 'employee', 'Andi Scan', ['position' => 'Operator']);
        $e2 = $this->buatUser($x->id, 'employee', 'Budi Scan');
        $e3 = $this->buatUser($x->id, 'employee', 'Citra Scan');
        $eY = $this->buatUser($y->id, 'employee', 'Dedi PT Lain');
        $t1 = $qr->forEmployee($x->id, $e1->id)->token;
        $t2 = $qr->forEmployee($x->id, $e2->id)->token;
        $t3 = $qr->forEmployee($x->id, $e3->id)->token;
        $tY = $qr->forEmployee($y->id, $eY->id)->token;

        // ---------- 1. Stasiun & kunci ----------
        $this->line('<comment>-- 1. Stasiun & kunci --</comment>');
        [$kios, $kunci] = $stasiun->buat($x, 'Lobi uji', 'kiosk', null, $hr->id);
        $this->cek(str_starts_with($kunci, 'scn_') && strlen($kunci) === 44 && $kios->key_hash === hash('sha256', $kunci) && ! str_contains(json_encode($kios->toArray()), $kunci),
            '1.1 Kios dibuat: kunci acak 44 karakter, yang disimpan hanya hash-nya');
        [$k1, , $r1] = $this->web($hr, 'POST', '/absen-scan/stasiun', ['name' => 'Kios gudang']);
        [$k2] = $this->web($e1, 'GET', '/absen-scan');
        [$k3, $h3] = $this->web($hr, 'GET', '/absen-scan');
        $this->cek($k1 === 302 && ScanStation::where('company_id', $x->id)->count() === 2 && $k2 === 403 && $k3 === 200 && str_contains($h3, 'Absen scan kartu nama'),
            '1.2 HR membuat kios lewat web & membuka halaman absen scan; karyawan ditolak', "{$k1}/{$k2}/{$k3}");
        [$k1] = $this->api(null, 'GET', 'ping');
        [$k2] = $this->api('scn_salah' . str_repeat('x', 30), 'GET', 'ping');
        [$k3, $j3] = $this->api($kunci, 'GET', 'ping');
        $this->cek($k1 === 401 && $k2 === 401 && $k3 === 200 && ($j3['accepting'] ?? true) === false && ($j3['reason'] ?? '') === 'scan_mati'
            && ($j3['company'] ?? '') === 'UJI H3 PT Scan' && $kios->fresh()->last_seen_at !== null,
            '1.3 API tanpa kunci / kunci salah ditolak; ping kios: belum menerima scan (mati secara bawaan)', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Mati secara bawaan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Mati secara bawaan --</comment>');
        [$k1, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        $this->cek($k1 === 200 && ($j1['result'] ?? '') === 'ditolak' && ($j1['reason'] ?? '') === 'scan_mati' && Attendance::where('user_id', $e1->id)->doesntExist()
            && ScanPolicy::tolakAbsenHp($x, null) === null,
            '2.1 Sebelum HR mengaktifkan: scan ditolak, tidak ada absen tercatat, absen HP tetap bebas', (string) $k1);

        [$k1] = $this->web($hr, 'PUT', '/absen-scan/pengaturan', ['enabled' => 1, 'phone_mode' => 'dinas_luar', 'kiosk_photo' => 1, 'min_out_minutes' => 60]);
        $s = ScanSetting::where('company_id', $x->id)->first();
        $this->cek($k1 === 302 && $s && $s->enabled && $s->phone_mode === 'dinas_luar' && $s->kiosk_photo && $s->min_out_minutes === 60,
            '2.2 HR mengaktifkan absen scan (HP hanya dinas luar, foto kios, jeda pulang 60 menit)', (string) $k1);
        $tolak = ScanPolicy::tolakAbsenHp($x, null);
        [$k2, $j2] = $this->http($this->tok($e1), 'POST', '/api/company/employee/attendances/check-in',
            ['latitude' => -7.0, 'longitude' => 110.0, 'photo' => str_repeat('A', 200)]);
        $this->cek($tolak && $tolak->getStatusCode() === 422 && ScanPolicy::tolakAbsenHp($x, true) === null && ScanPolicy::tolakAbsenHp($y, null) === null
            && $k2 === 422 && ($j2['code'] ?? '') === 'scan_required' && Attendance::where('user_id', $e1->id)->doesntExist(),
            '2.3 Absen HP di kantor ditolak (wajib scan); dinas luar tetap boleh; perusahaan lain tidak terpengaruh', "{$k2}");

        // ---------- 3. Masuk ----------
        $this->newLine();
        $this->line('<comment>-- 3. Absen masuk --</comment>');
        [$k1, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => strtolower($t1), 'photo' => 'data:image/png;base64,' . self::PNG]);
        $a1 = Attendance::where('user_id', $e1->id)->first();
        $this->cek($k1 === 200 && ($j1['result'] ?? '') === 'masuk' && ($j1['employee']['name'] ?? '') === 'Andi Scan' && $a1 && $a1->time_in === '07:50:00'
            && $a1->status === 'on_time' && $a1->in_method === 'qr' && (int) $a1->in_station_id === (int) $kios->id && $a1->photo_in && is_file(public_path($a1->photo_in))
            && str_contains((string) $a1->note, 'Lobi uji'),
            '3.1 Scan pertama = MASUK 07:50 tepat waktu, cara absen qr + stasiun + foto kios tersimpan', (string) $k1);
        if ($a1?->photo_in) {
            $this->foto[] = $a1->photo_in;
        }
        Carbon::setTestNow(Carbon::parse('2026-12-15 07:55', $tz));
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:20', $tz));
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        $a2 = Attendance::where('user_id', $e2->id)->first();
        $this->cek(($j1['result'] ?? '') === 'ulang' && str_contains($j1['message'] ?? '', '07:50') && $a1->fresh()->time_out === null
            && ($j2['result'] ?? '') === 'masuk' && $a2 && $a2->status === 'late' && (int) $a2->late_minutes === 20,
            '3.2 Scan lagi 5 menit kemudian = scan ulang (data tetap); karyawan lain masuk 08:20 = terlambat 20 menit');
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => 'ABCDEFGHJKMNPQRS']);
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $tY]);
        [$k3] = $this->api($kunci, 'POST', 'scan', []);
        $this->cek(($j1['reason'] ?? '') === 'kartu_tidak_dikenal' && ($j2['reason'] ?? '') === 'kartu_tidak_dikenal' && $k3 === 422
            && Attendance::where('user_id', $eY->id)->doesntExist(),
            '3.3 Kartu palsu & kartu perusahaan lain ditolak; permintaan kosong 422', (string) $k3);

        // ---------- 4. Pulang ----------
        $this->newLine();
        $this->line('<comment>-- 4. Absen pulang --</comment>');
        Carbon::setTestNow(Carbon::parse('2026-12-15 16:00', $tz));
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 17:05', $tz));
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        $a1->refresh();
        $this->cek(($j1['result'] ?? '') === 'pulang' && $a1->time_out === '17:05:00' && (int) $a1->early_leave_minutes === 0 && $a1->out_method === 'qr'
            && ($j2['result'] ?? '') === 'pulang' && (int) $a2->fresh()->early_leave_minutes === 60,
            '4.1 Scan berikutnya = PULANG 17:05; pulang 16:00 tercatat pulang cepat 60 menit');
        Carbon::setTestNow(Carbon::parse('2026-12-15 17:30', $tz));
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        Carbon::setTestNow(Carbon::parse('2026-12-15 17:30:30', $tz));
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        $this->cek(($j1['result'] ?? '') === 'pulang' && $a1->fresh()->time_out === '17:30:00' && ($j2['result'] ?? '') === 'ulang' && ($j2['reason'] ?? '') === 'sudah_pulang'
            && Attendance::where('user_id', $e1->id)->count() === 1,
            '4.2 Scan sesudah pulang memperbarui jam pulang (17:30); scan dobel 30 detik kemudian diabaikan; tetap satu baris absen');

        // ---------- 5. Antrean offline (batch) ----------
        $this->newLine();
        $this->line('<comment>-- 5. Antrean offline --</comment>');
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00', $tz));
        $batch = ['scans' => [
            ['qr' => $t1, 'scanned_at' => Carbon::parse('2026-12-16 17:10', $tz)->toIso8601String(), 'client_ref' => 'uji-h3-b2'],
            ['qr' => $t1, 'scanned_at' => Carbon::parse('2026-12-16 08:01', $tz)->toIso8601String(), 'client_ref' => 'uji-h3-b1'],
        ]];
        [$k1, $j1] = $this->api($kunci, 'POST', 'batch', $batch);
        $b = Attendance::where('user_id', $e1->id)->whereDate('date', '2026-12-16')->first();
        [$k2, $j2] = $this->api($kunci, 'POST', 'batch', $batch);
        $hasil = collect($j1['results'] ?? [])->keyBy('client_ref');
        $this->cek($k1 === 200 && ($hasil['uji-h3-b1']['result'] ?? '') === 'masuk' && ($hasil['uji-h3-b2']['result'] ?? '') === 'pulang'
            && $b && $b->time_in === '08:01:00' && $b->time_out === '17:10:00'
            && $k2 === 200 && collect($j2['results'] ?? [])->every(fn ($r) => $r['duplicate'] === true) && ScanLog::where('client_ref', 'like', 'uji-h3-b%')->count() === 2,
            '5.1 Scan offline dikirim belakangan diurutkan per waktu (masuk 08:01, pulang 17:10); dikirim ulang tidak dobel', "{$k1}/{$k2}");
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2, 'scanned_at' => Carbon::parse('2026-12-13 08:00', $tz)->toIso8601String(), 'client_ref' => 'uji-h3-lama']);
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2, 'scanned_at' => Carbon::parse('2026-12-16 19:00', $tz)->toIso8601String(), 'client_ref' => 'uji-h3-depan']);
        $this->cek(($j1['reason'] ?? '') === 'waktu_tidak_wajar' && ($j2['reason'] ?? '') === 'waktu_tidak_wajar',
            '5.2 Waktu scan lebih dari 48 jam lalu atau di masa depan ditolak (jam alat salah)');

        // ---------- 6. Shift malam ----------
        $this->newLine();
        $this->line('<comment>-- 6. Shift malam --</comment>');
        $malam = Shift::find(DB::table('shifts')->insertGetId(['company_id' => $x->id, 'name' => 'UJI H3 Malam', 'start_time' => '22:00:00', 'end_time' => '06:00:00',
            'grace_period_minutes' => 0, 'is_default' => false, 'created_at' => now(), 'updated_at' => now()]));
        DB::table('user_shift_overrides')->insert(['company_id' => $x->id, 'user_id' => $e2->id, 'shift_id' => $malam->id, 'start_date' => '2026-12-17',
            'end_date' => null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        Carbon::setTestNow(Carbon::parse('2026-12-17 21:55', $tz));
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        Carbon::setTestNow(Carbon::parse('2026-12-18 06:05', $tz));
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        $m = Attendance::where('user_id', $e2->id)->whereDate('date', '2026-12-17')->first();
        $this->cek(($j1['result'] ?? '') === 'masuk' && ($j2['result'] ?? '') === 'pulang' && $m && $m->time_in === '21:55:00' && $m->time_out === '06:05:00'
            && $m->status === 'on_time' && (int) $m->early_leave_minutes === 0 && Attendance::where('user_id', $e2->id)->whereDate('date', '2026-12-18')->doesntExist(),
            '6.1 Shift malam 22:00-06:00: masuk 21:55, scan pagi 06:05 = pulang untuk absen kemarin');

        // ---------- 7. Kartu, karyawan, langganan, stasiun ----------
        $this->newLine();
        $this->line('<comment>-- 7. Penolakan --</comment>');
        Carbon::setTestNow(Carbon::parse('2026-12-21 07:45', $tz));
        $t1baru = $qr->replace($x->id, $e1->id)->token;
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1]);
        $e3->forceFill(['is_active' => false])->save();
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t3]);
        [, $j3] = $this->api($kunci, 'POST', 'scan', ['qr' => $t1baru]);
        $this->cek(($j1['reason'] ?? '') === 'kartu_tidak_dikenal' && ($j2['reason'] ?? '') === 'karyawan_nonaktif' && ($j3['result'] ?? '') === 'masuk',
            '7.1 Kartu lama (sudah diganti) & karyawan nonaktif ditolak; kartu baru diterima');
        $subX->forceFill(['status' => 'expired', 'expires_at' => now()->subDays(60)])->save();
        [, $j1] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        $subX->forceFill(['status' => 'active', 'expires_at' => now()->addDays(30)])->save();
        $kios->forceFill(['is_active' => false])->save();
        [, $j2] = $this->api($kunci, 'POST', 'scan', ['qr' => $t2]);
        $kios->forceFill(['is_active' => true])->save();
        $kunciBaru = $stasiun->gantiKunci($kios->fresh());
        [$k3] = $this->api($kunci, 'GET', 'ping');
        [$k4, $j4] = $this->api($kunciBaru, 'POST', 'scan', ['qr' => $t2]);
        $this->cek(($j1['reason'] ?? '') === 'langganan' && ($j2['reason'] ?? '') === 'stasiun_nonaktif' && $k3 === 401 && $k4 === 200 && ($j4['result'] ?? '') === 'masuk',
            '7.2 Langganan habis & stasiun nonaktif: scan ditolak; kunci diganti: kunci lama 401, kunci baru jalan', "{$k3}/{$k4}");

        // ---------- 8. Alat scanner dari inventaris ----------
        $this->newLine();
        $this->line('<comment>-- 8. Alat scanner (inventaris) --</comment>');
        $inv = app(InventoryService::class);
        $tipe = DeviceType::where('code', 'barcode_scanner')->first();
        $alat = $inv->buat(['code' => 'UJIH3-BC-01', 'device_type_id' => $tipe->id, 'purchase_cost' => 750000, 'condition' => 'baru'], $su);
        $gagalAwal = false;
        try {
            $stasiun->buat($x, 'Alat belum diserahkan', 'device', $alat, $su->id);
        } catch (\DomainException) {
            $gagalAwal = true;
        }
        $inv->serahkan($alat->fresh(), $x, ['setup_fee' => 0, 'monthly_fee' => 0, 'free_months' => 0], $su);
        [$alatSt, $kunciAlat] = $stasiun->buat($x, 'Scanner pintu', 'device', $alat->fresh(), $su->id);
        $gagalDobel = false;
        try {
            $stasiun->buat($x, 'Dobel', 'device', $alat->fresh(), $su->id);
        } catch (\DomainException) {
            $gagalDobel = true;
        }
        [$k1, $j1] = $this->api($kunciAlat, 'GET', 'ping');
        [, $j2] = $this->api($kunciAlat, 'POST', 'scan', ['qr' => $t1baru, 'photo' => self::PNG]);
        $inv->mintaKembali($alat->fresh(), 'permintaan_pelanggan', $su);
        $inv->terimaKembali($alat->fresh(), 'baik', $su);
        [, $j3] = $this->api($kunciAlat, 'POST', 'scan', ['qr' => $t1baru]);
        $this->cek($gagalAwal && $gagalDobel && $k1 === 200 && ($j1['accepting'] ?? false) === true && ($j1['settings']['kiosk_photo'] ?? true) === false
            && ($j2['result'] ?? '') === 'ulang' && ($j3['reason'] ?? '') === 'alat_ditarik',
            '8.1 Alat harus sudah diserahkan & tidak dobel; alat tanpa foto; setelah alat ditarik, scan ditolak', (string) $k1);

        // ---------- 9. Halaman ----------
        $this->newLine();
        $this->line('<comment>-- 9. Halaman web --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/absen-scan?tanggal=2026-12-15');
        $kiosk = app(HttpKernel::class)->handle(Request::create('/kios', 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.6']));
        [$k3, $h3] = $this->web($su, 'GET', '/superadmin/absen-scan?company_id=' . $x->id);
        [$k4] = $this->web($hr, 'GET', '/superadmin/absen-scan');
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Scan') && str_contains($h1, 'Masuk') && $kiosk->getStatusCode() === 200
            && str_contains((string) $kiosk->getContent(), 'X-Station-Key') && $kiosk->headers->get('X-Frame-Options') === 'DENY'
            && $k3 === 200 && str_contains($h3, 'Scanner pintu') && $k4 === 302,
            '9.1 Riwayat scan HR; halaman kios tanpa login; halaman superadmin (HR ditolak)', "{$k1}/{$kiosk->getStatusCode()}/{$k3}/{$k4}");
        $alat2 = $inv->buat(['code' => 'UJIH3-BC-02', 'device_type_id' => $tipe->id, 'purchase_cost' => 750000, 'condition' => 'baru'], $su);
        $inv->serahkan($alat2->fresh(), $x, ['setup_fee' => 0, 'monthly_fee' => 0, 'free_months' => 0], $su);
        [$k1] = $this->web($su, 'POST', '/superadmin/absen-scan', ['company_id' => $x->id, 'name' => 'Scanner belakang', 'kind' => 'device', 'hardware_device_id' => $alat2->id]);
        $this->cek($k1 === 302 && ScanStation::where('hardware_device_id', $alat2->id)->where('company_id', $x->id)->exists(),
            '9.2 Superadmin mendaftarkan alat scanner pelanggan sebagai stasiun', (string) $k1);

        [$k1] = $this->web($hr, 'PUT', '/absen-scan/pengaturan', ['phone_mode' => 'dinas_luar', 'min_out_minutes' => 60]);
        [, $j2] = $this->api($kunciBaru, 'POST', 'scan', ['qr' => $t1baru]);
        $this->cek($k1 === 302 && ! ScanSetting::where('company_id', $x->id)->value('enabled') && ScanPolicy::tolakAbsenHp($x, null) === null && ($j2['reason'] ?? '') === 'scan_mati',
            '9.3 HR mematikan absen scan: scan ditolak, absen HP kembali bebas', (string) $k1);
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-h3-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji H3',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-h3-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-h3'),
        ])->save();

        return $u->fresh();
    }

    private function tok(User $u): string
    {
        return $this->token[$u->id] ??= $u->createToken('uji-h3')->plainTextToken;
    }

    /** API stasiun dengan header X-Station-Key. @return array{0: int, 1: array} */
    private function api(?string $kunci, string $metode, string $path, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.9.8.6'];
        if ($kunci) {
            $server['HTTP_X_STATION_KEY'] = $kunci;
        }
        $res = app(HttpKernel::class)->handle(Request::create('/api/company/scan/v1/' . $path, $metode, [], [], [], $server, $isi ? json_encode($isi) : null));
        Cache::store('array')->flush();
        $j = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($j) ? $j : []];
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.6'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [], $server));
        Cache::store('array')->flush();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u);
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.6', 'HTTP_REFERER' => url('/absen-scan')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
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
