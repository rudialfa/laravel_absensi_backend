<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Schedule;
use App\Models\ScheduleParticipant;
use App\Models\SubscriptionPlan;
use App\Models\User;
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
 * Tahap C14: uji keamanan API jadwal ustadz & siaran reverb -
 *   1. pemilik & peserta jadwal ustadz hanya santri / ustadz pondok sendiri (buat, ubah, tambah peserta);
 *   2. jadwal gagal disimpan: pesan umum, detail galat tidak dikirim ke pengguna;
 *   3. siaran Laravel ke reverb bisa diarahkan ke alamat lokal server (REVERB_PUBLISH_*), aplikasi tetap memakai alamat publik.
 *
 *   php artisan company:test-c14        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestC14 extends Command
{
    protected $signature = 'company:test-c14';

    protected $description = 'Tahap C14: uji celah API jadwal ustadz & alamat siaran reverb (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'schedules', 'schedule_participants',
        'personal_access_tokens', 'notifications', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    public static bool $paksaGagal = false;

    public function handle(): int
    {
        $this->info('=== Uji tahap C14: celah API jadwal ustadz & siaran reverb ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $kode = (string) @file_get_contents(app_path('Http/Controllers/Api/Ustadz/PesantrenSchedulesController.php'));
        $this->cek(str_contains($kode, 'function orangPondok(') && ! str_contains($kode, "'error'   => $" . 'e->getMessage()'),
            'Controller jadwal ustadz: aturan orang pondok sendiri ada, detail galat tidak lagi dikirim');
        $this->siaran();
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
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            self::$paksaGagal = false;
            $laci->setValue($pembatas, $cacheAsli);
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    /** Konfigurasi siaran: tanpa REVERB_PUBLISH_* = sama seperti dulu; dengan itu = alamat lokal server, alamat publik untuk aplikasi tetap. */
    private function siaran(): void
    {
        $kunci = ['REVERB_HOST' => 'absen.contoh.test', 'REVERB_PORT' => '443', 'REVERB_SCHEME' => 'https'];
        $publish = ['REVERB_PUBLISH_HOST' => '127.0.0.1', 'REVERB_PUBLISH_PORT' => '8080', 'REVERB_PUBLISH_SCHEME' => 'http'];
        $simpan = [];
        foreach (array_merge(array_keys($kunci), array_keys($publish)) as $k) {
            $simpan[$k] = [getenv($k), $_ENV[$k] ?? null, $_SERVER[$k] ?? null];
        }
        $pasang = function (array $nilai, array $hapus = []) {
            foreach ($nilai as $k => $v) {
                putenv("{$k}={$v}");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
            foreach ($hapus as $k) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            }
        };
        try {
            $pasang($kunci, array_keys($publish));
            $lama = (require config_path('broadcasting.php'))['connections']['reverb']['options'];
            $pasang($kunci + $publish);
            $baru = (require config_path('broadcasting.php'))['connections']['reverb']['options'];
            $apps = (require config_path('reverb.php'))['apps']['apps'][0]['options'];
            $this->cek(($lama['host'] ?? null) === 'absen.contoh.test' && (string) ($lama['port'] ?? '') === '443' && ($lama['useTLS'] ?? null) === true
                && ($baru['host'] ?? null) === '127.0.0.1' && (string) ($baru['port'] ?? '') === '8080' && ($baru['scheme'] ?? null) === 'http' && ($baru['useTLS'] ?? null) === false
                && ($apps['host'] ?? null) === 'absen.contoh.test',
                'Siaran reverb: REVERB_PUBLISH_* mengarahkan Laravel ke reverb lokal (127.0.0.1:8080 http); tanpa itu tetap seperti dulu; alamat publik aplikasi tidak berubah',
                json_encode(['lama' => $lama, 'baru' => $baru]));
        } finally {
            foreach ($simpan as $k => [$g, $e, $s]) {
                $g === false ? putenv($k) : putenv("{$k}={$g}");
                if ($e === null) { unset($_ENV[$k]); } else { $_ENV[$k] = $e; }
                if ($s === null) { unset($_SERVER[$k]); } else { $_SERVER[$k] = $s; }
            }
        }
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 09:00', config('app.timezone')));
        $plan = SubscriptionPlan::create(['name' => 'UJI C14 Bulanan', 'slug' => 'uji-c14-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C14', 'duration_days' => 30,
            'price' => 10000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 252]);
        $tpq = $this->lembaga('UJI C14 TPQ', 'pesantren');
        $tpqLain = $this->lembaga('UJI C14 TPQ Lain', 'pesantren');
        $pt = $this->lembaga('UJI C14 PT', 'company');
        foreach ([$tpq, $tpqLain, $pt] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $ust = $this->buatUser($tpq->id, 'ustadz', 'Ustadz C14');
        $ust2 = $this->buatUser($tpq->id, 'ustadz', 'Ustadz Dua C14');
        $andi = $this->buatUser($tpq->id, 'santri', 'Andi C14');
        $budi = $this->buatUser($tpq->id, 'santri', 'Budi C14');
        $asing = $this->buatUser($tpqLain->id, 'santri', 'Santri Pondok Lain C14');
        $ustAsing = $this->buatUser($tpqLain->id, 'ustadz', 'Ustadz Pondok Lain C14');
        $karyawan = $this->buatUser($pt->id, 'employee', 'Karyawan PT C14');
        $tanpa = $this->buatUser(null, 'wali', 'Wali Tanpa Lembaga C14');

        $dasar = ['title' => 'Kajian Uji C14', 'type' => 'meeting', 'start_datetime' => '2026-12-28 08:00:00', 'end_datetime' => '2026-12-28 10:00:00'];
        $jumlah = fn () => Schedule::where('title', 'like', '%Uji C14%')->count();

        // ---------- 1. Buat jadwal ----------
        $this->line('<comment>-- 1. Buat jadwal (POST /api/pesantren/schedules) --</comment>');
        [$s1, $j1] = $this->api($ust, 'POST', '/api/pesantren/schedules', $dasar + ['user_id' => $ust->id, 'participants' => [$andi->id, $budi->id, $ust2->id]]);
        $id = (int) ($j1['data']['id'] ?? 0);
        $this->cek($s1 === 201 && $id && ScheduleParticipant::where('schedule_id', $id)->count() === 3,
            '1.1 Jadwal dengan pemilik & peserta santri / ustadz pondok sendiri tetap bisa dibuat (3 peserta)', "{$s1} " . json_encode($j1['message'] ?? ''));

        $tolak = [];
        foreach ([
            'peserta santri pondok lain' => ['user_id' => $ust->id, 'participants' => [$andi->id, $asing->id]],
            'peserta ustadz pondok lain' => ['user_id' => $ust->id, 'participants' => [$ustAsing->id]],
            'peserta karyawan perusahaan' => ['user_id' => $ust->id, 'participants' => [$karyawan->id]],
            'peserta akun tanpa lembaga' => ['user_id' => $ust->id, 'participants' => [$tanpa->id]],
            'pemilik dari pondok lain' => ['user_id' => $asing->id],
            'pemilik karyawan perusahaan' => ['user_id' => $karyawan->id],
        ] as $nama => $isi) {
            $sebelum = $jumlah();
            [$s, $j] = $this->api($ust, 'POST', '/api/pesantren/schedules', $dasar + $isi);
            $pesan = json_encode($j['errors'] ?? $j);
            if (! ($s === 422 && $jumlah() === $sebelum && str_contains($pesan, 'pondok ini'))) {
                $tolak[] = "{$nama}: {$s} {$pesan}";
            }
        }
        $this->cek(! $tolak, '1.2 Ditolak 422 dengan pesan jelas, jadwal tidak tersimpan: peserta / pemilik dari pondok lain, karyawan perusahaan, akun tanpa lembaga', implode(' | ', $tolak));

        // ---------- 2. Ubah jadwal & tambah peserta ----------
        $this->newLine();
        $this->line('<comment>-- 2. Ubah jadwal & tambah peserta --</comment>');
        [$s, $j] = $this->api($ust, 'PUT', "/api/pesantren/schedules/{$id}", ['user_id' => $asing->id]);
        $tetap = (int) Schedule::find($id)->user_id === $ust->id;
        [$s2] = $this->api($ust, 'PUT', "/api/pesantren/schedules/{$id}", ['user_id' => $ust2->id, 'title' => 'Kajian Uji C14 (diubah)']);
        $this->cek($s === 422 && $tetap && $s2 === 200 && (int) Schedule::find($id)->user_id === $ust2->id,
            '2.1 Ubah pemilik ke santri pondok lain ditolak (422, pemilik tetap); ke ustadz pondok sendiri berhasil', "{$s} {$s2}");

        [$s, $j] = $this->api($ust, 'POST', "/api/pesantren/schedules/{$id}/participants", ['participants' => [$asing->id]]);
        [$s2] = $this->api($ust, 'POST', "/api/pesantren/schedules/{$id}/participants", ['participants' => [$budi->id, $karyawan->id]]);
        $ada = ScheduleParticipant::where('schedule_id', $id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        $this->cek($s === 422 && $s2 === 422 && ! in_array($asing->id, $ada, true) && ! in_array($karyawan->id, $ada, true) && count($ada) === 3,
            '2.2 Tambah peserta dari pondok lain / perusahaan ditolak (422); campuran sah + asing juga ditolak seluruhnya', "{$s} {$s2} " . json_encode($ada));
        $baru = $this->buatUser($tpq->id, 'santri', 'Citra C14');
        [$s, $j] = $this->api($ust, 'POST', "/api/pesantren/schedules/{$id}/participants", ['participants' => [$baru->id, $andi->id]]);
        $this->cek($s === 200 && array_map('intval', (array) ($j['data']['added'] ?? [])) === [$baru->id] && array_map('intval', (array) ($j['data']['skipped'] ?? [])) === [$andi->id],
            '2.3 Tambah santri pondok sendiri tetap jalan (yang sudah ada dilewati)', "{$s} " . json_encode($j['data'] ?? []));

        // ---------- 3. Jadwal gagal disimpan: tanpa detail galat ----------
        $this->newLine();
        $this->line('<comment>-- 3. Pesan galat --</comment>');
        self::$paksaGagal = true;
        Schedule::creating(function () {
            if (CompanyTestC14::$paksaGagal) {
                throw new \RuntimeException('SQLSTATE[HY000] RAHASIA-UJI-C14 tabel schedules kolom x');
            }
        });
        $sebelum = $jumlah();
        [$s, $j, $teks] = $this->api($ust, 'POST', '/api/pesantren/schedules', $dasar + ['user_id' => $ust->id, 'participants' => [$andi->id]]);
        self::$paksaGagal = false;
        $this->cek($s === 500 && ($j['status'] ?? null) === false && str_contains((string) ($j['message'] ?? ''), 'Gagal membuat jadwal')
            && ! str_contains($teks, 'RAHASIA-UJI-C14') && ! str_contains($teks, 'SQLSTATE') && ! array_key_exists('error', $j) && $jumlah() === $sebelum,
            '3.1 Simpan jadwal gagal: pesan umum "Gagal membuat jadwal", detail galat (SQL) tidak dikirim, tidak ada jadwal setengah jadi', "{$s} {$teks}");

        // ---------- 4. Web ustadz tetap jalan ----------
        $this->newLine();
        $this->line('<comment>-- 4. Lain-lain --</comment>');
        [$s] = $this->api($asing, 'GET', "/api/pesantren/schedules/{$id}");
        [$s2] = $this->api($ustAsing, 'GET', "/api/pesantren/schedules/{$id}");
        [$s3, $j3] = $this->api($ust, 'GET', "/api/pesantren/schedules/{$id}/participants");
        $this->cek($s === 403 && $s2 === 404 && $s3 === 200 && count($j3['data'] ?? []) === 4,
            '4.1 Santri ditolak (403), ustadz pondok lain tidak melihat jadwal (404), daftar peserta tetap jalan', "{$s} {$s2} {$s3}");
    }

    /** @return array{0: int, 1: array, 2: string} */
    private function api(User $u, string $metode, string $url, array $isi = [], array $header = []): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c14')->plainTextToken;
        $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '10.9.8.15', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];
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
            'name' => $nama, 'email' => 'uji-c14-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C14',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c14-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c14'),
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
