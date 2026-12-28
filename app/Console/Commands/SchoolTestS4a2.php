<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ActivityMember;
use App\Models\School\AuditLog;
use App\Models\School\ClassSchedule;
use App\Models\School\DormResident;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\StaffSchedule;
use App\Models\School\Student;
use App\Models\School\Subject;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\DeviceService;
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
 * Tahap S4a-2: uji API sekolah untuk admin (mapel, jadwal, jadwal kerja, kegiatan, asrama, perangkat)
 * lewat HTTP sungguhan (route + middleware + controller), memakai token Sanctum asli.
 *
 *   php artisan school:test-s4a2        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN; file sementara dihapus.
 */
class SchoolTestS4a2 extends Command
{
    protected $signature = 'school:test-s4a2';

    protected $description = 'Tahap S4a-2: uji API sekolah (mapel, jadwal, jadwal kerja, kegiatan, asrama, perangkat) - data uji dibatalkan';

    private const HITUNG = ['companies', 'users', 'personal_access_tokens', 'subscription_plans', 'company_subscriptions', 'school_units',
        'academic_years', 'semesters', 'school_classes', 'students', 'student_class_histories', 'school_subjects', 'school_class_schedules',
        'staff_schedules', 'school_activities', 'activity_schedules', 'activity_members', 'activity_classes', 'activity_devices',
        'dormitories', 'dorm_rooms', 'dorm_residents', 'school_devices', 'school_audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> token per user id */
    private array $token = [];

    /** @var array<int, string> */
    private array $fileUji = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap S4a-2: API sekolah (mapel, jadwal, kegiatan, asrama, perangkat) ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $this->cek(Route::has('school.subjects.store') && Route::has('school.schedules.import') && Route::has('school.activities.members.store')
            && Route::has('school.dorms.assign') && Route::has('school.devices.rotate-key') && Route::has('school.work-schedule.update'),
            'Route S4a-2 terdaftar (mapel, jadwal, kegiatan, asrama, perangkat, jadwal kerja)');

        $sebelum = $this->hitungData();
        $konfigCache = [config('cache.default'), config('cache.limiter')];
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
            'name' => 'UJI S4a-2 Paket', 'slug' => 'uji-s4a2-' . Str::lower(Str::random(8)), 'description' => 'Paket uji S4a-2',
            'duration_days' => 30, 'price' => 100000, 'is_free' => false, 'company_type' => 'school', 'is_popular' => false, 'is_active' => true, 'sort_order' => 253,
        ]);
        $a = $this->lembaga('school', 'UJI S4a-2 Sekolah A');
        $b = $this->lembaga('school', 'UJI S4a-2 Sekolah B');
        foreach ([$a, $b] as $s) {
            CompanySubscription::create(['company_id' => $s->id, 'plan_id' => $paket->id, 'status' => 'active',
                'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(25), 'has_used_trial' => false]);
        }

        $adminA = $this->buatUser($a->id, 'admin', 'Admin A S4a2');
        $kepsekA = $this->buatUser($a->id, 'kepsek', 'Kepsek A S4a2');
        $guru1 = $this->buatUser($a->id, 'guru', 'Guru Satu S4a2');
        $guru2 = $this->buatUser($a->id, 'guru', 'Guru Dua S4a2');
        $guruB = $this->buatUser($b->id, 'guru', 'Guru Sekolah B S4a2');

        $unitA = (int) SchoolUnit::forSchool($a->id)->value('id');
        $unitB = (int) SchoolUnit::forSchool($b->id)->value('id');

        // Data induk sekolah A (sudah diuji di S4a-1, di sini dibuat langsung)
        [$kelas7A, $kelas7B, $s1, $s2, $s3] = SchoolContext::run($a->id, function () use ($unitA) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-13', 'end_date' => '2027-06-30', 'is_active' => false])->save();
            $tahun->activate();
            $sem = new Semester();
            $sem->forceFill(['academic_year_id' => $tahun->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-13', 'end_date' => '2026-12-31', 'is_active' => false])->save();
            $sem->activate();
            $k = [];
            foreach (['7A', '7B'] as $nama) {
                $c = new SchoolClass();
                $c->forceFill(['school_unit_id' => $unitA, 'academic_year_id' => $tahun->id, 'name' => $nama, 'grade_level' => 7, 'is_active' => true])->save();
                $k[] = $c;
            }
            $siswa = [];
            foreach ([['S4A2-01', 'Ahmad Uji', 'L'], ['S4A2-02', 'Budi Uji', 'L'], ['S4A2-03', 'Citra Uji', 'P']] as [$nis, $nama, $jk]) {
                $s = Student::create(['school_unit_id' => $unitA, 'nis' => $nis, 'name' => $nama, 'gender' => $jk]);
                $s->assignToClass($k[0], 'masuk');
                $siswa[] = $s->fresh();
            }

            return [$k[0], $k[1], ...$siswa];
        });
        $siswaB = SchoolContext::run($b->id, fn () => Student::create(['school_unit_id' => $unitB, 'nis' => 'S4A2-B01', 'name' => 'Siswa Sekolah B', 'gender' => 'L']));

        // ---------- 1. Mata pelajaran ----------
        $this->line('<comment>-- 1. Mata pelajaran --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'subjects', ['school_unit_id' => $unitA, 'name' => 'Matematika', 'code' => 'mtk', 'group' => 'Wajib']);
        $mtk = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['code'] ?? '') === 'MTK', '1.1 Mapel ditambahkan (kode dirapikan jadi MTK)', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'subjects', ['school_unit_id' => $unitA, 'name' => 'Matematika']);
        $this->cek($k === 422 && str_contains((string) ($j['message'] ?? ''), 'sudah ada'), '1.2 Nama mapel ganda di unit yang sama: ditolak (422)', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($kepsekA, 'POST', 'subjects', ['school_unit_id' => $unitA, 'name' => 'IPA']);
        $this->cek($k === 403, '1.3 Kepsek tidak boleh menambah mapel', (string) $k);
        [, $j] = $this->api($adminA, 'POST', 'subjects', ['school_unit_id' => $unitA, 'name' => 'Bahasa Indonesia', 'code' => 'BIN']);
        $bin = (int) ($j['data']['id'] ?? 0);
        [$k, $j] = $this->api($kepsekA, 'GET', 'subjects', ['unit_id' => $unitA]);
        $this->cek($k === 200 && count($j['data'] ?? []) === 2, '1.4 Kepsek melihat daftar mapel', (string) count($j['data'] ?? []));
        [$k] = $this->api($adminA, 'POST', 'subjects', ['school_unit_id' => $unitB, 'name' => 'Mapel Nyasar']);
        $this->cek($k === 404, '1.5 Mapel ke unit sekolah lain: ditolak (404)', (string) $k);

        // ---------- 2. Jadwal pelajaran ----------
        $this->newLine();
        $this->line('<comment>-- 2. Jadwal pelajaran --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'schedules', [
            'school_class_id' => $kelas7A->id, 'subject_id' => $mtk, 'teacher_user_id' => $guru1->id,
            'day_of_week' => 'Senin', 'start_time' => '07:00', 'end_time' => '08:20', 'period_start' => 1, 'period_end' => 2, 'room' => 'R-7A',
        ]);
        $jadwal1 = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['day_name'] ?? '') === 'Senin' && ($j['data']['start_time'] ?? '') === '07:00' && (int) ($j['data']['semester_id'] ?? 0) > 0,
            '2.1 Jadwal ditambahkan ke semester aktif (hari boleh ditulis "Senin")', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'schedules', [
            'school_class_id' => $kelas7A->id, 'subject_id' => $bin, 'teacher_user_id' => $guru2->id,
            'day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00',
        ]);
        $this->cek($k === 422 && str_contains((string) ($j['message'] ?? ''), 'Bentrok'), '2.2 Bentrok jam di kelas yang sama: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'schedules', [
            'school_class_id' => $kelas7B->id, 'subject_id' => $mtk, 'teacher_user_id' => $guru1->id,
            'day_of_week' => 1, 'start_time' => '07:40', 'end_time' => '08:40',
        ]);
        $this->cek($k === 422 && str_contains((string) ($j['message'] ?? ''), 'Bentrok'), '2.3 Guru mengajar dua kelas di jam yang sama: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', 'schedules', [
            'school_class_id' => $kelas7B->id, 'subject_id' => $mtk, 'teacher_user_id' => $guruB->id,
            'day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00',
        ]);
        $this->cek($k === 422, '2.4 Guru dari sekolah lain: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'PUT', "schedules/{$jadwal1}", ['day_of_week' => 2, 'end_time' => '08:40']);
        $this->cek($k === 200 && (int) ($j['data']['day_of_week'] ?? 0) === 2 && ($j['data']['end_time'] ?? '') === '08:40', '2.5 Jadwal dipindah ke Selasa 07:00-08:40', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($kepsekA, 'GET', 'schedules', ['class_id' => $kelas7A->id]);
        $this->cek($k === 200 && count($j['data']['jadwal'] ?? []) === 1 && ($j['data']['jadwal'][0]['teacher']['name'] ?? '') === $guru1->name,
            '2.6 Lihat jadwal per kelas (lengkap dengan mapel & guru)', (string) $k);
        [$k, $j] = $this->api($adminA, 'DELETE', "schedules/{$jadwal1}");
        $this->cek($k === 200 && ($j['data']['deleted'] ?? false) === true && !ClassSchedule::withoutGlobalScope('school')->whereKey($jadwal1)->exists(),
            '2.7 Jadwal tanpa jurnal mengajar dihapus', (string) $k);

        $csv = $this->temp('jadwal.csv', $isiCsv = "kelas;hari;jam_ke;mulai;selesai;mapel;kode_mapel;guru;ruang\r\n"
            . "7A;Senin;1-2;07:00;08:20;Matematika;MTK;{$guru1->email};R-7A\r\n"
            . "7A;Senin;3;08:20;09:00;IPA Terpadu;IPA;{$guru2->name};\r\n"
            . "7B;Senin;1-2;07:00;08:20;Bahasa Indonesia;BIN;{$guru2->email};\r\n");
        [$k1, $j1] = $this->api($adminA, 'POST', 'schedules/import', ['simpan' => '0', 'buat_mapel' => '1'], ['file' => new UploadedFile($csv, 'jadwal.csv', 'text/csv', null, true)]);
        $setelahUji = ClassSchedule::forSchool($a->id)->count();
        $csv2 = $this->temp('jadwal2.csv', $isiCsv);
        [$k2, $j2] = $this->api($adminA, 'POST', 'schedules/import', ['simpan' => '1', 'buat_mapel' => '1'], ['file' => new UploadedFile($csv2, 'jadwal.csv', 'text/csv', null, true)]);
        $setelahSimpan = ClassSchedule::forSchool($a->id)->count();
        $this->cek($k1 === 200 && $setelahUji === 0 && $k2 === 200 && $setelahSimpan === 3 && Subject::forSchool($a->id)->where('code', 'IPA')->exists(),
            '2.8 Impor jadwal: uji coba tidak menyimpan; simpan=1 menyimpan 3 jadwal + mapel baru IPA',
            "{$k1}/{$k2} uji={$setelahUji} simpan={$setelahSimpan} " . json_encode($j1['data']['errors'] ?? []) . json_encode($j2['data']['errors'] ?? []));
        $csv3 = $this->temp('jadwal3.csv', "kelas;hari;mulai;selesai;mapel;guru\r\n9Z;Senin;07:00;08:00;Matematika;{$guru1->email}\r\n");
        [$k3, $j3] = $this->api($adminA, 'POST', 'schedules/import', ['simpan' => '1'], ['file' => new UploadedFile($csv3, 'jadwal.csv', 'text/csv', null, true)]);
        $this->cek($k3 === 422 && !empty($j3['data']['errors']) && ClassSchedule::forSchool($a->id)->count() === 3, '2.9 Impor dengan kelas tidak dikenal: ditolak, tidak ada yang tersimpan', "{$k3}");
        [$k] = $this->api($adminA, 'GET', 'schedules/import-template');
        $tipe = (string) $this->terakhir?->headers->get('content-type');
        if (method_exists($this->terakhir, 'getFile')) {
            $this->fileUji[] = $this->terakhir->getFile()->getPathname();
        }
        $this->cek($k === 200 && (str_contains($tipe, 'spreadsheet') || str_contains($tipe, 'octet') || str_contains($tipe, 'zip')), '2.10 Unduh template impor jadwal', "{$k} {$tipe}");

        // ---------- 3. Jadwal kerja pegawai ----------
        $this->newLine();
        $this->line('<comment>-- 3. Jadwal kerja pegawai --</comment>');
        [$k, $j] = $this->api($adminA, 'PUT', "staff/{$guru1->id}/work-schedule", ['days' => [
            ['day_of_week' => 1, 'check_in_time' => '06:30', 'late_after' => '06:45'],
            ['day_of_week' => 5, 'check_in_time' => '07:00', 'check_out_time' => '11:30'],
        ]]);
        $this->cek($k === 200 && count($j['data']['days'] ?? []) === 2 && StaffSchedule::forSchool($a->id)->where('user_id', $guru1->id)->count() === 2,
            '3.1 Jadwal kerja guru (Senin & Jumat) disimpan', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'PUT', "staff/{$guru1->id}/work-schedule", ['days' => [['day_of_week' => 2, 'check_in_time' => '07:00', 'late_after' => '06:50']]]);
        $this->cek($k === 422 && StaffSchedule::forSchool($a->id)->where('user_id', $guru1->id)->count() === 2, '3.2 Batas terlambat sebelum jam masuk: ditolak, jadwal lama utuh', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'PUT', "staff/{$guru1->id}/work-schedule", ['days' => []]);
        $this->cek($k === 200 && StaffSchedule::forSchool($a->id)->where('user_id', $guru1->id)->count() === 0, '3.3 Kosongkan jadwal kerja (kembali ke jam bawaan unit)', (string) $k);
        [$k] = $this->api($adminA, 'GET', "staff/{$guruB->id}/work-schedule");
        $this->cek($k === 404, '3.4 Pegawai sekolah lain: tidak ditemukan (404)', (string) $k);

        // ---------- 4. Kegiatan ----------
        $this->newLine();
        $this->line('<comment>-- 4. Kegiatan / ekskul --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'activities', ['name' => 'Pramuka', 'category' => 'ekskul', 'participant_scope' => 'anggota', 'supervisor_user_id' => $guru1->id, 'school_unit_id' => $unitA]);
        $pramuka = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['supervisor']['id'] ?? 0) === $guru1->id, '4.1 Kegiatan Pramuka ditambahkan dengan pembina', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'POST', 'activities', ['name' => 'Pramuka', 'category' => 'ekskul']);
        $this->cek($k === 422, '4.2 Nama kegiatan ganda: ditolak', (string) $k);
        [$k] = $this->api($adminA, 'POST', 'activities', ['name' => 'Ekskul Nyasar', 'category' => 'ekskul', 'supervisor_user_id' => $guruB->id]);
        $this->cek($k === 422, '4.3 Pembina dari sekolah lain: ditolak', (string) $k);
        [$k1, $j1] = $this->api($adminA, 'POST', "activities/{$pramuka}/schedules", ['day_of_week' => 5, 'start_time' => '14:00', 'end_time' => '16:00']);
        [$k2, $j2] = $this->api($adminA, 'POST', "activities/{$pramuka}/schedules", ['day_of_week' => 6, 'start_time' => '10:00', 'end_time' => '09:00']);
        $this->cek($k1 === 201 && count($j1['data']['schedules'] ?? []) === 1 && $k2 === 422, '4.4 Jadwal kegiatan Jumat 14:00-16:00; jam selesai sebelum mulai ditolak', "{$k1}/{$k2} " . ($j2['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "activities/{$pramuka}/members", ['student_ids' => [$s1->id, $s2->id], 'joined_at' => '2026-08-01']);
        $this->cek($k === 201 && count($j['data'] ?? []) === 2, '4.5 Dua siswa didaftarkan sebagai anggota', "{$k} " . ($j['message'] ?? ''));
        [$k] = $this->api($adminA, 'POST', "activities/{$pramuka}/members", ['student_ids' => [$siswaB->id]]);
        $this->cek($k === 404 && ActivityMember::forSchool($a->id)->count() === 2, '4.6 Siswa sekolah lain tidak bisa didaftarkan', (string) $k);
        [$k, $j] = $this->api($adminA, 'DELETE', "activities/{$pramuka}/members/{$s2->id}");
        $this->cek($k === 200 && count($j['data'] ?? []) === 1 && ($j['data'][0]['student_id'] ?? 0) === $s1->id, '4.7 Anggota dikeluarkan (riwayat keanggotaan disimpan)', (string) $k);
        [$k] = $this->api($adminA, 'POST', "activities/{$pramuka}/classes", ['class_id' => $kelas7A->id]);
        $this->cek($k === 422, '4.8 Kelas tidak bisa dihubungkan ke kegiatan berbasis anggota', (string) $k);
        [, $j] = $this->api($adminA, 'POST', 'activities', ['name' => 'Upacara Senin', 'category' => 'upacara', 'participant_scope' => 'kelas']);
        $upacara = (int) ($j['data']['id'] ?? 0);
        [$k, $j] = $this->api($adminA, 'POST', "activities/{$upacara}/classes", ['class_id' => $kelas7A->id]);
        $this->cek($k === 200 && count($j['data']['classes'] ?? []) === 1, '4.9 Kegiatan cakupan kelas: kelas 7A dihubungkan', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($kepsekA, 'GET', "activities/{$pramuka}");
        $this->cek($k === 200 && (int) ($j['data']['member_count'] ?? -1) === 1 && count($j['data']['schedules'] ?? []) === 1, '4.10 Kepsek melihat detail kegiatan', (string) $k);

        // ---------- 5. Asrama ----------
        $this->newLine();
        $this->line('<comment>-- 5. Asrama --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'dormitories', ['name' => 'Asrama Putra Uji', 'gender' => 'L', 'curfew_time' => '21:30', 'supervisor_user_id' => $guru2->id]);
        $asrama = (int) ($j['data']['id'] ?? 0);
        $this->cek($k === 201 && ($j['data']['curfew_time'] ?? '') === '21:30', '5.1 Asrama putra ditambahkan (jam malam 21:30)', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "dormitories/{$asrama}/rooms", ['name' => 'A1', 'capacity' => 1]);
        $kamar = (int) (collect($j['data']['rooms'] ?? [])->firstWhere('name', 'A1')['id'] ?? 0);
        [$k2] = $this->api($adminA, 'POST', "dormitories/{$asrama}/rooms", ['name' => 'A1']);
        $this->cek($k === 201 && $kamar > 0 && $k2 === 422, '5.2 Kamar A1 (kapasitas 1) ditambahkan; nama kamar ganda ditolak', "{$k}/{$k2}");
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s1->id}/dorm", ['dormitory_id' => $asrama, 'room_id' => $kamar, 'date' => '2026-12-01']);
        $this->cek($k === 200 && DormResident::forSchool($a->id)->where('student_id', $s1->id)->whereNull('end_date')->exists() && Student::find($s1->id)?->is_boarding,
            '5.3 Santri ditempatkan di kamar A1 (otomatis jadi siswa asrama)', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s2->id}/dorm", ['dormitory_id' => $asrama, 'room_id' => $kamar]);
        $this->cek($k === 422 && str_contains((string) ($j['message'] ?? ''), 'penuh'), '5.4 Kamar penuh: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($adminA, 'POST', "students/{$s3->id}/dorm", ['dormitory_id' => $asrama]);
        $this->cek($k === 422, '5.5 Santri putri ke asrama putra: ditolak', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($kepsekA, 'GET', "dormitories/{$asrama}/residents");
        [$k2, $j2] = $this->api($kepsekA, 'GET', 'dormitories');
        $this->cek($k === 200 && count($j['data'] ?? []) === 1 && $k2 === 200 && (int) ($j2['data'][0]['rooms'][0]['occupied'] ?? 0) === 1,
            '5.6 Daftar penghuni & keterisian kamar', "{$k}/{$k2}");
        [$k] = $this->api($adminA, 'PUT', "dorm-rooms/{$kamar}", ['is_active' => false]);
        $this->cek($k === 422, '5.7 Kamar berpenghuni tidak bisa dinonaktifkan', (string) $k);
        [$k1] = $this->api($adminA, 'POST', "students/{$s1->id}/dorm/release", ['date' => '2026-12-14']);
        [$k2] = $this->api($adminA, 'POST', "students/{$s1->id}/dorm/release");
        $this->cek($k1 === 200 && $k2 === 422 && !Student::find($s1->id)?->is_boarding, '5.8 Santri keluar asrama; keluar dua kali ditolak', "{$k1}/{$k2}");

        // ---------- 6. Perangkat ----------
        $this->newLine();
        $this->line('<comment>-- 6. Perangkat RFID --</comment>');
        [$k, $j] = $this->api($adminA, 'POST', 'devices', ['name' => 'Gerbang Depan Uji', 'mode' => 'gerbang', 'location' => 'Pos satpam', 'school_unit_id' => $unitA]);
        $gerbang = (int) ($j['data']['id'] ?? 0);
        $kode = (string) ($j['data']['code'] ?? '');
        $kunci = (string) ($j['data']['api_key'] ?? '');
        $svc = app(DeviceService::class);
        $this->cek($k === 201 && $kode !== '' && strlen($kunci) >= 16 && $svc->authenticate($kode, $kunci)?->id === $gerbang,
            '6.1 Perangkat didaftarkan: kode + kunci rahasia ditampilkan sekali dan bisa dipakai login perangkat', "{$k} " . ($j['message'] ?? ''));
        [$k, $j] = $this->api($kepsekA, 'GET', 'devices');
        $bocor = str_contains((string) $this->terakhir?->getContent(), 'api_key');
        $this->cek($k === 200 && count($j['data'] ?? []) === 1 && ($j['data'][0]['online'] ?? true) === false && !$bocor,
            '6.2 Daftar perangkat: status online tampil, kunci rahasia tidak pernah ikut', (string) $k);
        [$k, $j] = $this->api($adminA, 'POST', "devices/{$gerbang}/rotate-key");
        $kunciBaru = (string) ($j['data']['api_key'] ?? '');
        $this->cek($k === 200 && $kunciBaru !== '' && $svc->authenticate($kode, $kunci) === null && $svc->authenticate($kode, $kunciBaru)?->id === $gerbang,
            '6.3 Ganti kunci: kunci lama langsung tidak berlaku', (string) $k);
        [$k, $j] = $this->api($adminA, 'POST', "activities/{$pramuka}/devices", ['device_id' => $gerbang]);
        $this->cek($k === 422, '6.4 Perangkat mode gerbang tidak bisa dihubungkan ke kegiatan', "{$k} " . ($j['message'] ?? ''));
        [, $j] = $this->api($adminA, 'POST', 'devices', ['name' => 'Alat Kegiatan Uji', 'mode' => 'kegiatan']);
        $alatKeg = (int) ($j['data']['id'] ?? 0);
        [$k1, $j1] = $this->api($adminA, 'POST', "activities/{$pramuka}/devices", ['device_id' => $alatKeg]);
        [$k2] = $this->api($adminA, 'PUT', "devices/{$alatKeg}", ['mode' => 'asrama']);
        $sisa = DB::table('activity_devices')->where('school_device_id', $alatKeg)->count();
        $this->cek($k1 === 200 && count($j1['data']['devices'] ?? []) === 1 && $k2 === 200 && $sisa === 0 && SchoolDevice::find($alatKeg)?->mode === 'asrama',
            '6.5 Perangkat kegiatan dihubungkan; pindah mode otomatis melepas hubungannya', "{$k1}/{$k2} sisa={$sisa}");
        [$k1] = $this->api($kepsekA, 'POST', 'devices', ['name' => 'Kepsek Coba']);
        [$k2] = $this->api($adminA, 'POST', 'devices', ['name' => 'Alat Nyasar', 'school_unit_id' => $unitB]);
        $this->cek($k1 === 403 && $k2 === 404, '6.6 Kepsek tidak boleh mendaftarkan perangkat; unit sekolah lain ditolak', "{$k1}/{$k2}");

        // ---------- 7. Audit ----------
        $this->newLine();
        $this->line('<comment>-- 7. Audit log --</comment>');
        $audit = AuditLog::where('auditable_type', (new ClassSchedule())->getMorphClass())->where('user_id', $adminA->id)->where('source', 'api')->count();
        $this->cek($audit > 0, '7.1 Perubahan jadwal lewat API tercatat di audit log (sumber api, oleh admin)', "jumlah={$audit}");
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
            $this->token[$user->id] ??= $user->createToken('uji-s4a2')->plainTextToken;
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
            'email'       => 'uji-s4a2-' . Str::lower(Str::random(8)) . '@lembaga.test',
            'address'     => 'Alamat uji S4a-2',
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
            'email'      => 'uji-s4a2-' . Str::lower(Str::random(8)) . '@sekolah.test',
            'role'       => $role,
            'company_id' => $companyId,
            'is_active'  => true,
            'password'   => Hash::make('rahasia-uji-s4a2'),
        ])->save();

        return $user->fresh();
    }

    private function temp(string $nama, string $isi): string
    {
        $path = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'uji_s4a2_' . getmypid() . '_' . $nama;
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
