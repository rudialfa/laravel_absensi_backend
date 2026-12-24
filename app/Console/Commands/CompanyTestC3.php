<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\RfidCardService;
use App\Support\Pdf\Kop;
use App\Support\Pdf\PdfTabel;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Tahap C3: semua unduhan penanggung jawab menjadi PDF dengan kop lembaga; PDF lama ikut memakai kop.
 *
 *   php artisan company:test-c3        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. Logo uji di public/image/c3uji dihapus lagi.
 */
class CompanyTestC3 extends Command
{
    protected $signature = 'company:test-c3';

    protected $description = 'Tahap C3: uji unduhan PDF + kop lembaga (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units', 'audit_logs'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $token = [];

    private ?string $logo = null;

    public function handle(): int
    {
        $this->info('=== Uji tahap C3: unduhan PDF + kop lembaga ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(class_exists(Kop::class) && class_exists(PdfTabel::class) && view()->exists('pdf._kop') && view()->exists('pdf._tabel'), 'Kelas Kop & PdfTabel, tampilan kop & tabel PDF ada');
        $tanpaKop = collect(glob(resource_path('views/pdf/*.blade.php')))
            ->reject(fn ($f) => str_starts_with(basename($f), '_'))
            ->reject(fn ($f) => str_contains((string) file_get_contents($f), "@include('pdf._kop'"))->map(fn ($f) => basename($f))->values()->all();
        $this->cek(! $tanpaKop, 'Semua PDF lama (aplikasi & web) memakai kop lembaga', implode(', ', $tanpaKop));
        $sisaExcel = [];
        foreach (glob(app_path('Http/Controllers/Web/{Hr,Pondok,School}/*.php'), GLOB_BRACE) as $f) {
            foreach (explode("\n", (string) file_get_contents($f)) as $baris) {
                if (str_contains($baris, 'Spreadsheet::unduh(') && ! str_contains($baris, "'siswa_'") && ! str_contains($baris, "'jadwal_'") && ! str_contains($baris, "'kode_aktivasi_wali_'")) {
                    $sisaExcel[] = basename($f);
                }
            }
        }
        $this->cek(! $sisaExcel, 'Unduhan web penanggung jawab memakai PDF (kecuali siswa & jadwal untuk impor ulang, kode aktivasi wali)', implode(', ', $sisaExcel));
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
            PdfTabel::$paksa = null;
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            if ($this->logo && is_file(public_path($this->logo))) {
                @unlink(public_path($this->logo));
            }
            @rmdir(public_path('image/c3uji'));
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $this->cek(! is_dir(public_path('image/c3uji')), 'Logo uji sudah dihapus dari public/image/c3uji');

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00', config('app.timezone')));
        $plan = SubscriptionPlan::create([
            'name' => 'UJI C3 Bulanan', 'slug' => 'uji-c3-' . Str::lower(Str::random(8)), 'description' => 'Paket uji C3', 'duration_days' => 30,
            'price' => 20000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 252,
        ]);
        @mkdir(public_path('image/c3uji'), 0775, true);
        $this->logo = 'image/c3uji/logo-' . Str::lower(Str::random(8)) . '.png';
        file_put_contents(public_path($this->logo), base64_decode(self::PNG));

        $pt = $this->lembaga('UJI C3 PT Kop Jaya', 'company', ['image_url' => $this->logo, 'address' => 'Jl. Kop No. 3, Solo']);
        $lain = $this->lembaga('UJI C3 PT Lain Sekali', 'company');
        $pondok = $this->lembaga('UJI C3 Pondok Kop', 'pesantren');
        $sekolah = $this->lembaga('UJI C3 SMP Kop', 'school', ['address' => '']);
        foreach ([$pt, $lain, $pondok, $sekolah] as $c) {
            $this->langganan($c, $plan);
        }

        // ---------- 1. Kop ----------
        $this->line('<comment>-- 1. Kop lembaga --</comment>');
        $k1 = Kop::untuk($pt);
        $this->cek($k1['nama'] === 'UJI C3 PT Kop Jaya' && $k1['alamat'] === 'Jl. Kop No. 3, Solo' && str_contains((string) $k1['kontak'], 'Email: ' . $pt->email)
            && str_starts_with((string) $k1['logo'], 'data:image/png;base64,'), '1.1 Kop perusahaan: nama, alamat, email, logo (data URI)');
        $unit = SchoolUnit::forSchool($sekolah->id)->first() ?? SchoolUnit::withoutGlobalScopes()->where('company_id', $sekolah->id)->first();
        if ($unit) {
            DB::table('school_units')->where('id', $unit->id)->update(['npsn' => '20301234', 'phone' => '0271-777888', 'address' => 'Jl. Sekolah 7, Klaten']);
        }
        $k2 = Kop::untuk($sekolah);
        $html = view('pdf._kop', ['kop' => $k2])->render();
        $this->cek($unit && str_contains((string) $k2['kontak'], 'NPSN 20301234') && str_contains((string) $k2['kontak'], 'Telp. 0271-777888')
            && $k2['alamat'] === 'Jl. Sekolah 7, Klaten' && $k2['logo'] === null && str_contains($html, 'UJI C3 SMP Kop') && str_contains($html, 'text-align:center'),
            '1.2 Kop sekolah: NPSN & telepon dari unit, alamat unit bila alamat lembaga kosong; tanpa logo = tengah');
        $this->cek(Kop::logo('../../.env') === null && Kop::logo('image/tidak-ada.png') === null && Kop::logo('https://contoh.test/a.png') === null
            && Kop::untuk(null)['nama'] === null,
            '1.3 Logo hanya dari berkas gambar di public (bukan .env / alamat luar); tanpa lembaga = tanpa kop');
        $this->cek(PdfTabel::teks(1500000.0) === '1.500.000' && PdfTabel::teks(66.67) === '66,67' && PdfTabel::teks(20) === '20' && PdfTabel::teks(true) === 'Ya'
            && PdfTabel::judul('rekap-absensi-santri-2026-12', 'x') === 'Rekap Absensi Santri' && PdfTabel::judul('rekap-absensi-2026-12', 'x') === 'Rekap Absensi Karyawan',
            '1.4 Angka rupiah & desimal dirapikan; judul laporan menurut jenis unduhan');

        // ---------- 2. Web HR ----------
        $this->line('<comment>-- 2. Unduhan web HR --</comment>');
        $hr = $this->buatUser($pt->id, 'hr', 'HR Kop C3');
        $this->buatUser($pt->id, 'employee', 'Karyawan Kop C3', ['department' => 'Gudang']);
        $this->buatUser($lain->id, 'employee', 'Karyawan Lain Bocor C3');
        PdfTabel::$paksa = 'pdf';
        $this->cekPdf($hr, [
            '/hr/absensi/unduh?tanggal=2026-12-19' => 'Absensi Harian Karyawan',
            '/hr/absensi/rekap/unduh?bulan=2026-12' => 'Rekap Absensi Karyawan',
            '/hr/karyawan/unduh?status=semua' => 'Daftar Karyawan',
            '/hr/pinjaman/unduh' => 'Rekap Pinjaman Karyawan',
            '/hr/payroll/unduh?bulan=2026-12' => 'Rekap Payroll Karyawan',
            '/hr/laporan/harian/unduh?dari=2026-12-01&sampai=2026-12-19' => 'Laporan Harian Karyawan',
            '/hr/laporan/bulanan/unduh?bulan=2026-12' => 'Laporan Bulanan Karyawan',
            '/hr/laporan/kpi/unduh?bulan=2026-12' => 'Nilai KPI Karyawan',
        ], 'UJI C3 PT Kop Jaya', '2.1 HR: 8 unduhan jadi PDF berkop (nama, logo), judul jelas, data perusahaan lain tidak ikut');
        $html = (string) PdfTabel::$htmlTerakhir;
        $h = $this->web($hr, '/hr/karyawan?status=semua');
        $this->cek(str_contains((string) $this->htmlDari('/hr/karyawan/unduh?status=semua', $hr), 'Karyawan Kop C3')
            && ! str_contains((string) PdfTabel::$htmlTerakhir, 'Karyawan Lain Bocor C3') && str_contains((string) PdfTabel::$htmlTerakhir, 'data:image/png;base64,')
            && $h[0] === 200 && str_contains($h[1], 'fa-file-pdf') && ! str_contains($h[1], 'fa-file-excel'),
            '2.2 Isi PDF karyawan benar (logo ikut); tombol di halaman menjadi PDF', (string) $h[0]);

        // ---------- 3. Web ustadz ----------
        $this->line('<comment>-- 3. Unduhan web ustadz --</comment>');
        $ust = $this->buatUser($pondok->id, 'ustadz', 'Ustadz Kop C3');
        $this->buatUser($pondok->id, 'santri', 'Santri Kop C3', ['department' => 'Kelas 1']);
        $this->cekPdf($ust, [
            '/pondok/absensi/unduh?tanggal=2026-12-19' => 'Absensi Harian Santri',
            '/pondok/absensi/rekap/unduh?bulan=2026-12' => 'Rekap Absensi Santri',
            '/pondok/mutabaah/unduh' => "Mutaba&#039;ah Harian Santri",
            '/pondok/santri/unduh' => 'Daftar Santri',
        ], 'UJI C3 Pondok Kop', '3.1 Ustadz: 4 unduhan jadi PDF berkop');
        $this->cek(str_contains((string) $this->htmlDari('/pondok/santri/unduh', $ust), 'Santri Kop C3'), '3.2 Isi PDF santri benar');

        // ---------- 4. Web sekolah ----------
        $this->line('<comment>-- 4. Unduhan web sekolah --</comment>');
        $adm = $this->buatUser($sekolah->id, 'admin', 'Admin Kop C3');
        $kelas = SchoolContext::run($sekolah->id, function () use ($sekolah) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $unit = SchoolUnit::forSchool($sekolah->id)->first();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7, 'is_active' => true])->save();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'C3-001', 'name' => 'Siswa Kop C3', 'gender' => 'L', 'status' => 'aktif'])->save();
            $s->assignToClass($k, 'masuk');
            $g = Guardian::create(['name' => 'Wali Kop C3', 'phone' => '081277770333']);
            $g->linkStudent($s, 'ayah', true);
            app(RfidCardService::class)->assign($s, 'C3C3C301');

            return $k;
        });
        $this->cekPdf($adm, [
            '/sekolah/kelas/' . $kelas->id . '/unduh' => 'Daftar Siswa per Kelas',
            '/sekolah/wali/unduh' => 'Daftar Wali Murid',
            '/sekolah/kartu/unduh?status=semua' => 'Daftar Kartu RFID',
            '/sekolah/guru-staf/unduh?status=semua' => 'Daftar Guru &amp; Staf',
            '/sekolah/poin/unduh?kelas=' . $kelas->id => 'Rekap Poin Siswa',
            '/sekolah/absensi/rekap/unduh?dari=2026-12-01&sampai=2026-12-19&kelas=' . $kelas->id => 'Rekap Absensi Siswa',
            '/sekolah/absensi-pegawai/rekap/unduh?dari=2026-12-01&sampai=2026-12-19' => 'Rekap Absensi Guru &amp; Staf',
        ], 'UJI C3 SMP Kop', '4.1 Admin sekolah: 7 unduhan jadi PDF berkop (NPSN)', 'NPSN 20301234');
        $this->cek(str_contains((string) $this->htmlDari('/sekolah/kelas/' . $kelas->id . '/unduh', $adm), 'Siswa Kop C3')
            && str_contains((string) $this->htmlDari('/sekolah/wali/unduh', $adm), 'Wali Kop C3'), '4.2 Isi PDF kelas & wali benar');
        $lain2 = [];
        foreach (['/sekolah/kegiatan/rekap/unduh?dari=2026-12-01&sampai=2026-12-19', '/sekolah/asrama/rekap/unduh?dari=2026-12-01&sampai=2026-12-19',
            '/sekolah/jadwal/jurnal/unduh?dari=2026-12-01&sampai=2026-12-19'] as $u) {
            $r = $this->webRaw($adm, $u);
            $ok = ($r->getStatusCode() === 200 && str_starts_with((string) $r->getContent(), '%PDF')) || $r->getStatusCode() === 302;
            if (! $ok) {
                $lain2[] = $u . ' HTTP ' . $r->getStatusCode();
            }
        }
        $this->cek(! $lain2, '4.3 Rekap kegiatan, asrama, jurnal: PDF (atau kembali dengan pesan bila filter belum dipilih), tidak error', implode(' | ', $lain2));
        $siswa = $this->webRaw($adm, '/sekolah/siswa/unduh');
        $this->cek($siswa->getStatusCode() === 200 && str_contains((string) $siswa->headers->get('Content-Disposition'), '.xlsx'),
            '4.4 Unduh siswa tetap Excel (kolomnya sama dengan template impor)', (string) $siswa->headers->get('Content-Disposition'));

        // ---------- 5. Uji lama & PDF aplikasi ----------
        $this->line('<comment>-- 5. Uji lama & PDF aplikasi --</comment>');
        PdfTabel::$paksa = null;
        $x = $this->webRaw($hr, '/hr/pinjaman/unduh');
        $this->cek(str_contains((string) $x->headers->get('Content-Disposition'), '.xlsx'), '5.1 Dari perintah artisan (uji W1-W9) unduhan tetap Excel; di web = PDF');
        PdfTabel::$paksa = 'pdf';
        $api = [];
        foreach ([[$hr, '/api/company/hr/shifts/export'], [$hr, '/api/company/hr/employees/export'], [$ust, '/api/pesantren/santri/export']] as [$u, $url]) {
            [$k, $isi] = $this->api($u, $url);
            if ($k !== 200 || ! str_starts_with($isi, '%PDF')) {
                $api[] = $url . ' HTTP ' . $k . ' ' . substr($isi, 0, 80);
            }
        }
        $this->cek(! $api, '5.2 PDF aplikasi (shift, karyawan, santri) tetap jadi dengan kop baru', implode(' | ', $api));
    }

    /** @param array<string, string> $daftar url => judul yang harus ada */
    private function cekPdf(User $u, array $daftar, string $nama, string $label, string $tambahan = ''): void
    {
        $salah = [];
        foreach ($daftar as $url => $judul) {
            PdfTabel::$htmlTerakhir = null;
            $r = $this->webRaw($u, $url);
            $isi = (string) $r->getContent();
            $html = (string) PdfTabel::$htmlTerakhir;
            if ($r->getStatusCode() !== 200 || ! str_starts_with($isi, '%PDF') || ! str_contains((string) $r->headers->get('Content-Type'), 'pdf')
                || ! str_contains($html, 'kop-lembaga') || ! str_contains($html, e($nama)) || ! str_contains($html, $judul)
                || str_contains($html, 'UJI C3 PT Lain Sekali') || ($tambahan !== '' && ! str_contains($html, $tambahan))) {
                $salah[] = $url . ' HTTP ' . $r->getStatusCode() . ($html === '' ? ' (bukan PdfTabel)' : '');
            }
        }
        $this->cek(! $salah, $label, implode(' | ', $salah));
    }

    private function htmlDari(string $url, User $u): ?string
    {
        PdfTabel::$htmlTerakhir = null;
        $this->webRaw($u, $url);

        return PdfTabel::$htmlTerakhir;
    }

    private function langganan(Company $c, SubscriptionPlan $plan): CompanySubscription
    {
        return CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
    }

    private function lembaga(string $nama, string $jenis, array $lain = []): Company
    {
        $c = new Company();
        $c->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c3-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji C3',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '16:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-c3-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-c3'),
        ])->save();

        return $u->fresh();
    }

    /** @return array{0: int, 1: string} */
    private function api(User $u, string $url): array
    {
        app('auth')->forgetGuards();
        $token = $this->token[$u->id] ??= $u->createToken('uji-c3')->plainTextToken;
        $res = app(HttpKernel::class)->handle(Request::create($url, 'GET', [], [], [],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'REMOTE_ADDR' => '10.9.8.3']));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent()];
    }

    private function webRaw(User $u, string $url): Response
    {
        app('auth')->forgetGuards();
        app('session.store')->flush();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, 'GET', [], [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.3', 'HTTP_REFERER' => url('/')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return $res;
    }

    /** @return array{0: int, 1: string} */
    private function web(User $u, string $url): array
    {
        $r = $this->webRaw($u, $url);

        return [$r->getStatusCode(), (string) $r->getContent()];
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
