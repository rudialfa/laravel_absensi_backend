<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanyScan\ScanLog;
use App\Models\CompanyScan\ScanSetting;
use App\Models\CompanyScan\ScanStation;
use App\Models\CompanySubscription;
use App\Models\School\Firmware;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Modules\NameCard\Services\QrCardService;
use App\Services\CompanyScan\QrDinamis;
use App\Services\School\FirmwareService;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Tahap C17: QR dinamis kartu nama, kondisi alat scan (ESP32-CAM), dan update firmware jarak jauh (OTA) alat QR.
 *
 *   php artisan company:test-c17        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File firmware uji dihapus.
 */
class CompanyTestC17 extends Command
{
    protected $signature = 'company:test-c17';

    protected $description = 'Tahap C17: uji QR dinamis, kondisi alat scan, OTA alat QR (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'attendances', 'personal_access_tokens', 'employee_cards',
        'company_scan_settings', 'company_scan_stations', 'company_scan_logs', 'firmwares', 'notifications', 'audit_logs'];

    private const BUILD = [917001, 917002];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C17: QR dinamis + kondisi alat + OTA alat QR ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Schema::hasColumn('company_scan_settings', 'qr_mode') && Schema::hasColumn('company_scan_stations', 'battery_pct')
            && Schema::hasColumn('company_scan_stations', 'ota_channel') && Schema::hasColumn('company_scan_stations', 'firmware_build'),
            'Kolom qr_mode, kondisi alat, dan OTA ada');
        $rute = [];
        foreach ([['GET', '/api/company/scan/v1/firmware', 'ScanFirmwareController@cek'], ['GET', '/api/company/scan/v1/firmware/5/unduh', 'ScanFirmwareController@unduh'],
            ['POST', '/api/company/scan/v1/firmware/laporan', 'ScanFirmwareController@laporan'], ['POST', '/superadmin/absen-scan/firmware', 'SuperAdminScanFirmwareController@store'],
            ['POST', '/superadmin/absen-scan/firmware/5/aktifkan', 'SuperAdminScanFirmwareController@activate'], ['DELETE', '/superadmin/absen-scan/firmware/5', 'SuperAdminScanFirmwareController@destroy'],
            ['POST', '/api/company/scan/v1/scan', 'ScanDeviceController@scan']] as [$m, $u, $aksi]) {
            try {
                $r = Route::getRoutes()->match(Request::create($u, $m));
                if (! str_contains((string) $r->getActionName(), $aksi)) {
                    $rute[] = "{$m} {$u} -> " . $r->getActionName();
                }
            } catch (Throwable $e) {
                $rute[] = "{$m} {$u} tidak ada";
            }
        }
        $this->cek(! $rute, 'Route OTA alat (3) dan firmware superadmin (3) terdaftar', implode(' | ', $rute));
        $this->cek(Firmware::where('channel', 'qr-cam')->whereIn('build', self::BUILD)->doesntExist(), 'Belum ada firmware dengan build uji', 'hapus build 917001/917002 di channel qr-cam dulu');
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->fileFirmware();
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

        $berkas = [];
        DB::beginTransaction();
        try {
            $this->skenario();
        } catch (Throwable $e) {
            $this->gagal++;
            $this->error('ERROR tak terduga: ' . $e->getMessage());
            $this->line('       ' . $e->getFile() . ':' . $e->getLine());
        } finally {
            $berkas = Firmware::where('channel', 'qr-cam')->whereIn('build', self::BUILD)->pluck('file_path')->all();
            DB::rollBack();
            foreach ($berkas as $b) {
                File::delete(storage_path('app/' . $b));
            }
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
        $this->cek($this->fileFirmware() === $fileAwal, 'File firmware uji sudah dihapus dari storage/app/firmwares');

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-28 08:05:00', config('app.timezone'))); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C17 Bulanan', 'slug' => 'uji-c17-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C17', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 253]);
        $x = $this->lembaga('UJI C17 PT X', 'company');
        $y = $this->lembaga('UJI C17 PT Y', 'company');
        foreach ([$x, $y] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
            ScanSetting::create(['company_id' => $c->id, 'enabled' => true, 'phone_mode' => 'bebas', 'kiosk_photo' => false, 'min_out_minutes' => 60]);
        }
        $hr = $this->buatUser($x->id, 'hr', 'HR C17');
        $a = $this->buatUser($x->id, 'employee', 'Karyawan A C17');
        $b = $this->buatUser($x->id, 'employee', 'Karyawan B C17');
        $c2 = $this->buatUser($x->id, 'employee', 'Karyawan C C17');
        $d = $this->buatUser($x->id, 'employee', 'Karyawan D C17');
        $su = $this->buatUser(null, 'superadmin', 'Superadmin C17');
        $qr = app(QrCardService::class);
        [$kA, $kB, $kC, $kD] = [$qr->forEmployee($x->id, $a->id), $qr->forEmployee($x->id, $b->id), $qr->forEmployee($x->id, $c2->id), $qr->forEmployee($x->id, $d->id)];
        [$alat, $kunciAlat] = $this->stasiun($x, 'device');
        [$kios, $kunciKios] = $this->stasiun($x, 'kiosk');
        [, $kunciY] = $this->stasiun($y, 'device');
        $sekarang = QrDinamis::langkah(now());

        // ---------- 1. QR dinamis ----------
        $this->line('<comment>-- 1. QR dinamis --</comment>');
        $kode = QrDinamis::kode($kA, $sekarang);
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => $kode, 'client_ref' => 'c17-1']);
        $this->cek($s === 200 && ($j['result'] ?? '') === 'masuk' && strlen($kode) < 64 && preg_match('/^DQ1-\d+-\d+-[0-9A-Z]{10}$/', $kode) === 1,
            '1.1 QR dinamis aplikasi diterima alat -> absen MASUK (panjang < 64, huruf aman scanner)', "{$s} {$kode} " . json_encode($j));
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => QrDinamis::kode($kB, $sekarang - 5)]);
        $log = ScanLog::where('station_id', $alat->id)->latest('id')->first();
        $this->cek($s === 200 && ($j['result'] ?? '') === 'ditolak' && ($j['reason'] ?? '') === 'qr_kedaluwarsa' && (int) $log?->user_id === $b->id
            && Attendance::where('user_id', $b->id)->doesntExist(),
            '1.2 QR 2,5 menit yang lalu (screenshot lama) ditolak "kedaluwarsa", tercatat atas nama pemiliknya', json_encode($j));
        $palsu = substr(QrDinamis::kode($kB, $sekarang), 0, -1) . (str_ends_with(QrDinamis::kode($kB, $sekarang), 'A') ? 'B' : 'A');
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => $palsu]);
        [$s2, $j2] = $this->alat($kunciY, 'POST', '/api/company/scan/v1/scan', ['qr' => QrDinamis::kode($kB, $sekarang)]);
        $this->cek(($j['reason'] ?? '') === 'kartu_tidak_dikenal' && ($j2['reason'] ?? '') === 'kartu_tidak_dikenal' && ($j2['employee'] ?? null) === null,
            '1.3 Tanda QR diubah -> ditolak; QR perusahaan X di alat perusahaan Y -> ditolak tanpa membocorkan nama', json_encode([$j['reason'] ?? null, $j2['reason'] ?? null]));
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => strtolower($kB->token)]);
        $this->cek($s === 200 && ($j['result'] ?? '') === 'masuk', '1.4 Mode bawaan "Kartu cetak & QR aplikasi": kartu cetak (QR statis) tetap diterima', json_encode($j));
        ScanSetting::where('company_id', $x->id)->update(['qr_mode' => 'hanya_aplikasi']);
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => $kC->token]);
        [$s2, $j2] = $this->alat($kunciKios, 'POST', '/api/company/scan/v1/scan', ['qr' => QrDinamis::kode($kC, $sekarang + 1)]);
        $this->cek(($j['reason'] ?? '') === 'kartu_cetak_dimatikan' && ($j2['result'] ?? '') === 'masuk',
            '1.5 Mode "Hanya QR aplikasi": kartu cetak ditolak; QR aplikasi (selisih 30 detik) diterima di kios', json_encode([$j['reason'] ?? null, $j2['result'] ?? null]));
        $dulu = now()->subHours(2);
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/batch', ['scans' => [
            ['qr' => QrDinamis::kode($kD, QrDinamis::langkah($dulu)), 'scanned_at' => $dulu->toIso8601String(), 'client_ref' => 'c17-off-1'],
        ]]);
        $attD = Attendance::where('user_id', $d->id)->first();
        $this->cek($s === 200 && ($j['results'][0]['result'] ?? '') === 'masuk' && substr((string) $attD?->time_in, 0, 5) === '06:05',
            '1.6 Antrean offline alat: QR dinamis diperiksa terhadap JAM SCAN (2 jam lalu) -> masuk 06:05', json_encode($j['results'][0] ?? $j));
        $kBaru = $qr->replace($x->id, $a->id);
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/scan', ['qr' => QrDinamis::kode($kA, $sekarang)]);
        $this->cek(($j['reason'] ?? '') === 'kartu_tidak_dikenal' && $kBaru->id !== $kA->id, '1.7 HR mengganti QR (kartu hilang): QR dinamis lama langsung tidak berlaku', json_encode($j));

        // ---------- 2. Aplikasi & web karyawan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Data QR dinamis untuk aplikasi --</comment>');
        [$s, $j] = $this->api($b, 'GET', '/api/company/name-card/saya');
        $dq = $j['data']['qr_dynamic'] ?? [];
        $hitung = '';
        if (! empty($dq['secret'])) {
            $h = hash_hmac('sha256', $dq['card_id'] . '.' . $sekarang, (string) hex2bin($dq['secret']), true);
            for ($i = 0; $i < (int) $dq['length']; $i++) {
                $hitung .= $dq['alphabet'][ord($h[$i]) % 32];
            }
            $hitung = $dq['prefix'] . '-' . $dq['card_id'] . '-' . $sekarang . '-' . $hitung;
        }
        $this->cek($s === 200 && ($j['data']['qr'] ?? '') === $kB->token && $hitung === QrDinamis::kode($kB, $sekarang) && ($dq['period'] ?? 0) === 30
            && ($dq['mode'] ?? '') === 'hanya_aplikasi' && ! str_contains((string) ($dq['secret'] ?? ''), $kB->token) && abs(($dq['server_time'] ?? 0) - now()->getTimestamp()) < 5,
            '2.1 GET name-card/saya: QR statis tetap ada + data QR dinamis; rumus di aplikasi menghasilkan QR yang sama dengan server', "{$s} " . json_encode($dq));
        [$s, $html] = $this->web($b, 'GET', '/karyawan/kartu-nama');
        $this->cek($s === 200 && str_contains($html, 'crypto.subtle') && str_contains($html, 'qr_dynamic'), '2.2 Web karyawan Kartu Nama memutar QR dinamis', (string) $s);

        // ---------- 3. Kondisi alat ----------
        $this->newLine();
        $this->line('<comment>-- 3. Kondisi alat (header ESP32) --</comment>');
        [$s, $j] = $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/ping', [], ['X-Battery' => '76', 'X-Charging' => '1', 'X-Firmware-Build' => '3', 'X-Firmware-Version' => 'c17e', 'X-Pending' => '4', 'X-Rssi' => '-61']);
        $alat = $alat->fresh();
        $this->cek($s === 200 && abs(($j['server_ts'] ?? 0) - now()->getTimestamp()) < 5 && $alat->battery_pct === 76 && $alat->charging === true
            && $alat->firmware_build === 3 && $alat->firmware_version === 'c17e' && $alat->pending_scans === 4 && $alat->rssi === -61 && $alat->status_at !== null,
            '3.1 Ping alat menyimpan baterai, mengisi, firmware, antrean, sinyal; jawaban berisi server_ts (jam Unix)', json_encode([$j['server_ts'] ?? null, $alat->only(['battery_pct', 'charging', 'firmware_build', 'pending_scans', 'rssi'])]));
        $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/ping', [], ['X-Battery' => '150', 'X-Charging' => '0', 'X-Firmware-Version' => '<script>']);
        $alat = $alat->fresh();
        $this->cek($alat->battery_pct === null && $alat->charging === false && $alat->firmware_version === 'script', '3.2 Nilai tidak wajar dibersihkan (baterai 150% -> kosong, versi tanpa karakter aneh)',
            json_encode($alat->only(['battery_pct', 'charging', 'firmware_version'])));
        $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/ping', [], ['X-Battery' => '76', 'X-Charging' => '1']);

        // ---------- 4. OTA ----------
        $this->newLine();
        $this->line('<comment>-- 4. Update firmware jarak jauh (OTA) --</comment>');
        $tmp = tempnam(sys_get_temp_dir(), 'c17fw');
        file_put_contents($tmp, "\xE9" . random_bytes(3000));
        $fw = app(FirmwareService::class)->store($tmp, self::BUILD[0], 'c17-uji', 'qr-cam', 'uji C17', $su->id);
        @unlink($tmp);
        [$s, $j] = $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/firmware');
        $this->cek($s === 200 && ($j['update'] ?? null) === false, '4.1 Belum ada firmware aktif -> update false', json_encode($j));
        app(FirmwareService::class)->activate($fw);
        [$s, $j] = $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/firmware');
        [$s2, $j2] = $this->alat($kunciKios, 'GET', '/api/company/scan/v1/firmware');
        $this->cek($s === 200 && ($j['update'] ?? null) === true && ($j['build'] ?? 0) === self::BUILD[0] && ($j['md5'] ?? '') === $fw->md5
            && ($j['url'] ?? '') === '/api/company/scan/v1/firmware/' . $fw->id . '/unduh' && ($j2['update'] ?? null) === false,
            '4.2 Firmware aktif & build alat berbeda -> update true (build, ukuran, md5, url); kios tidak pernah di-update', json_encode([$j, $j2['update'] ?? null]));
        [$s, , , , $md5] = $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/firmware/' . $fw->id . '/unduh');
        [$s2] = $this->alat($kunciKios, 'GET', '/api/company/scan/v1/firmware/' . $fw->id . '/unduh');
        [$s3] = $this->alat($kunciY, 'GET', '/api/company/scan/v1/firmware/' . ($fw->id + 999) . '/unduh');
        [$s4] = $this->alat('scn_' . Str::random(40), 'GET', '/api/company/scan/v1/firmware/' . $fw->id . '/unduh');
        $this->cek($s === 200 && $md5 === $fw->md5 && $s2 === 404 && $s3 === 404 && $s4 === 401,
            '4.3 Alat mengunduh file .bin (md5 cocok); kios / id salah 404; kunci salah 401', "{$s} {$s2} {$s3} {$s4}");
        [$s, $j] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/firmware/laporan', ['status' => 'success', 'build' => self::BUILD[0], 'message' => 'versi c17-uji']);
        [$s2] = $this->alat($kunciAlat, 'POST', '/api/company/scan/v1/firmware/laporan', ['status' => 'meledak']);
        [, $j3] = $this->alat($kunciAlat, 'GET', '/api/company/scan/v1/firmware');
        $alat = $alat->fresh();
        $this->cek($s === 200 && $s2 === 422 && $alat->firmware_build === self::BUILD[0] && $alat->ota_status === 'success' && ($j3['update'] ?? null) === false,
            '4.4 Laporan sukses memperbarui build alat -> tidak update lagi; status asal ditolak 422', "{$s} {$s2} " . json_encode($alat->only(['firmware_build', 'ota_status'])));

        // ---------- 5. Web ----------
        $this->newLine();
        $this->line('<comment>-- 5. Web HR & superadmin --</comment>');
        [$s, $html] = $this->web($hr, 'GET', '/absen-scan');
        $this->cek($s === 200 && str_contains($html, 'QR yang diterima') && str_contains($html, 'baterai 76%') && str_contains($html, 'online')
            && str_contains($html, 'build ' . self::BUILD[0]), '5.1 Web HR Absen Scan: pilihan mode QR + kondisi alat (online, baterai, firmware)', (string) $s);
        [$s] = $this->web($hr, 'PUT', '/absen-scan/pengaturan', ['enabled' => '1', 'phone_mode' => 'bebas', 'min_out_minutes' => '60', 'kiosk_photo' => '0', 'qr_mode' => 'kartu_dan_aplikasi']);
        [$s2] = $this->web($hr, 'PUT', '/absen-scan/pengaturan', ['enabled' => '1', 'phone_mode' => 'bebas', 'min_out_minutes' => '60', 'qr_mode' => 'ngawur']);
        $this->cek($s === 302 && $s2 === 302 && ScanSetting::untuk($x->id)->qr_mode === 'kartu_dan_aplikasi', '5.2 HR menyimpan mode QR; nilai asal ditolak', "{$s} {$s2}");
        [$s, $html] = $this->web($su, 'GET', '/superadmin/absen-scan');
        $this->cek($s === 200 && str_contains($html, 'Firmware alat QR') && str_contains($html, (string) self::BUILD[0]) && str_contains($html, 'baterai 76%'),
            '5.3 Web superadmin Absen Scan: kartu firmware alat QR + kondisi alat', (string) $s);
        $bin = UploadedFile::fake()->createWithContent('absen-qr.bin', "\xE9" . random_bytes(2000));
        [$s] = $this->webFile($su, 'POST', '/superadmin/absen-scan/firmware', ['build' => (string) self::BUILD[1], 'version' => 'c17-dua', 'activate' => '1'], ['file' => $bin]);
        $fw2 = Firmware::where('channel', 'qr-cam')->where('build', self::BUILD[1])->first();
        $this->cek($s === 302 && $fw2 && $fw2->is_active && ! $fw->fresh()->is_active && is_file($fw2->fullPath()),
            '5.4 Superadmin mengunggah .bin & langsung aktif (yang lama nonaktif)', (string) $s . ' ' . (string) $this->flash('error'));
        $palsuBin = UploadedFile::fake()->createWithContent('bukan.bin', 'BUKAN FIRMWARE');
        [$s] = $this->webFile($su, 'POST', '/superadmin/absen-scan/firmware', ['build' => '917003', 'version' => 'x'], ['file' => $palsuBin]);
        $err = (string) $this->flash('error');
        [$s2] = $this->webFile($hr, 'POST', '/superadmin/absen-scan/firmware', ['build' => '917004', 'version' => 'x'], ['file' => UploadedFile::fake()->createWithContent('a.bin', "\xE9abc")]);
        $this->cek($s === 302 && str_contains($err, '0xE9') && in_array($s2, [302, 403], true) && Firmware::where('channel', 'qr-cam')->whereIn('build', [917003, 917004])->doesntExist(),
            '5.5 File bukan firmware ESP32 ditolak; HR tidak bisa mengunggah', "{$s} {$s2} {$err}");
        [$s] = $this->web($su, 'POST', '/superadmin/absen-scan/firmware/' . $fw->id . '/aktifkan');
        [$s2] = $this->web($su, 'DELETE', '/superadmin/absen-scan/firmware/' . $fw->id);
        $errHapus = (string) $this->flash('error');
        $jalur2 = $fw2->fullPath();
        [$s3] = $this->web($su, 'DELETE', '/superadmin/absen-scan/firmware/' . $fw2->id);
        $this->cek($s === 302 && $fw->fresh()->is_active && $s2 === 302 && str_contains($errHapus, 'aktif') && $s3 === 302 && Firmware::find($fw2->id) === null && ! is_file($jalur2),
            '5.6 Aktifkan build lama (rollback); firmware aktif tidak bisa dihapus; yang tidak aktif terhapus beserta filenya', "{$s} {$s2} {$s3}");
    }

    /** @return array{0: ScanStation, 1: string} */
    private function stasiun(Company $c, string $jenis): array
    {
        $kunci = 'scn_' . Str::random(40);
        $st = ScanStation::create(['company_id' => $c->id, 'name' => 'Uji C17 ' . $jenis, 'kind' => $jenis, 'hardware_device_id' => null,
            'key_hash' => hash('sha256', $kunci), 'key_hint' => substr($kunci, 0, 8), 'is_active' => true]);

        return [$st->fresh(), $kunci];
    }

    /** Permintaan dari alat / kios. @return array{0: int, 1: array, 2: string, 3: string, 4: ?string} status, json, isi, jenis isi, md5 file */
    private function alat(string $kunci, string $metode, string $url, array $isi = [], array $header = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.27', 'HTTP_X_STATION_KEY' => $kunci, 'CONTENT_TYPE' => 'application/json'];
        foreach ($header as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $req = $metode === 'GET' ? Request::create($url, 'GET', $isi, [], [], $server) : Request::create($url, $metode, [], [], [], $server, json_encode($isi));
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        $md5 = $res instanceof BinaryFileResponse ? md5_file($res->getFile()->getPathname()) : null;
        $teks = $res instanceof BinaryFileResponse ? '' : (string) $res->getContent();
        $json = json_decode($teks, true);

        return [$res->getStatusCode(), is_array($json) ? $json : [], $teks, (string) $res->headers->get('Content-Type', ''), $md5];
    }

    private function fileFirmware(): array
    {
        $dir = storage_path('app/firmwares');

        return is_dir($dir) ? collect(File::files($dir))->map(fn ($f) => $f->getFilename())->sort()->values()->all() : [];
    }

    /** @return array{0: int, 1: string, 2: string, 3: string, 4: string} status, isi, alamat redirect, jenis isi, nama file */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.16', 'HTTP_REFERER' => url('/absen-scan')]));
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
        $token = $this->token[$u->id] ??= $u->createToken('uji-c17')->plainTextToken;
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
            'name' => $nama, 'email' => 'uji-c17-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C17',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true, 'city' => 'Kota Uji C17',
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c17-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c17'),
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
