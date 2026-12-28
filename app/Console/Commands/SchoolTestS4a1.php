<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AuditLog;
use App\Models\School\Guardian;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolStaff;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\SchoolContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tahap S4a-1: uji API sekolah untuk admin (pengaturan & data induk) lewat HTTP sungguhan
 * (route + middleware + controller), memakai token Sanctum asli.
 *
 *   php artisan school:test-s4a1        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file sementara dihapus.
 */
class SchoolTestS4a1 extends Command
{
    protected $signature = 'school:test-s4a1';

    protected $description = 'Tahap S4a-1: uji API sekolah (akses, unit & jam, tahun ajaran, kelas, siswa, wali, pegawai, kartu, libur) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units',
        'academic_years', 'semesters', 'school_shifts', 'school_classes', 'school_hour_rules', 'students', 'student_class_histories',
        'guardians', 'guardian_student', 'school_staff', 'rfid_cards', 'school_holidays', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> token per user id */
    private array $token = [];

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S4a-1: API sekolah untuk admin ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Route::has('school.me') && Route::has('school.students.store') && Route::has('school.staff.reset-password'), 'Route API sekolah terdaftar (/api/school/v1/...)');
        $this->cek(isset(app('router')->getMiddleware()['school.api']), 'Middleware school.api terdaftar');

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
        // Pembatas laju (throttle) memakai cache memori selama uji, supaya puluhan permintaan uji tidak kena 429
        config(['cache.default' => 'array', 'cache.limiter' => 'array']);
        // C21b: cache pembatas diganti lewat refleksi (batas bernama seperti "api" tetap terdaftar; Laravel 12 menolak batas yang hilang)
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
            SchoolContext::clear();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            config(['cache.default' => $konfigCache[0], 'cache.limiter' => $konfigCache[1]]);
            $laci->setValue($pembatas, $cacheAsli);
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

        $paket = SubscriptionPlan::create([
            'name' => 'UJI S4a Paket', 'slug' => 'uji-s4a-' . Str::lower(Str::random(8)), 'description' => 'Paket uji S4a',
            'duration_days' => 30, 'price' => 100000, 'is_free' => false, 'company_type' => 'school', 'is_popular' => false, 'is_active' => true, 'sort_order' => 252,
        ]);
        $a = $this->lembaga('school', 'UJI S4a Sekolah A');
        $b = $this->lembaga('school', 'UJI S4a Sekolah B');
        $c = $this->lembaga('school', 'UJI S4a Sekolah C (belum langganan)');
        $p = $this->lembaga('company', 'UJI S4a Perusahaan');
        foreach ([$a, $b] as $s) {
            CompanySubscription::create(['company_id' => $s->id, 'plan_id' => $paket->id, 'status' => 'active',
                'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => false]);
        }

        $adminA = $this->buatUser($a->id, 'admin', 'Admin A S4a');
        $kepsekA = $this->buatUser($a->id, 'kepsek', 'Kepsek A S4a');
        $guruA = $this->buatUser($a->id, 'guru', 'Guru A S4a');
        $adminB = $this->buatUser($b->id, 'admin', 'Admin B S4a');
        $adminC = $this->buatUser($c->id, 'admin', 'Admin C S4a');
        $hrP = $this->buatUser($p->id, 'hr', 'HR Perusahaan S4a');

        $unitA = (int) SchoolUnit::forSchool($a->id)->value('id');
        $unitB = (int) SchoolUnit::forSchool($b->id)->value('id');
        $siswaB = SchoolContext::run($b->id, fn () => Student::create(['school_unit_id' => $unitB, 'nis' => 'S4A-B01', 'name' => 'Siswa Sekolah B', 'gender' => 'P']));

        // ---------- 1. Akses & gerbang ----------
        $this->line('<comment>-- 1. Akses & gerbang --</comment>');
        [$k] = $this->api(null, 'GET', 'me');
        $this->cek($k === 401, '1.1 Tanpa login: ditolak (401)', (string) $k);
        [$k, $j] = $this->api($hrP, 'GET', 'me');
        $this->cek($k === 403 && ($j['code'] ?? '') === 'BUKAN_SEKOLAH', '1.2 Akun perusahaan: ditolak (BUKAN_SEKOLAH)', "{$k} " . ($j['code'] ?? ''));
        [$k, $j] = $this->api($guruA, 'GET', 'me');
        $this->cek($k === 403 && ($j['code'] ?? '') === 'PERAN_DITOLAK', '1.3 Guru: ditolak dari API admin (PERAN_DITOLAK)', "{$k} " . ($j['code'] ?? ''));
        [$k, $j] = $this->api($adminC, 'GET', 'me');
        $this->cek($k === 402 && ($j['code'] ?? '') === 'subscription_locked' && ($j['gate_code'] ?? '') === 'BELUM_BERLANGGANAN',
            '1.4 Sekolah belum berlangganan: terkunci (402, subscription_locked)', "{$k} " . ($j['gate_code'] ?? ''));
        [$k, $j] = $this->api($adminA, 'GET', 'me');
        $this->cek($k === 200 && (int) ($j['data']['sekolah']['id'] ?? 0) === $a->id && count($j['data']['unit'] ?? []) === 1 && ($j['data']['boleh_ubah'] ?? false) === true,
            '1.5 Admin sekolah: /me berisi sekolah, unit, kuota, langganan', (string) $k);
        [$k1] = $this->api($kepsekA, 'GET', 'units');
        [$k2, $j2] = $this->api($kepsekA, 'PUT', "units/{$unitA}", ['check_in_time' => '06:50']);
        $this->cek($k1 === 200 && $k2 === 403 && ($j2['code'] ?? '') === 'PERAN_DITOLAK', '1.6 Kepsek: boleh melihat, tidak boleh mengubah', "{$k1}/{$k2}");

        // ---------- 2. Unit & jam ----------
        $this->newLine();
        $this->line('<comment>-- 2. Unit & aturan jam --</comment>');
        [$k, $j] = $this->api($adminA, 'PUT', "units/{$unitA}", [
            'gate_open_at' => '06:00', 'check_in_time' => '06:45', 'late_after' => '07:00', 'school_days' => '1,2,3,4,5,6', 'notify_guardian_late' => false,
        ]);
        $u = SchoolUnit::find($unitA);
        $this->cek($k === 200 && substr((string) $u->check_in_time, 0, 5) === '06:45' && substr((string) $u->late_after, 0, 5) === '07:00'
            && str_contains((string) $u->school_days, '6') && !$u->notify_guardian_late,
            '2.1 Ubah jam masuk, batas terlambat, hari sekolah, notifikasi wali', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'PUT', "units/{$unitA}", ['late_after' => '06:30']);
        $this->cek($k === 422 && substr((string) SchoolUnit::find($unitA)->late_after, 0, 5) === '07:00', '2.2 Urutan jam tidak masuk akal: ditolak, data tidak berubah', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'PUT', "units/{$unitB}", ['check_in_time' => '05:00']);
        $this->cek($k === 404, '2.3 Unit sekolah lain: tidak ditemukan (404)', (string) $k);
        [$k, $j] = $this->api($adminA, 'POST', 'hour-rules', [
            'school_unit_id' => $unitA, 'name' => 'Jumat pulang cepat', 'applies_to' => 'siswa', 'target' => 'unit', 'day_of_week' => 5, 'check_out_time' => '11:30',
        ]);
        [$k2, $j2] = $this->api($kepsekA, 'GET', "units/{$unitA}/hour-rules");
        $this->cek($k === 201 && $k2 === 200 && count($j2['data'] ?? []) === 1 && SchoolHourRule::where('company_id', $a->id)->count() === 1,
            '2.4 Aturan jam khusus (Jumat pulang 11:30) ditambahkan', "{$k} " . ($j['message'] ?? ''));

        // ---------- 3. Tahun ajaran, semester, shift, kelas ----------
        $this->newLine();
        $this->line('<comment>-- 3. Tahun ajaran, semester, shift, kelas --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'academic-years', ['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30']);
        $tahunId = (int) ($j['data']['id'] ?? 0);
        [$k2] = $this->api($adminA, 'POST', "academic-years/{$tahunId}/activate");
        [, $me] = $this->api($adminA, 'GET', 'me');
        $this->cek($k === 201 && $k2 === 200 && ($me['data']['tahun_ajaran_aktif']['name'] ?? '') === '2026/2027', '3.1 Tahun ajaran dibuat & diaktifkan', "{$k}/{$k2} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'semesters', ['academic_year_id' => $tahunId, 'number' => 1, 'start_date' => '2026-07-13', 'end_date' => '2026-12-31']);
        $semId = (int) ($j['data']['id'] ?? 0);
        [$k2] = $this->api($adminA, 'POST', "semesters/{$semId}/activate");
        [$k3] = $this->api($adminA, 'POST', 'semesters', ['academic_year_id' => $tahunId, 'number' => 1, 'start_date' => '2026-07-13', 'end_date' => '2026-12-31']);
        $this->cek($k === 201 && $k2 === 200 && $k3 === 422, '3.2 Semester dibuat & diaktifkan; semester ganda ditolak', "{$k}/{$k2}/{$k3} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'shifts', ['school_unit_id' => $unitA, 'name' => 'Pagi']);
        $shiftId = (int) ($j['data']['id'] ?? 0);
        [$k1, $j1] = $this->api($adminA, 'POST', 'classes', ['school_unit_id' => $unitA, 'academic_year_id' => $tahunId, 'name' => '7A', 'grade_level' => 7, 'school_shift_id' => $shiftId]);
        [$k2, $j2] = $this->api($adminA, 'POST', 'classes', ['school_unit_id' => $unitA, 'academic_year_id' => $tahunId, 'name' => '7B', 'grade_level' => 7]);
        [$k3] = $this->api($adminA, 'POST', 'classes', ['school_unit_id' => $unitA, 'academic_year_id' => $tahunId, 'name' => '7A', 'grade_level' => 7]);
        $kelasA = (int) ($j1['data']['id'] ?? 0);
        $kelasB = (int) ($j2['data']['id'] ?? 0);
        $this->cek($k === 201 && $k1 === 201 && $k2 === 201 && $k3 === 422, '3.3 Shift & kelas dibuat; nama kelas ganda ditolak', "{$k}/{$k1}/{$k2}/{$k3} " . ($j1['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'PUT', "classes/{$kelasA}", ['homeroom_user_id' => $adminB->id]);
        $this->cek($k === 422, '3.4 Wali kelas dari sekolah lain: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($kepsekA, 'GET', 'classes');
        $this->cek($k === 200 && count($j['data'] ?? []) === 2, '3.5 Daftar kelas tahun ajaran aktif', (string) count($j['data'] ?? []));

        // ---------- 4. Siswa ----------
        $this->newLine();
        $this->line('<comment>-- 4. Siswa --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'students', [
            'school_unit_id' => $unitA, 'class_id' => $kelasA, 'nis' => 'S4A-001', 'name' => 'Siswa Satu', 'gender' => 'L',
            'nik' => '3201010101100001', 'entered_at' => '2026-07-13',
        ]);
        $s1 = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['class']['name'] ?? '') === '7A', '4.1 Siswa ditambahkan langsung ke kelas 7A', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'POST', 'students', ['school_unit_id' => $unitA, 'nis' => 'S4A-001', 'name' => 'Siswa Kembar', 'gender' => 'P']);
        $this->cek($k === 422, '4.2 NIS ganda di sekolah yang sama: ditolak', (string) $k);
        [$k, $j] = $this->api($kepsekA, 'GET', 'students', ['q' => 'S4A-001']);
        [$k2, $j2] = $this->api($kepsekA, 'GET', "students/{$s1}");
        $nik = (string) ($j2['data']['nik'] ?? '');
        $this->cek($k === 200 && (int) ($j['data']['total'] ?? 0) === 1 && $k2 === 200 && $nik !== '' && $nik !== '3201010101100001',
            '4.3 Cari siswa; detail menyamarkan NIK', "{$k}/{$k2} nik={$nik}");
        [$k, $j] = $this->api($adminA, 'PUT', "students/{$s1}", ['name' => 'Siswa Satu Diubah']);
        $this->cek($k === 200 && Student::find($s1)?->name === 'Siswa Satu Diubah', '4.4 Ubah biodata siswa', (string) $k);
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1}/move-class", ['class_id' => $kelasB, 'date' => '2026-12-01']);
        $this->cek($k === 200 && ($j['data']['class']['name'] ?? '') === '7B' && count($j['data']['class_history'] ?? []) === 2,
            '4.5 Pindah kelas 7A -> 7B tercatat di riwayat', "{$k} " . ($j['message'] ?? ''));
        [$k1] = $this->api($adminA, 'POST', "students/{$s1}/leave", ['status' => 'keluar', 'date' => '2026-12-14']);
        [, $jl] = $this->api($adminA, 'GET', 'students', ['q' => 'S4A-001']);
        [$k2] = $this->api($adminA, 'POST', "students/{$s1}/reactivate");
        $this->cek($k1 === 200 && (int) ($jl['data']['total'] ?? -1) === 0 && $k2 === 200 && Student::find($s1)?->status === 'aktif',
            '4.6 Siswa keluar (hilang dari daftar aktif) lalu diaktifkan lagi', "{$k1}/{$k2}");
        [$k1] = $this->api($adminA, 'GET', "students/{$siswaB->id}");
        [$k2] = $this->api($adminA, 'PUT', "students/{$siswaB->id}", ['name' => 'Dibajak']);
        $this->cek($k1 === 404 && $k2 === 404 && Student::find($siswaB->id)?->name === 'Siswa Sekolah B', '4.7 Siswa sekolah lain: tidak bisa dilihat / diubah (404)', "{$k1}/{$k2}");

        $csv = $this->temp('impor_siswa_s4a.csv', "nis;nama;jk\r\nS4A-101;Siswa Impor Satu;L\r\nS4A-102;Siswa Impor Dua;P\r\n");
        [$k1, $j1] = $this->api($adminA, 'POST', 'students/import', ['simpan' => '0'], ['file' => new UploadedFile($csv, 'impor_siswa.csv', 'text/csv', null, true)]);
        $adaSetelahUji = Student::where('company_id', $a->id)->whereIn('nis', ['S4A-101', 'S4A-102'])->count();
        $csv2 = $this->temp('impor_siswa_s4a_2.csv', "nis;nama;jk\r\nS4A-101;Siswa Impor Satu;L\r\nS4A-102;Siswa Impor Dua;P\r\n");
        [$k2, $j2] = $this->api($adminA, 'POST', 'students/import', ['simpan' => '1'], ['file' => new UploadedFile($csv2, 'impor_siswa.csv', 'text/csv', null, true)]);
        $adaSetelahSimpan = Student::where('company_id', $a->id)->whereIn('nis', ['S4A-101', 'S4A-102'])->count();
        $this->cek($k1 === 200 && $adaSetelahUji === 0 && $k2 === 200 && $adaSetelahSimpan === 2,
            '4.8 Impor siswa: uji coba tidak menyimpan, simpan=1 menyimpan 2 siswa', "{$k1}/{$k2} " . ($j1['message'] ?? '') . ' ' . json_encode($j2['data']['errors'] ?? []));
        [$k] = $this->api($adminA, 'GET', 'students/import-template');
        $tipe = (string) $this->terakhir?->headers->get('content-type');
        if (method_exists($this->terakhir, 'getFile')) {
            $this->fileUji[] = $this->terakhir->getFile()->getPathname();
        }
        $this->cek($k === 200 && (str_contains($tipe, 'spreadsheet') || str_contains($tipe, 'octet') || str_contains($tipe, 'zip')), '4.9 Unduh template impor siswa', "{$k} {$tipe}");

        // ---------- 5. Wali ----------
        $this->newLine();
        $this->line('<comment>-- 5. Wali murid --</comment>');
        $s2 = (int) Student::where('company_id', $a->id)->where('nis', 'S4A-101')->value('id');
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1}/guardians", ['name' => 'Bapak Uji S4a', 'phone' => '0812-3456-7801', 'relationship' => 'ayah', 'is_primary' => true]);
        $this->cek($k === 201 && count($j['data'] ?? []) === 1 && ($j['data'][0]['relationship'] ?? '') === 'ayah', '5.1 Wali ditambahkan & terhubung ke siswa', "{$k} " . ($j['message'] ?? ''));
        $waliId = (int) ($j['data'][0]['id'] ?? 0);
        [$k] = $this->api($adminA, 'POST', "students/{$s2}/guardians", ['name' => 'Bapak Uji S4a', 'phone' => '+62 812 3456 7801', 'relationship' => 'ayah']);
        $this->cek($k === 201 && Guardian::where('company_id', $a->id)->count() === 1, '5.2 Nomor HP sama (format beda) dipakai ulang untuk kakak/adik', (string) $k);
        [$k, $j] = $this->api($adminA, 'POST', "guardians/{$waliId}/activation-code");
        $this->cek($k === 200 && strlen((string) ($j['data']['code'] ?? '')) >= 6, '5.3 Kode aktivasi aplikasi wali dibuat', (string) $k);
        [$k, $j] = $this->api($adminA, 'DELETE', "students/{$s2}/guardians/{$waliId}");
        $this->cek($k === 200 && count($j['data'] ?? [1]) === 0 && DB::table('guardian_student')->where('student_id', $s1)->count() === 1,
            '5.4 Lepas wali dari satu siswa tidak mengganggu siswa lain', (string) $k);

        // ---------- 6. Pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 6. Pegawai --</comment>');
        $email = 'uji-s4a-guru-' . Str::lower(Str::random(6)) . '@sekolah.test';
        [$k, $j] = $this->api($adminA, 'POST', 'staff', ['name' => 'Guru Baru S4a', 'email' => $email, 'role' => 'guru', 'school_unit_id' => $unitA, 'nip' => '1987010120100101']);
        $guruBaru = User::where('email', $email)->first();
        $sandi = (string) ($j['data']['initial_password'] ?? '');
        $this->cek($k === 201 && $guruBaru && $guruBaru->role === 'guru' && (int) $guruBaru->company_id === $a->id
            && SchoolStaff::where('user_id', $guruBaru->id)->exists() && $sandi !== '' && Hash::check($sandi, $guruBaru->password),
            '6.1 Pegawai baru + akun login dibuat, password awal ditampilkan sekali', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'POST', 'staff', ['name' => 'Guru Kembar', 'email' => $email, 'role' => 'guru']);
        $this->cek($k === 422, '6.2 Email ganda: ditolak', (string) $k);
        [$k, $j] = $this->api($adminA, 'PUT', "staff/{$adminA->id}", ['role' => 'guru']);
        $this->cek($k === 422 && $adminA->fresh()->role === 'admin', '6.3 Admin tidak bisa menurunkan perannya sendiri', "{$k} " . ($j['message'] ?? ''));
        if ($guruBaru) {
            $guruBaru->createToken('uji-s4a-hp');
            [$k] = $this->api($adminA, 'POST', "staff/{$guruBaru->id}/deactivate");
            $this->cek($k === 200 && !$guruBaru->fresh()->is_active && $guruBaru->tokens()->count() === 0, '6.4 Nonaktifkan pegawai: akun mati & semua sesi login dicabut', (string) $k);
            [$k, $j] = $this->api($adminA, 'POST', "staff/{$guruBaru->id}/reset-password");
            $baru = (string) ($j['data']['new_password'] ?? '');
            $this->cek($k === 200 && $baru !== '' && Hash::check($baru, $guruBaru->fresh()->password) && !Hash::check($sandi, $guruBaru->fresh()->password),
                '6.5 Reset password: password baru berlaku, yang lama tidak', (string) $k);
            [$k, $j] = $this->api($kepsekA, 'GET', 'staff', ['role' => 'guru']);
            $this->cek($k === 200 && collect($j['data']['data'] ?? [])->pluck('user_id')->contains($guruBaru->id), '6.6 Daftar pegawai per peran', (string) $k);
        }

        // ---------- 7. Kartu RFID ----------
        $this->newLine();
        $this->line('<comment>-- 7. Kartu RFID --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1}/card", ['uid' => 'a1:b2:c3:d4']);
        $kartuId = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['holder_type'] ?? '') === 'siswa', '7.1 Kartu dipasang ke siswa', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s2}/card", ['uid' => 'A1B2C3D4']);
        $this->cek($k === 422, '7.2 Kartu yang sedang dipakai siswa lain: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "cards/{$kartuId}/deactivate", ['status' => 'hilang', 'reason' => 'Uji S4a']);
        $this->cek($k === 200 && ($j['data']['status'] ?? '') === 'hilang', '7.3 Kartu dinonaktifkan (hilang)', "{$k} " . ($j['message'] ?? ''));
        if ($guruBaru) {
            [$k, $j] = $this->api($adminA, 'POST', "staff/{$guruBaru->id}/card", ['uid' => 'E5F6A7B8']);
            $this->cek($k === 201 && ($j['data']['holder_type'] ?? '') === 'pegawai', '7.4 Kartu dipasang ke pegawai', "{$k} " . ($j['message'] ?? ''));
        }

        // ---------- 8. Hari libur ----------
        $this->newLine();
        $this->line('<comment>-- 8. Hari libur --</comment>');
        [$k1, $j1] = $this->api($adminA, 'POST', 'holidays', ['name' => 'Libur Natal Uji', 'start_date' => '2026-12-24', 'end_date' => '2026-12-26']);
        $liburId = (int) ($j1['data']['id'] ?? 0);
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'holidays', ['year' => 2026]);
        [$k3] = $this->api($adminA, 'PUT', "holidays/{$liburId}", ['name' => 'Libur Natal & Akhir Tahun Uji']);
        [$k4] = $this->api($adminA, 'DELETE', "holidays/{$liburId}");
        [$k5] = $this->api($adminA, 'PUT', "holidays/{$liburId}", ['name' => 'Sudah dihapus']);
        $this->cek($k1 === 201 && $k2 === 200 && count($j2['data'] ?? []) >= 1 && $k3 === 200 && $k4 === 200 && $k5 === 404,
            '8.1 Hari libur: tambah, lihat, ubah, hapus', "{$k1}/{$k2}/{$k3}/{$k4}/{$k5} " . ($j1['message'] ?? ''));

        // ---------- 9. Audit ----------
        $this->newLine();
        $this->line('<comment>-- 9. Audit log --</comment>');
        $audit = AuditLog::where('auditable_type', (new Student())->getMorphClass())->where('auditable_id', $s1)->where('user_id', $adminA->id)->where('source', 'api')->count();
        $this->cek($audit > 0, '9.1 Perubahan lewat API tercatat di audit log (sumber api, oleh admin)', "jumlah={$audit}");
    }

    // =================================================================
    // Pembantu
    // =================================================================

    /** @var \Symfony\Component\HttpFoundation\Response|null */
    private $terakhir = null;

    /**
     * Kirim permintaan HTTP sungguhan ke /api/school/v1/... (route + middleware + controller).
     *
     * @return array{0: int, 1: array}
     */
    private function api(?User $user, string $metode, string $url, array $isi = [], array $berkas = []): array
    {
        app('auth')->forgetGuards();
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if ($user) {
            $this->token[$user->id] ??= $user->createToken('uji-s4a')->plainTextToken;
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->token[$user->id];
        }

        $req = Request::create('/api/school/v1/' . ltrim($url, '/'), $metode, $isi, [], $berkas, $server);
        $res = app(HttpKernel::class)->handle($req);
        Cache::store('array')->flush();
        SchoolContext::clear();
        $this->terakhir = $res;

        $json = json_decode((string) $res->getContent(), true);

        return [$res->getStatusCode(), is_array($json) ? $json : []];
    }

    private function lembaga(string $jenis, string $nama): Company
    {
        $c = new Company();
        $c->forceFill([
            'name'        => $nama,
            'email'       => 'uji-s4a-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S4a',
            'latitude'    => '-7.0',
            'longitude'   => '110.0',
            'radius_km'   => '0.1',
            'time_in'     => '07:00',
            'time_out'    => '15:00',
            'work_days'   => '[1,2,3,4,5]',
            'timezone'    => 'Asia/Jakarta',
            'type'        => $jenis,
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
            'email'      => 'uji-s4a-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-s4a'),
        ])->save();

        return $user->fresh();
    }

    private function temp(string $nama, string $isi): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s4a_' . getmypid() . '_' . $nama;
        file_put_contents($path, $isi);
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
