<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\Payment\SubscriptionController;
use App\Http\Requests\Api\Subscription\SelectPlanRequest;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Providers\SchoolServiceProvider;
use App\Services\School\SchoolQuota;
use App\Services\School\SchoolTenantService;
use App\Services\School\StudentImportService;
use App\Services\SubscriptionService;
use App\Support\School\SchoolGate;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S8a: uji penyambungan modul sekolah ke sistem langganan.
 *
 *   php artisan school:test-s8a        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file uji sementara dihapus.
 * Tidak ada pemanggilan ke Midtrans (uji pilih paket berhenti di pemeriksaan kuota, sebelum invoice dibuat).
 */
class SchoolTestS8a extends Command
{
    protected $signature = 'school:test-s8a';

    protected $description = 'Tahap S8a: uji gerbang langganan sekolah, kuota siswa, penyiapan tenant, paket per jenis lembaga (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'subscription_invoices', 'va_payments',
        'school_units', 'students', 'student_attendances', 'school_audit_logs', 'personal_access_tokens'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S8a: penyambungan langganan sekolah ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $kolom = array_filter(['max_students', 'company_type'], fn ($k) => !Schema::hasColumn('subscription_plans', $k));
        $this->cek(!$kolom, 'Kolom subscription_plans.max_students & company_type ada', 'kurang: ' . implode(', ', $kolom));
        $this->cek(app()->getProvider(SchoolServiceProvider::class) !== null, 'SchoolServiceProvider terdaftar di config/app.php');
        if ($kolom) {
            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $konfigBilling = config('subscription.billing_roles');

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
            auth()->guard()->forgetUser();
            config(['subscription.billing_roles' => $konfigBilling]);
            foreach ($this->fileUji as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(!$beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Asia/Jakarta'));
        config(['subscription.billing_roles.school' => 'admin', 'subscription.billing_roles.company' => config('subscription.billing_roles.company') ?? 'hr']);

        $umum = $this->paket(['name' => 'UJI Paket Umum', 'is_free' => false, 'price' => 100000]);
        $trialUmum = $this->paket(['name' => 'UJI Trial Umum', 'is_free' => true, 'price' => 0, 'duration_days' => 7]);
        $trialSekolah = $this->paket(['name' => 'UJI Trial Sekolah', 'is_free' => true, 'price' => 0, 'duration_days' => 14, 'company_type' => 'school']);
        $sekolah3 = $this->paket(['name' => 'UJI Sekolah 3 Siswa', 'is_free' => false, 'price' => 150000, 'company_type' => 'school', 'max_students' => 3]);
        $sekolah2 = $this->paket(['name' => 'UJI Sekolah 2 Siswa', 'is_free' => false, 'price' => 90000, 'company_type' => 'school', 'max_students' => 2]);

        // ---------- 1. Penyiapan tenant sekolah ----------
        $this->line('<comment>-- 1. Penyiapan tenant sekolah --</comment>');
        $s = $this->lembaga('school', 'UJI S8a Sekolah Pondok', ['work_days' => '[1,2,3,4,5,6]', 'is_boarding' => true, 'timezone' => 'Asia/Makassar']);
        $unit = SchoolUnit::forSchool($s->id)->first();
        $this->cek($unit && $unit->name === 'UJI S8a Sekolah Pondok' && $unit->jenjang === 'lainnya' && $unit->is_boarding === true && $unit->school_days === '1,2,3,4,5,6' && $unit->timezone === 'Asia/Makassar',
            '1.1 Lembaga sekolah baru otomatis punya unit pertama (nama, hari kerja -> hari sekolah, zona waktu, pondok)', json_encode($unit?->only(['name', 'jenjang', 'school_days', 'timezone'])));
        $p = $this->lembaga('company', 'UJI S8a Perusahaan');
        $this->cek(!SchoolUnit::forSchool($p->id)->exists(), '1.2 Lembaga perusahaan tidak disentuh (tidak dibuatkan unit sekolah)');
        $this->cek(app(SchoolTenantService::class)->siapkan($s) === null && SchoolUnit::forSchool($s->id)->count() === 1, '1.3 Penyiapan aman diulang (tidak membuat unit dobel)');
        $lama = (int) DB::table('companies')->insertGetId($this->dataLembaga('school', 'UJI S8a Sekolah Lama'));
        $kode = Artisan::call('school:setup-tenant', ['--company' => (string) $lama, '--jenjang' => 'smp']);
        $o1 = Artisan::output();
        Artisan::call('school:setup-tenant', ['--company' => (string) $lama]);
        $o2 = Artisan::output();
        $this->cek($kode === 0 && SchoolUnit::forSchool($lama)->value('jenjang') === 'smp' && str_contains($o1, 'dibuat') && str_contains($o2, 'sudah punya unit'),
            '1.4 school:setup-tenant menyiapkan sekolah lama (dengan jenjang) dan melewati yang sudah siap', mb_substr($o1 . $o2, 0, 160));
        $jadi = $this->lembaga('company', 'UJI S8a Berubah Jadi Sekolah');
        $jadi->forceFill(['type' => 'school'])->save();
        $this->cek(SchoolUnit::forSchool($jadi->id)->exists(), '1.5 Lembaga yang diubah menjadi sekolah ikut disiapkan');
        $admin = $this->buatUser($s->id, 'admin', 'Admin Sekolah S8a');
        $this->cek($admin->isBillingManager(), '1.6 Admin sekolah adalah penanggung jawab billing (boleh bayar langganan)');

        // ---------- 2. Gerbang langganan ----------
        $this->newLine();
        $this->line('<comment>-- 2. Gerbang langganan sekolah --</comment>');
        $st = SchoolGate::status($s->id);
        $this->cek(!$st['boleh'] && $st['kode'] === SchoolGate::BELUM, '2.1 Belum berlangganan: sekolah terkunci', $st['kode']);
        $sub = $this->langganan($s->id, $trialSekolah->id, 'trial', now()->addDays(10));
        $st = SchoolGate::status($s->id);
        $this->cek($st['boleh'] && $st['kode'] === SchoolGate::OK && $st['langganan'] === 'trial', '2.2 Trial aktif: sekolah boleh beroperasi', $st['kode']);
        $sub->forceFill(['status' => 'active', 'expires_at' => now()->subDay()])->save();
        $st = SchoolGate::status($s->id);
        $harapan = CompanySubscription::graceDays() >= 2 ? [true, SchoolGate::TOLERANSI] : [false, SchoolGate::HABIS];
        $this->cek($st['boleh'] === $harapan[0] && $st['kode'] === $harapan[1], '2.3 Lewat 1 hari dari masa aktif: masih boleh selama masa toleransi (' . CompanySubscription::graceDays() . ' hari)', $st['kode']);
        $sub->refresh()->forceFill(['status' => 'active', 'expires_at' => now()->subDays(40)])->save();
        $st = SchoolGate::status($s->id);
        $this->cek(!$st['boleh'] && $st['kode'] === SchoolGate::HABIS && $sub->fresh()->status === 'expired', '2.4 Lewat masa toleransi: terkunci, status langganan ikut dirapikan jadi expired', $st['kode']);
        // refresh(): syncStatus() di gerbang mengubah status di DB lewat instance lain; tanpa refresh, status 'active' dianggap tidak berubah dan tidak disimpan
        $sub->refresh()->forceFill(['status' => 'active', 'expires_at' => now()->addDays(30)])->save();
        $s->forceFill(['is_active' => false, 'suspend_reason' => 'Uji suspend'])->save();
        $st = SchoolGate::status($s->id);
        $this->cek(!$st['boleh'] && $st['kode'] === SchoolGate::NONAKTIF && str_contains($st['pesan'], 'Uji suspend'), '2.5 Disuspend super admin: terkunci walaupun langganan aktif', $st['kode']);
        $s->forceFill(['is_active' => true, 'suspend_reason' => null])->save();
        $this->cek(SchoolGate::status($p->id)['kode'] === SchoolGate::BUKAN, '2.6 Lembaga perusahaan bukan urusan gerbang sekolah');

        $aktif = $this->lembaga('school', 'UJI S8a Aktif');
        $this->langganan($aktif->id, $umum->id, 'active', now()->addDays(30));
        $habis = $this->lembaga('school', 'UJI S8a Habis');
        $this->langganan($habis->id, $umum->id, 'expired', now()->subDays(60));
        $ids = SchoolGate::idAktif(null, $dilewati);
        $milikUji = array_values(array_intersect($ids, [$s->id, $aktif->id, $habis->id, $lama, $jadi->id]));
        sort($milikUji);
        $kodeHabis = collect($dilewati)->firstWhere('company_id', $habis->id)['kode'] ?? null;
        $harapanAktif = [$s->id, $aktif->id];
        sort($harapanAktif);
        $this->cek($milikUji === $harapanAktif && $kodeHabis === SchoolGate::HABIS, '2.7 Daftar sekolah aktif untuk scheduler hanya berisi sekolah yang boleh beroperasi', json_encode($milikUji));

        // ---------- 3. Scheduler melewati sekolah terkunci ----------
        $this->newLine();
        $this->line('<comment>-- 3. Scheduler melewati sekolah terkunci --</comment>');
        $siswaHabis = SchoolContext::run($habis->id, fn () => Student::create(['school_unit_id' => SchoolUnit::forSchool($habis->id)->value('id'), 'nis' => 'S8A-H1', 'name' => 'Siswa Sekolah Habis', 'gender' => 'L']));
        $siswaAktif = SchoolContext::run($aktif->id, fn () => Student::create(['school_unit_id' => SchoolUnit::forSchool($aktif->id)->value('id'), 'nis' => 'S8A-A1', 'name' => 'Siswa Sekolah Aktif', 'gender' => 'P']));
        Artisan::call('school:mark-absent', ['--company' => (string) $habis->id, '--date' => '2026-12-14', '--tanpa-pegawai' => true]);
        $oh = Artisan::output();
        $this->cek(str_contains($oh, 'dilewati: ' . SchoolGate::HABIS) && !DB::table('student_attendances')->where('student_id', $siswaHabis->id)->exists(),
            '3.1 Alpa otomatis TIDAK dijalankan untuk sekolah yang langganannya habis (mencegah alpa massal)', trim($oh));
        Artisan::call('school:mark-absent', ['--company' => (string) $aktif->id, '--date' => '2026-12-14', '--tanpa-pegawai' => true]);
        $this->cek(DB::table('student_attendances')->where('student_id', $siswaAktif->id)->value('status') === 'alpa', '3.2 Sekolah yang aktif tetap diproses seperti biasa');
        Artisan::call('school:activity-absent', ['--company' => (string) $habis->id, '--date' => '2026-12-14']);
        $oa = Artisan::output();
        Artisan::call('school:boarding-overdue', ['--company' => (string) $habis->id]);
        $ob = Artisan::output();
        $kp = Artisan::call('school:points-sync', ['--company' => (string) $habis->id]);
        $this->cek(str_contains($oa, 'dilewati') && str_contains($ob, 'dilewati') && $kp === 0, '3.3 Kegiatan, asrama, dan poin otomatis juga melewati sekolah terkunci', trim($oa . ' | ' . $ob));

        // ---------- 4. Kuota siswa ----------
        $this->newLine();
        $this->line('<comment>-- 4. Kuota siswa dari paket --</comment>');
        $q = $this->lembaga('school', 'UJI S8a Kuota');
        $this->langganan($q->id, $sekolah3->id, 'active', now()->addDays(30));
        $unitQ = SchoolUnit::forSchool($q->id)->value('id');
        $buat = fn (string $nis) => SchoolContext::run($q->id, fn () => Student::create(['school_unit_id' => $unitQ, 'nis' => $nis, 'name' => "Siswa {$nis}", 'gender' => 'L']));
        $tiga = [$buat('Q1'), $buat('Q2'), $buat('Q3')];
        $this->harusGagal(fn () => $buat('Q4'), 'Kuota siswa', '4.1 Paket 3 siswa: siswa ke-4 ditolak dengan pesan jelas');
        SchoolContext::run($q->id, fn () => $tiga[0]->fresh()->markLeft('keluar', Carbon::parse('2026-12-14')));
        $q4 = $buat('Q4');
        $this->cek($q4->exists, '4.2 Siswa yang keluar tidak memakan kuota (siswa baru bisa ditambahkan)');
        $this->harusGagal(fn () => SchoolContext::run($q->id, fn () => $tiga[0]->fresh()->forceFill(['status' => 'aktif'])->save()), 'Kuota siswa', '4.3 Mengaktifkan kembali siswa juga diperiksa kuotanya');
        $csv = $this->temp('impor_kuota.csv');
        file_put_contents($csv, "nis;nama;jk\r\nQ5;Siswa Q5;L\r\nQ6;Siswa Q6;P\r\n");
        $h = app(StudentImportService::class)->import($q->id, $csv, true);
        $this->cek(!$h['disimpan'] && str_contains(implode(' ', $h['errors']), 'Kuota siswa') && !DB::table('students')->where('company_id', $q->id)->whereIn('nis', ['Q5', 'Q6'])->exists(),
            '4.4 Impor siswa ditolak seluruhnya bila melebihi sisa kuota', implode(' | ', $h['errors']));
        $kuota = app(SchoolQuota::class);
        $this->cek($kuota->jumlahSiswaAktif($q->id) === 3 && $kuota->sisaSiswa($q->id) === 0 && $kuota->sisaSiswa($aktif->id) === null,
            '4.5 Hitungan kuota: 3 siswa aktif, sisa 0; paket tanpa batas = tidak dibatasi');
        Artisan::call('school:tenants');
        $ot = Artisan::output();
        $this->cek(str_contains($ot, 'UJI S8a Kuota') && str_contains($ot, '3 / 3') && str_contains($ot, SchoolGate::HABIS), '4.6 school:tenants menampilkan status & pemakaian kuota tiap sekolah', mb_substr($ot, 0, 160));

        // ---------- 5. Paket per jenis lembaga ----------
        $this->newLine();
        $this->line('<comment>-- 5. Paket per jenis lembaga --</comment>');
        $baru = $this->lembaga('school', 'UJI S8a Sekolah Baru');
        $tr = app(SubscriptionService::class)->startTrial($baru);
        $this->cek((int) $tr->plan_id === $trialSekolah->id && $tr->status === 'trial', '5.1 Trial sekolah memakai paket trial khusus sekolah', "plan={$tr->plan_id}");
        $trP = app(SubscriptionService::class)->startTrial($p);
        $this->cek(SubscriptionPlan::find($trP->plan_id)?->company_type === null, '5.2 Trial perusahaan tetap memakai paket trial umum (bukan paket sekolah)', "plan={$trP->plan_id}");

        $hrP = $this->buatUser($p->id, 'hr', 'HR Perusahaan S8a');
        $slugUntuk = function (User $u) {
            auth()->setUser($u);
            $data = app(SubscriptionController::class)->plans()->getData(true)['data'] ?? [];

            return collect($data)->keyBy('slug');
        };
        $lihatSekolah = $slugUntuk($admin);
        $lihatPerusahaan = $slugUntuk($hrP);
        $this->cek($lihatSekolah->has($sekolah3->slug) && $lihatSekolah->has($umum->slug) && (int) ($lihatSekolah[$sekolah3->slug]['max_students'] ?? 0) === 3
            && !$lihatPerusahaan->has($sekolah3->slug) && !$lihatPerusahaan->has($trialSekolah->slug) && $lihatPerusahaan->has($umum->slug),
            '5.3 Daftar paket di aplikasi: sekolah melihat paket sekolah + umum (dengan batas siswa); perusahaan hanya paket umum');

        $adminQ = $this->buatUser($q->id, 'admin', 'Admin Kuota S8a');
        $pilih = function (User $u, SubscriptionPlan $paket) {
            $req = SelectPlanRequest::create('/api/v1/subscriptions/select', 'POST', ['plan_slug' => $paket->slug, 'bank' => 'bca']);
            $req->setUserResolver(fn () => $u);

            return app(SubscriptionController::class)->selectPlan($req);
        };
        $r = $pilih($adminQ, $sekolah2);
        $this->cek($r->getStatusCode() === 422 && str_contains((string) ($r->getData(true)['message'] ?? ''), 'lebih besar') && !DB::table('subscription_invoices')->where('company_id', $q->id)->exists(),
            '5.4 Pilih paket yang lebih kecil dari jumlah siswa aktif ditolak sebelum invoice dibuat', (string) ($r->getData(true)['message'] ?? $r->getStatusCode()));
        $this->harusGagal(fn () => $pilih($hrP, $sekolah3), 'No query results', '5.5 Perusahaan tidak bisa membeli paket khusus sekolah');
    }

    // =================================================================
    // Pembantu
    // =================================================================

    private function paket(array $isi): SubscriptionPlan
    {
        return SubscriptionPlan::create($isi + [
            'slug'          => 'uji-s8a-' . Str::lower(Str::random(8)),
            'description'   => 'Paket uji S8a',
            'duration_days' => 30,
            'is_popular'    => false,
            'is_active'     => true,
            'sort_order'    => 250,
        ]);
    }

    private function dataLembaga(string $jenis, string $nama, array $tambahan = []): array
    {
        return $tambahan + [
            'name'       => $nama,
            'email'      => 'uji-s8a-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'    => 'Alamat uji S8a',
            'latitude'   => '-7.0',
            'longitude'  => '110.0',
            'radius_km'  => '0.1',
            'time_in'    => '07:00',
            'time_out'   => '15:00',
            'work_days'  => '[1,2,3,4,5]',
            'timezone'   => 'Asia/Jakarta',
            'type'       => $jenis,
            'is_boarding' => false,
            'is_active'  => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function lembaga(string $jenis, string $nama, array $tambahan = []): Company
    {
        $c = new Company();
        $c->forceFill($this->dataLembaga($jenis, $nama, $tambahan))->save();

        return $c->fresh();
    }

    private function langganan(int $companyId, int $planId, string $status, Carbon $berakhir): CompanySubscription
    {
        return CompanySubscription::create([
            'company_id'     => $companyId,
            'plan_id'        => $planId,
            'status'         => $status,
            'started_at'     => now()->subDays(60),
            'expires_at'     => $berakhir,
            'has_used_trial' => $status === 'trial',
        ]);
    }

    private function buatUser(int $companyId, string $role, string $nama): User
    {
        $user = new User();
        $user->forceFill([
            'name'       => $nama,
            'email'      => 'uji-s8a-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => 'rahasia-uji-s8a',
        ])->save();

        return $user->fresh();
    }

    private function temp(string $nama): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s8a_' . getmypid() . '_' . $nama;
        $this->fileUji[] = $path;

        return $path;
    }

    private function hitungData(): array
    {
        $hasil = [];
        foreach (self::HITUNG as $tabel) {
            $hasil[$tabel] = Schema::hasTable($tabel) ? DB::table($tabel)->count() : -1;
        }

        return $hasil;
    }

    private function harusGagal(callable $aksi, string $pesanHarusMemuat, string $nama): void
    {
        try {
            $aksi();
            $this->cek(false, $nama, 'TIDAK ditolak, padahal seharusnya ditolak');
        } catch (Throwable $e) {
            $cocok = stripos($e->getMessage(), $pesanHarusMemuat) !== false;
            $this->cek($cocok, $nama, 'ditolak dengan alasan lain: ' . mb_substr($e->getMessage(), 0, 160));
        }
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
