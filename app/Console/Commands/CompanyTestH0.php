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
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap H0: TEST REGRESI MODUL COMPANY (yang sudah dipakai pelanggan).
 * Memastikan alur company tetap sama persis setiap kali tahap baru dipasang:
 * login, absen masuk/pulang (foto + radius + telat), izin (termasuk dinas luar & hitung ulang telat),
 * cuti, lembur, menu HR, kunci langganan, organisasi dinonaktifkan, dan pemisahan data antar perusahaan.
 *
 *   php artisan company:test-h0        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; foto uji yang tertulis ke disk dihapus.
 * Data pelanggan tidak dibaca dan tidak diubah.
 */
class CompanyTestH0 extends Command
{
    protected $signature = 'company:test-h0';

    protected $description = 'Tahap H0: test regresi modul company (absen, izin, cuti, lembur, HR, langganan) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'attendances',
        'permissions', 'leaves', 'overtime_requests', 'shifts', 'app_notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap H0: regresi modul company ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir. Data pelanggan tidak disentuh.');
        $this->newLine();

        $folderFoto = public_path('image/attendance');
        $fotoSebelum = $this->daftarFile($folderFoto);
        $sebelum = $this->hitungData();

        $konfigCache = [config('cache.default'), config('cache.limiter')];
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        $pembatas = app(\Illuminate\Cache\RateLimiter::class);
        $laci = new \ReflectionProperty($pembatas, 'cache');
        $laci->setAccessible(true);
        $cacheAsli = $laci->getValue($pembatas);
        $laci->setValue($pembatas, Cache::store('array'));

        DB::beginTransaction();
        try {
            $this->skenario($folderFoto, $fotoSebelum);
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            config(['cache.default' => $konfigCache[0], 'cache.limiter' => $konfigCache[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_diff($this->daftarFile($folderFoto), $fotoSebelum) as $f) {
                @unlink($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_diff($this->daftarFile($folderFoto), $fotoSebelum);
        $this->cek(!$sisa, 'Foto uji di public/image/attendance sudah dihapus', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(string $folderFoto, array $fotoSebelum): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-15 07:50', $tz)); // Selasa
        $hariIni = '2026-12-15';

        $paket = SubscriptionPlan::create([
            'name' => 'UJI H0 Paket', 'slug' => 'uji-h0-' . Str::lower(Str::random(8)), 'description' => 'Paket uji H0',
            'duration_days' => 30, 'price' => 99000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 254,
        ]);
        $x = $this->perusahaan('UJI H0 PT Satu');
        $y = $this->perusahaan('UJI H0 PT Dua');
        foreach ([$x, $y] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $paket->id, 'status' => 'active',
                'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => true]);
        }
        $hr = $this->buatUser($x->id, 'hr', 'HR Uji H0');
        $k1 = $this->buatUser($x->id, 'employee', 'Karyawan Satu H0');
        $k2 = $this->buatUser($x->id, 'employee', 'Karyawan Dua H0');
        $ky = $this->buatUser($y->id, 'employee', 'Karyawan PT Dua H0');

        $dalam = ['latitude' => '-7.0002', 'longitude' => '110.0'];
        $luar = ['latitude' => '-7.0100', 'longitude' => '110.0'];
        $foto = $this->fotoUji();

        // ---------- 1. Login & akses ----------
        $this->line('<comment>-- 1. Login & akses --</comment>');
        [$k, $j] = $this->http(null, 'POST', '/api/auth/login', ['email' => $k1->email, 'password' => 'rahasia-uji-h0']);
        $tokK1 = (string) ($j['token'] ?? '');
        [$k2s] = $this->http(null, 'POST', '/api/auth/login', ['email' => $k1->email, 'password' => 'salah-sekali']);
        $this->cek($k === 200 && $tokK1 !== '' && ($j['context']['dashboard'] ?? '') === 'company.employee' && $k2s === 401,
            '1.1 Login karyawan: token + dashboard company.employee; password salah 401', "{$k}/{$k2s}");
        $this->token[$k1->id] = $tokK1;
        [$a1] = $this->http(null, 'GET', '/api/company/employee/attendances/is-checkin');
        [$a2] = $this->api($hr, 'GET', '/api/company/employee/attendances/is-checkin');
        [$a3] = $this->api($k1, 'GET', '/api/company/hr/attendances/employees/today');
        $this->cek($a1 === 401 && $a2 === 403 && $a3 === 403, '1.2 Tanpa token 401; HR di menu karyawan 403; karyawan di menu HR 403', "{$a1}/{$a2}/{$a3}");

        // ---------- 2. Absen masuk / pulang ----------
        $this->newLine();
        $this->line('<comment>-- 2. Absen masuk / pulang --</comment>');
        [$k, $j] = $this->api($k1, 'GET', '/api/company/employee/attendances/is-checkin');
        $this->cek($k === 200 && ($j['checked_in'] ?? null) === false, '2.1 Belum absen: checked_in false', (string) $k);
        [$k, $j] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-in', $luar + ['photo' => $foto]);
        $this->cek($k === 422 && isset($j['data']['distance_m']) && Attendance::where('user_id', $k1->id)->doesntExist()
            && !array_diff($this->daftarFile($folderFoto), $fotoSebelum),
            '2.2 Di luar radius: ditolak, tidak ada absen & foto yang tersimpan', (string) $k);
        [$k, $j] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-in', $dalam + ['photo' => $foto]);
        $foto1 = (string) ($j['data']['photo_in'] ?? '');
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'on_time' && (int) ($j['data']['late_minutes'] ?? -1) === 0
            && $foto1 !== '' && File::exists(public_path($foto1)) && ($j['data']['is_outside_radius_in'] ?? true) === false,
            '2.3 Absen masuk 07:50 dalam radius: tepat waktu, foto tersimpan', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-in', $dalam + ['photo' => $foto]);
        $this->cek($k === 422, '2.4 Absen masuk dua kali: ditolak', (string) $k);

        Carbon::setTestNow(Carbon::parse("{$hariIni} 08:20", $tz));
        [$k, $j] = $this->api($k2, 'POST', '/api/company/employee/attendances/check-in', $dalam + ['photo' => $foto]);
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'late' && (int) ($j['data']['late_minutes'] ?? 0) === 20,
            '2.5 Absen masuk 08:20 (jam masuk 08:00): terlambat 20 menit', "{$k} " . json_encode([$j['data']['status'] ?? null, $j['data']['late_minutes'] ?? null]));

        Carbon::setTestNow(Carbon::parse("{$hariIni} 17:05", $tz));
        [$k, $j] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-out', $dalam + ['photo' => $foto]);
        [$k2x] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-out', $dalam + ['photo' => $foto]);
        $this->cek($k === 200 && ($j['data']['time_out'] ?? '') === '17:05:00' && (int) ($j['data']['early_leave_minutes'] ?? -1) === 0 && $k2x === 422,
            '2.6 Absen pulang 17:05: tercatat, tidak pulang cepat; pulang dua kali ditolak', "{$k}/{$k2x}");
        [$k, $j] = $this->api($k1, 'GET', '/api/company/employee/attendances/history');
        [$k2x, $j2] = $this->api($k1, 'GET', '/api/company/employee/stats/summary', ['month' => 12, 'year' => 2026]);
        $this->cek($k === 200 && count($j['data'] ?? []) === 1 && $k2x === 200 && (int) ($j2['data']['hadir']['count'] ?? 0) === 1,
            '2.7 Riwayat absen & ringkasan bulanan', "{$k}/{$k2x}");

        // ---------- 3. Izin ----------
        $this->newLine();
        $this->line('<comment>-- 3. Izin --</comment>');
        [$k, $j] = $this->api($k2, 'POST', '/api/company/employee/permissions', ['type' => 'datang_terlambat', 'date_permission' => $hariIni, 'end_time' => '08:30', 'reason' => 'Mengantar anak ke sekolah']);
        $izin = (int) ($j['data']['id'] ?? 0);
        [$kd] = $this->api($k2, 'POST', '/api/company/employee/permissions', ['type' => 'datang_terlambat', 'date_permission' => $hariIni, 'end_time' => '09:00', 'reason' => 'Izin kedua yang sama']);
        $this->cek($k === 201 && $izin > 0 && $kd === 422, '3.1 Izin datang terlambat diajukan; izin jenis sama di tanggal sama ditolak', "{$k}/{$kd}");
        [$kr] = $this->api($hr, 'POST', "/api/company/hr/permissions/{$izin}/reject");
        [$k, $j] = $this->api($hr, 'POST', "/api/company/hr/permissions/{$izin}/approve", ['note' => 'Oke']);
        $absen2 = Attendance::where('user_id', $k2->id)->whereDate('date', $hariIni)->first();
        $this->cek($kr === 422 && $k === 200 && $absen2 && (int) $absen2->late_minutes === 0 && $absen2->status === 'on_time' && (int) $absen2->permission_id === $izin,
            '3.2 Tolak tanpa alasan ditolak; izin disetujui HR -> telat 20 menit dihapus otomatis (hitung ulang)', "{$kr}/{$k} " . json_encode([$absen2?->status, $absen2?->late_minutes]));
        [$k] = $this->api($k2, 'POST', "/api/company/employee/permissions/{$izin}/cancel");
        [$k2x] = $this->api($hr, 'POST', "/api/company/hr/permissions/{$izin}/approve");
        $this->cek($k === 422 && $k2x === 422, '3.3 Izin yang sudah disetujui tidak bisa dibatalkan / disetujui ulang', "{$k}/{$k2x}");

        $besok = '2026-12-16';
        [, $j] = $this->api($k2, 'POST', '/api/company/employee/permissions', ['type' => 'dinas_luar', 'date_permission' => $besok, 'reason' => 'Kunjungan ke klien di kota lain']);
        $dinas = (int) ($j['data']['id'] ?? 0);
        $this->api($hr, 'POST', "/api/company/hr/permissions/{$dinas}/approve");
        Carbon::setTestNow(Carbon::parse("{$besok} 07:55", $tz));
        [$k, $j] = $this->api($k2, 'GET', '/api/company/employee/attendances/is-checkin');
        [$k2x, $j2] = $this->api($k2, 'POST', '/api/company/employee/attendances/check-in', $luar + ['photo' => $foto]);
        [$k3x] = $this->api($k1, 'POST', '/api/company/employee/attendances/check-in', $luar + ['photo' => $foto]);
        $this->cek($k === 200 && ($j['is_dinas_luar'] ?? false) === true && $k2x === 200 && ($j2['data']['is_outside_radius_in'] ?? false) === true && $k3x === 422,
            '3.4 Dinas luar disetujui: absen dari luar radius diterima (lokasi tetap dicatat); karyawan lain tetap ditolak', "{$k}/{$k2x}/{$k3x}");

        // ---------- 4. Cuti ----------
        $this->newLine();
        $this->line('<comment>-- 4. Cuti --</comment>');
        [$k, $j] = $this->api($k1, 'POST', '/api/company/employee/leaves', ['start_date' => '2026-12-21', 'end_date' => '2026-12-22', 'type' => 'annual', 'reason' => 'Acara keluarga besar']);
        $cuti = (int) ($j['data']['id'] ?? 0);
        [$kb] = $this->api($k1, 'POST', '/api/company/employee/leaves', ['start_date' => '2026-12-22', 'end_date' => '2026-12-23', 'type' => 'annual', 'reason' => 'Bentrok tanggal']);
        [$ka, $ja] = $this->api($hr, 'POST', "/api/company/hr/leaves/{$cuti}/approve", ['approval_note' => 'Selamat berlibur']);
        [$kc] = $this->api($hr, 'POST', "/api/company/hr/leaves/{$cuti}/approve");
        $this->cek($k === 201 && $kb === 422 && $ka === 200 && Leaves::find($cuti)?->status === 'approved' && $kc === 422,
            '4.1 Cuti diajukan; tanggal bentrok ditolak; HR menyetujui; setuju dua kali ditolak', "{$k}/{$kb}/{$ka}/{$kc}");

        // ---------- 5. Lembur ----------
        $this->newLine();
        $this->line('<comment>-- 5. Lembur --</comment>');
        [$k, $j] = $this->api($k1, 'POST', '/api/company/employee/overtimes', ['date' => $hariIni, 'start_time' => '17:00', 'end_time' => '19:00', 'reason' => 'Menyelesaikan laporan akhir tahun']);
        $lembur = (int) ($j['data']['id'] ?? 0);
        $ot = OvertimeRequest::find($lembur);
        [$kd] = $this->api($k1, 'POST', '/api/company/employee/overtimes', ['date' => $hariIni, 'start_time' => '19:00', 'end_time' => '20:00', 'reason' => 'Lembur kedua di hari sama']);
        [$ka] = $this->api($hr, 'POST', "/api/company/hr/overtimes/{$lembur}/approve");
        $absen1 = Attendance::where('user_id', $k1->id)->whereDate('date', $hariIni)->first();
        $this->cek($k === 201 && $ot && (int) $ot->minutes === 120 && $ot->attendance_id && $kd === 409 && $ka === 200
            && $absen1 && (int) $absen1->overtime_minutes === 120 && (bool) $absen1->approved_overtime && $absen1->status === 'on_time' && $absen1->marked_by === null,
            '5.1 Lembur 2 jam terhubung ke absen; ganda ditolak; disetujui -> menit lembur tercatat, status absen tidak ditimpa', "{$k}/{$kd}/{$ka}");

        // ---------- 6. Menu HR ----------
        $this->newLine();
        $this->line('<comment>-- 6. Menu HR --</comment>');
        Carbon::setTestNow(Carbon::parse("{$hariIni} 18:00", $tz));
        [$k1x] = $this->api($hr, 'GET', '/api/company/hr/attendances/employees');
        [$k2x] = $this->api($hr, 'GET', '/api/company/hr/attendances/employees/today');
        [$k3x] = $this->api($hr, 'GET', '/api/company/hr/permissions');
        [$k4x, $j4] = $this->api($hr, 'POST', '/api/company/hr/attendances/employees/mark', ['employee_id' => $k1->id, 'action' => 'checkin'] + $dalam);
        $this->cek($k1x === 200 && $k2x === 200 && $k3x === 200 && $k4x === 422 && ($j4['face_warning'] ?? false) === true,
            '6.1 HR: daftar absen, ringkasan hari ini, daftar izin; tandai manual tanpa registrasi wajah ditolak (perilaku lama)', "{$k1x}/{$k2x}/{$k3x}/{$k4x}");

        // ---------- 7. Pemisahan data antar perusahaan ----------
        $this->newLine();
        $this->line('<comment>-- 7. Pemisahan data antar perusahaan --</comment>');
        $izinY = Permission::create(['company_id' => $y->id, 'user_id' => $ky->id, 'type' => 'tidak_masuk', 'date_permission' => $hariIni, 'reason' => 'Izin karyawan PT Dua']);
        [$k1x] = $this->api($hr, 'POST', "/api/company/hr/permissions/{$izinY->id}/approve");
        [$k2x] = $this->api($hr, 'GET', "/api/company/hr/permissions/{$izinY->id}");
        $this->cek($k1x === 404 && $k2x === 404 && $izinY->fresh()->is_approved === null,
            '7.1 HR tidak bisa melihat / menyetujui izin perusahaan lain (404)', "{$k1x}/{$k2x}");

        // ---------- 8. Langganan & organisasi nonaktif ----------
        $this->newLine();
        $this->line('<comment>-- 8. Kunci langganan & organisasi nonaktif --</comment>');
        $langganan = CompanySubscription::where('company_id', $x->id)->first();
        $asli = $langganan->only(['status', 'expires_at']);
        DB::table('company_subscriptions')->where('id', $langganan->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(40)]);
        [$k1x, $j1] = $this->api($k1, 'GET', '/api/company/employee/attendances/is-checkin');
        [$k2x] = $this->api($k1, 'GET', '/api/auth/me');
        [$k3x] = $this->api($k1, 'GET', '/api/notifications');
        DB::table('company_subscriptions')->where('id', $langganan->id)->update(['status' => $asli['status'], 'expires_at' => $asli['expires_at']]);
        [$k4x] = $this->api($k1, 'GET', '/api/company/employee/attendances/is-checkin');
        $this->cek($k1x === 402 && ($j1['code'] ?? '') === 'subscription_locked' && $k2x === 200 && $k3x === 200 && $k4x === 200,
            '8.1 Langganan habis: menu absen terkunci 402; akun & notifikasi tetap terbuka; diperpanjang -> terbuka lagi', "{$k1x}/{$k2x}/{$k3x}/{$k4x}");
        DB::table('companies')->where('id', $x->id)->update(['is_active' => false]);
        [$k1x] = $this->api($k1, 'GET', '/api/company/employee/attendances/is-checkin');
        [$k2x] = $this->http(null, 'POST', '/api/auth/login', ['email' => $k2->email, 'password' => 'rahasia-uji-h0']);
        DB::table('companies')->where('id', $x->id)->update(['is_active' => true]);
        $this->cek($k1x === 403 && $k2x === 403, '8.2 Perusahaan dinonaktifkan superadmin: menu terkunci & login ditolak (403)', "{$k1x}/{$k2x}");
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** PNG 1x1 + bantalan supaya lolos aturan panjang minimal (deteksi jenis file tetap PNG). */
    private function fotoUji(): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return base64_encode($png . str_repeat("\0", 120));
    }

    /** @return array<int, string> */
    private function daftarFile(string $folder): array
    {
        if (!is_dir($folder)) {
            return [];
        }
        $hasil = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) {
                $hasil[] = $f->getPathname();
            }
        }

        return $hasil;
    }

    private function tok(User $u): string
    {
        return $this->token[$u->id] ??= $u->createToken('uji-h0')->plainTextToken;
    }

    /** @return array{0: int, 1: array} */
    private function api(User $u, string $metode, string $url, array $isi = []): array
    {
        return $this->http($this->tok($u), $metode, $url, $isi);
    }

    /** @return array{0: int, 1: array} */
    private function http(?string $token, string $metode, string $url, array $isi = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.5'];
        if ($token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        $req = Request::create($url, $metode, $isi, [], [], $server);
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function perusahaan(string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-h0-' . Str::lower(Str::random(8)) . '@perusahaan.test',
            'address'     => 'Alamat uji H0',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '08:00',
            'time_out'    => '17:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => 'company',
            'is_boarding' => false,
            'is_active'   => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-h0-' . Str::lower(Str::random(8)) . '@perusahaan.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-h0'),
        ])->save();

        return $user->fresh();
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
