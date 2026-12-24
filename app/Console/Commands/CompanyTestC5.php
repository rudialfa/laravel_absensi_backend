<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\CompanySettings;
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
 * Tahap C5: bagian web HR yang dulu hanya di aplikasi HP — profil & logo, lokasi & jam absen, hari kerja & notifikasi,
 * tandai absen manual (foto + lokasi), analitik, unduhan PDF.
 *
 *   php artisan company:test-c5        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file logo & foto uji dihapus di akhir.
 */
class CompanyTestC5 extends Command
{
    protected $signature = 'company:test-c5';

    protected $description = 'Tahap C5: uji web HR pengaturan, absen manual, analitik, unduhan (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'attendances', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'audit_logs'];

    private const ROUTE = ['hr.settings.company', 'hr.settings.company.update', 'hr.settings.company.logo', 'hr.settings.attendance', 'hr.settings.attendance.update',
        'hr.settings.notifications', 'hr.settings.notifications.update', 'hr.settings.notifications.reset', 'hr.attendance.mark', 'hr.attendance.mark.store',
        'hr.analytics.index', 'hr.analytics.employee', 'hr.downloads.index', 'hr.downloads.get'];

    private int $lulus = 0;
    private int $gagal = 0;
    private string $galatTerakhir = '';

    /** @var array<int, string> file yang harus dihapus di akhir */
    private array $berkas = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap C5: web HR pengaturan, absen manual, analitik, unduhan ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir; file uji dihapus.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $hilang = array_values(array_filter(self::ROUTE, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web C5 terdaftar (' . count(self::ROUTE) . ')', implode(', ', $hilang));
        $tanpaJaga = collect(self::ROUTE)->filter(fn ($n) => Route::has($n))
            ->reject(fn ($n) => in_array('tenant.web:company,hr', Route::getRoutes()->getByName($n)->middleware(), true))->values()->all();
        $this->cek(! $tanpaJaga, 'Semua halaman C5 memakai penjaga tenant.web:company,hr (langganan & peran HR)', implode(', ', $tanpaJaga));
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
            DB::rollBack();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach (array_unique($this->berkas) as $f) {
                if ($f && File::exists(public_path($f))) {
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
        $this->cek(! $sisa, 'Logo & foto uji sudah dihapus dari public/image', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 08:20', config('app.timezone'))); // Senin
        $plan = SubscriptionPlan::create(['name' => 'UJI C5 Bulanan', 'slug' => 'uji-c5-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C5', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255]);
        $pt = $this->lembaga('UJI C5 PT Maju', 'company');
        $lain = $this->lembaga('UJI C5 PT Lain', 'company');
        foreach ([$pt, $lain] as $c) {
            CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
        }
        $hr = $this->buatUser($pt->id, 'hr', 'HR C5');
        $andi = $this->buatUser($pt->id, 'employee', 'Andi C5');
        $budi = $this->buatUser($pt->id, 'employee', 'Budi C5');
        $orangLain = $this->buatUser($lain->id, 'employee', 'Karyawan PT Lain');

        // ---------- 1. Profil & logo ----------
        $this->line('<comment>-- 1. Profil & logo perusahaan --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/pengaturan/perusahaan');
        [$k2] = $this->web($hr, 'PUT', '/hr/pengaturan/perusahaan', ['name' => 'UJI C5 PT Maju Jaya', 'email' => 'kantor-c5@maju.test', 'address' => 'Jl. Merdeka 5',
            'city' => 'Surakarta', 'timezone' => 'Asia/Makassar', 'type' => 'school']);
        $c = $pt->fresh();
        $this->cek($k1 === 200 && str_contains($h1, 'UJI C5 PT Maju') && str_contains($h1, 'Ganti logo') && $k2 === 302 && $c->name === 'UJI C5 PT Maju Jaya'
            && $c->city === 'Surakarta' && $c->timezone === 'Asia/Makassar' && $c->email === 'kantor-c5@maju.test' && $c->type === 'company',
            '1.1 Profil disimpan (nama, email, alamat, kota untuk kop, zona waktu); jenis lembaga TIDAK bisa diubah dari web', "{$k1}/{$k2} type={$c->type} {$this->galatTerakhir}");
        [$k3] = $this->web($hr, 'PUT', '/hr/pengaturan/perusahaan', ['name' => '', 'email' => 'bukan-email', 'address' => 'x', 'timezone' => 'Europe/Paris']);
        $galat = $this->kunciGalat();
        [$k4] = $this->web($hr, 'POST', '/hr/pengaturan/perusahaan/logo', [], ['image' => $this->gambar('logo-c5.png')]);
        $logo = (string) $pt->fresh()->image_url;
        $this->berkas[] = $logo;
        [$k5] = $this->web($hr, 'POST', '/hr/pengaturan/perusahaan/logo', [], ['image' => $this->berkasTeks('bukan-gambar.png')]);
        $galatLogo = $this->kunciGalat();
        $this->cek($k3 === 302 && in_array('name', $galat, true) && in_array('email', $galat, true) && in_array('timezone', $galat, true) && $pt->fresh()->name === 'UJI C5 PT Maju Jaya'
            && $k4 === 302 && str_starts_with($logo, 'image/logo/') && File::exists(public_path($logo)) && $k5 === 302 && in_array('image', $galatLogo, true),
            '1.2 Isian salah ditolak (tidak tersimpan); logo diunggah ke public/image/logo; file bukan gambar ditolak', "{$k3}/{$k4}/{$k5} logo={$logo}");

        // ---------- 2. Lokasi & jam absen ----------
        $this->line('<comment>-- 2. Lokasi & jam absen --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/pengaturan/absensi');
        [$k2] = $this->web($hr, 'PUT', '/hr/pengaturan/absensi', ['latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.2', 'time_in' => '08:00', 'time_out' => '17:00']);
        $c = $pt->fresh();
        [$k3] = $this->web($hr, 'PUT', '/hr/pengaturan/absensi', ['latitude' => '-7.1', 'longitude' => '110.1', 'radius_km' => '0', 'time_in' => '25:00', 'time_out' => '17:00']);
        $galat = $this->kunciGalat();
        $this->cek($k1 === 200 && str_contains($h1, 'id="peta"') && $k2 === 302 && abs((float) $c->latitude + 7.56) < 0.0001 && abs((float) $c->radius_km - 0.2) < 0.0001
            && str_starts_with((string) $c->time_in, '08:00') && $k3 === 302 && in_array('radius_km', $galat, true) && in_array('time_in', $galat, true)
            && abs((float) $pt->fresh()->latitude + 7.56) < 0.0001,
            '2.1 Titik kantor, radius 200 m & jam absen disimpan lewat API yang sama dengan aplikasi; radius 0 & jam salah ditolak', "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Hari kerja & notifikasi ----------
        $this->line('<comment>-- 3. Hari kerja & notifikasi --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/pengaturan/notifikasi');
        [$k2] = $this->web($hr, 'PUT', '/hr/pengaturan/notifikasi', ['work_days' => ['1', '2', '3', '4', '5', '6'], 'notif' => [
            'checkin_reminder' => ['x' => '1', 'enabled' => '1', 'minutes_before' => '15'],
            'hr_daily_digest' => ['x' => '1', 'time' => '07:30'],
            'kunci_asing' => ['x' => '1', 'enabled' => '1'],
        ]]);
        $s = CompanySettings::toApiArray($pt->fresh());
        $hari = array_map('intval', (array) ($s['work_days'] ?? []));
        $cr = (array) ($s['notification']['checkin_reminder'] ?? []);
        $dg = (array) ($s['notification']['hr_daily_digest'] ?? []);
        [$k3] = $this->web($hr, 'PUT', '/hr/pengaturan/notifikasi', ['notif' => []]);
        $galat = $this->kunciGalat();
        [$k4] = $this->web($hr, 'POST', '/hr/pengaturan/notifikasi/reset');
        $setelahReset = $pt->fresh();
        $this->cek($k1 === 200 && str_contains($h1, 'Pengingat absen masuk') && str_contains($h1, 'Senin') && $k2 === 302 && $hari === [1, 2, 3, 4, 5, 6]
            && ! empty($cr['enabled']) && (int) ($cr['minutes_before'] ?? -1) === 15 && empty($dg['enabled']) && substr((string) ($dg['time'] ?? ''), 0, 5) === '07:30'
            && ! isset($s['notification']['kunci_asing']) && $k3 === 302 && in_array('work_days', $galat, true) && $k4 === 302
            && $setelahReset->work_days === null && $setelahReset->notification_settings === null,
            '3.1 Hari kerja Senin-Sabtu & notifikasi (pengingat masuk 15 menit, ringkasan HR 07:30 dimatikan) disimpan; tanpa hari kerja ditolak; kembalikan bawaan',
            "{$k1}/{$k2}/{$k3}/{$k4} hari=" . json_encode($hari) . ' cr=' . json_encode($cr) . ' dg=' . json_encode($dg));

        // ---------- 4. Tandai absen manual ----------
        $this->line('<comment>-- 4. Tandai absen manual (foto + lokasi) --</comment>');
        $di = ['latitude' => '-7.5600100', 'longitude' => '110.8200100']; // ± 1,5 m dari kantor
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/absensi/tandai');
        [$k2] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $andi->id, 'aksi' => 'masuk', 'alasan' => 'HP Andi rusak'], ['foto' => $this->gambar('andi.png')]);
        $a = Attendance::where('user_id', $andi->id)->whereDate('date', '2026-12-21')->first();
        $this->berkas[] = (string) $a?->photo_in;
        $this->cek($k1 === 200 && str_contains($h1, 'Andi C5') && str_contains($h1, 'tanpa cocok wajah') && $k2 === 302 && $a && substr((string) $a->time_in, 0, 5) === '08:20'
            && $a->in_method === 'hr_web' && ! $a->face_verified && (int) $a->marked_by === (int) $hr->id && $a->status === 'late' && (int) $a->late_minutes > 0
            && $a->photo_in && File::exists(public_path($a->photo_in)) && str_contains((string) $a->note, 'tanpa cocok wajah') && str_contains((string) $a->note, 'HP Andi rusak'),
            '4.1 HR menandai masuk Andi 08:20 dari kantor: terlambat dihitung, foto tersimpan, tercatat "ditandai HR lewat web (tanpa cocok wajah)" (bukan cocok wajah)',
            "{$k2} " . json_encode($a?->only(['time_in', 'status', 'late_minutes', 'in_method', 'face_verified', 'marked_by'])) . " {$this->galatTerakhir}");

        $jml = Attendance::count();
        [$kA] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $andi->id, 'aksi' => 'masuk', 'alasan' => 'coba lagi'], ['foto' => $this->gambar('andi2.png')]);
        $gA = (string) app('session.store')->get('error');
        [$kB] = $this->web($hr, 'POST', '/hr/absensi/tandai', ['latitude' => '-7.6', 'longitude' => '110.9', 'employee_id' => $budi->id, 'aksi' => 'masuk', 'alasan' => 'HP Budi hilang'], ['foto' => $this->gambar('budi.png')]);
        $gB = (string) app('session.store')->get('error');
        [$kC] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $orangLain->id, 'aksi' => 'masuk', 'alasan' => 'bukan karyawan sini'], ['foto' => $this->gambar('lain.png')]);
        $gC = (string) app('session.store')->get('error');
        [$kD] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $budi->id, 'aksi' => 'masuk', 'alasan' => 'tanpa foto']);
        $gD = $this->kunciGalat();
        [$kE] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $budi->id, 'aksi' => 'pulang', 'alasan' => 'belum masuk'], ['foto' => $this->gambar('budi2.png')]);
        $gE = (string) app('session.store')->get('error');
        $this->cek($kA === 302 && str_contains($gA, 'sudah absen masuk') && $kB === 302 && str_contains($gB, 'di luar radius') && $kC === 302 && str_contains($gC, 'tidak ditemukan')
            && $kD === 302 && in_array('foto', $gD, true) && $kE === 302 && str_contains($gE, 'belum absen masuk') && Attendance::count() === $jml,
            '4.2 Ditolak: masuk dua kali, HR di luar radius, karyawan perusahaan lain, tanpa foto, pulang sebelum masuk (tidak ada absen tersimpan)', "{$gA} | {$gB} | {$gC} | {$gE}");

        Carbon::setTestNow(Carbon::parse('2026-12-21 16:00', config('app.timezone')));
        [$k3] = $this->web($hr, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $andi->id, 'aksi' => 'pulang', 'alasan' => 'HP Andi masih rusak'], ['foto' => $this->gambar('andi3.png')]);
        $a = $a->fresh();
        $this->berkas[] = (string) $a->photo_out;
        $this->cek($k3 === 302 && substr((string) $a->time_out, 0, 5) === '16:00' && $a->out_method === 'hr_web' && (int) $a->early_leave_minutes > 0
            && $a->photo_out && File::exists(public_path($a->photo_out)) && str_contains((string) $a->note, 'Pulang: Ditandai HR'),
            '4.3 HR menandai pulang Andi 16:00: pulang cepat dihitung, foto pulang tersimpan, catatan pulang ditambahkan', "{$k3} " . json_encode($a->only(['time_out', 'early_leave_minutes', 'out_method'])));

        // ---------- 5. Analitik ----------
        $this->line('<comment>-- 5. Analitik --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/analitik?bulan=2026-12');
        [$k2, $h2] = $this->web($hr, 'GET', '/hr/analitik/karyawan/' . $andi->id . '?bulan=2026-12');
        [$k3] = $this->web($hr, 'GET', '/hr/analitik/karyawan/' . $orangLain->id . '?bulan=2026-12');
        $this->cek($k1 === 200 && str_contains($h1, 'Desember 2026') && str_contains($h1, 'Paling sering terlambat') && str_contains($h1, 'Andi C5')
            && $k2 === 200 && str_contains($h2, 'Andi C5') && str_contains($h2, '21/12/2026') && $k3 === 404,
            '5.1 Analitik bulanan (ringkasan, per hari, paling sering telat) & detail per karyawan; karyawan perusahaan lain 404',
            "{$k1}/{$k2}/{$k3} label=" . (int) str_contains($h1, 'Desember 2026') . ' top=' . (int) str_contains($h1, 'Paling sering terlambat') . ' andi=' . (int) str_contains($h1, 'Andi C5')
            . ' nama2=' . (int) str_contains($h2, 'Andi C5') . ' tgl=' . (int) str_contains($h2, '21/12/2026') . ' ' . $this->galatTerakhir);

        // ---------- 6. Unduhan PDF ----------
        $this->line('<comment>-- 6. Unduhan PDF --</comment>');
        [$k1, $h1] = $this->web($hr, 'GET', '/hr/unduhan');
        $pdf = [];
        foreach (['izin?bulan=12&tahun=2026&status=approved', 'cuti?tahun=2026', 'lembur?tahun=2026', 'libur?tahun=2026', 'catatan?bulan=12&tahun=2026', 'shift', 'jadwal?status=upcoming'] as $u) {
            [$k, $isi, , , $jenis] = $this->web($hr, 'GET', '/hr/unduhan/' . $u);
            $pdf[strtok($u, '?')] = $k === 200 && str_contains($jenis, 'pdf') && str_starts_with($isi, '%PDF');
        }
        [$k2] = $this->web($hr, 'GET', '/hr/unduhan/xyz');
        [$k3] = $this->web($hr, 'GET', '/hr/unduhan/izin?status=asal');
        $gagalPdf = array_keys(array_filter($pdf, fn ($x) => ! $x));
        $this->cek($k1 === 200 && str_contains($h1, 'Hari libur perusahaan') && ! $gagalPdf && $k2 === 404 && $k3 === 302,
            '6.1 7 unduhan PDF (izin, cuti, lembur, libur, catatan, shift, jadwal) dibuat pembuat PDF aplikasi; jenis asing 404; status asal ditolak',
            "{$k1}/{$k2}/{$k3} gagal: " . implode(',', $gagalPdf) . " {$this->galatTerakhir}");

        // ---------- 7. Akses & menu ----------
        $this->line('<comment>-- 7. Akses & menu --</comment>');
        [$k1] = $this->web($andi, 'GET', '/hr/pengaturan/perusahaan');
        [$k2] = $this->web($andi, 'POST', '/hr/absensi/tandai', $di + ['employee_id' => $budi->id, 'aksi' => 'masuk', 'alasan' => 'karyawan coba'], ['foto' => $this->gambar('budi3.png')]);
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'expired', 'expires_at' => now()->subDays(30)]);
        [$k3] = $this->web($hr, 'GET', '/hr/pengaturan/perusahaan');
        CompanySubscription::where('company_id', $pt->id)->update(['status' => 'active', 'expires_at' => now()->addDays(30)]);
        $menu = collect(TenantMenu::untuk($hr->fresh()))->flatten(1)->pluck('label')->all();
        $perlu = ['Tandai Absen Manual', 'Analitik', 'Unduhan PDF', 'Profil Perusahaan', 'Lokasi & Jam Absen', 'Hari Kerja & Notifikasi'];
        $kurang = array_values(array_diff($perlu, $menu));
        $this->cek($k1 === 302 && $k2 === 302 && ! Attendance::where('user_id', $budi->id)->exists() && $k3 === 402 && ! $kurang,
            '7.1 Karyawan tidak bisa membuka / memakai halaman HR; langganan habis = terkunci 402; menu HR punya 6 menu baru', "{$k1}/{$k2}/{$k3} kurang: " . implode(', ', $kurang));
    }

    private function gambar(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c5');
        file_put_contents($p, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function berkasTeks(string $nama): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'c5');
        file_put_contents($p, 'ini bukan gambar');

        return new UploadedFile($p, $nama, 'image/png', null, true);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-c5-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C5',
            'latitude' => '-7.5600000', 'longitude' => '110.8200000', 'radius_km' => '0.1', 'time_in' => '08:00', 'time_out' => '17:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $nama, 'email' => 'uji-c5-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c5'),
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
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.5', 'HTTP_REFERER' => url('/hr')]));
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
