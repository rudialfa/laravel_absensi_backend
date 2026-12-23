<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ClassSchedule;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\School\Subject;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\LessonService;
use App\Support\SchoolContext;
use App\Support\Web\TenantMenu;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

/**
 * Tahap W7a: uji web sekolah akademik - mata pelajaran, jadwal pelajaran (tambah, bentrok kelas / guru, ubah, hapus / nonaktif bila sudah ada jurnal),
 * impor & unduh jadwal, jurnal mengajar (daftar, keterisian guru, kehadiran per mapel, Excel), kenaikan kelas (rencana, ubah per siswa, jalankan),
 * akses kepala sekolah / guru, pemisahan data antar sekolah.
 *
 *   php artisan company:test-w7a        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW7a extends Command
{
    protected $signature = 'company:test-w7a';

    protected $description = 'Tahap W7a: uji web sekolah jadwal pelajaran, mapel, jurnal mengajar, kenaikan kelas (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'semesters', 'school_classes',
        'students', 'student_class_histories', 'rfid_cards', 'school_subjects', 'school_class_schedules', 'school_lesson_sessions', 'school_lesson_attendances',
        'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W7a: web sekolah jadwal pelajaran, mapel, jurnal mengajar, kenaikan kelas ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.schedules.index', 'school.web.schedules.store', 'school.web.schedules.export', 'school.web.schedules.import', 'school.web.schedules.import.run',
            'school.web.schedules.template', 'school.web.schedules.subjects', 'school.web.schedules.subjects.store', 'school.web.schedules.subjects.update',
            'school.web.schedules.journal', 'school.web.schedules.journal.export', 'school.web.schedules.edit', 'school.web.schedules.update', 'school.web.schedules.destroy',
            'school.web.classes.promotion', 'school.web.classes.promotion.run'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W7a terdaftar (jadwal, mapel, impor, jurnal, kenaikan kelas)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.schedules.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman jadwal memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
        if ($this->gagal) {
            $this->error('Struktur belum lengkap; uji dihentikan.');

            return $this->ringkasan();
        }

        $sebelum = $this->hitungData();
        $fileAwal = $this->fileImpor();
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
            SchoolContext::clear();
            Carbon::setTestNow();
            app('auth')->forgetGuards();
            app()->forgetInstance(\App\Http\Middleware\VerifyCsrfToken::class);
            config(['cache.default' => $konfig[0], 'cache.limiter' => $konfig[1]]);
            $laci->setValue($pembatas, $cacheAsli);
            foreach ($this->sementara as $f) {
                @unlink($f);
            }
        }

        $this->newLine();
        $this->line('<comment>-- Pembersihan --</comment>');
        $sesudah = $this->hitungData();
        $beda = array_filter(array_keys($sebelum), fn ($t) => $sebelum[$t] !== $sesudah[$t]);
        $this->cek(! $beda, 'Database kembali persis seperti sebelum uji', implode(', ', array_map(fn ($t) => "{$t}: {$sebelum[$t]} -> {$sesudah[$t]}", $beda)));
        $sisa = array_values(array_diff($this->fileImpor(), $fileAwal));
        $this->cek(! $sisa, 'Tidak ada file impor / unduhan uji yang tertinggal di storage/app/tmp_import', implode(', ', $sisa));

        return $this->ringkasan();
    }

    private function skenario(): void
    {
        $tz = config('app.timezone');
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'Asia/Jakarta')->setTimezone($tz)); // Senin

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W7a Sekolah', 'slug' => 'uji-w7a-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W7a', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W7a SMP Jadwal', 'school');
        $y = $this->lembaga('UJI W7a SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Jadwal W7a');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Jadwal W7a');
        $guru1 = $this->buatUser($x->id, 'guru', 'Bu Guru Matematika W7a');
        $guru2 = $this->buatUser($x->id, 'guru', 'Pak Guru IPA W7a', ['email' => 'guru.ipa.w7a.' . Str::lower(Str::random(6)) . '@uji.test']);
        $admY = $this->buatUser($y->id, 'admin', 'Admin Sekolah Lain W7a');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        [$t26, $t27, $smt1, $k7a, $k7b, $k9a, $s1, $s2, $s3] = SchoolContext::run($x->id, function () use ($unitX, $guru1) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $t2 = new AcademicYear();
            $t2->forceFill(['name' => '2027/2028', 'start_date' => '2027-07-01', 'end_date' => '2028-06-30', 'is_active' => false])->save();
            $sm = new Semester();
            $sm->forceFill(['academic_year_id' => $t->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true])->save();
            $sm2 = new Semester();
            $sm2->forceFill(['academic_year_id' => $t->id, 'number' => 2, 'name' => 'Genap', 'start_date' => '2027-01-01', 'end_date' => '2027-06-30', 'is_active' => false])->save();
            $kelas = [];
            foreach ([['7A', 7, $guru1->id], ['7B', 7, null], ['9A', 9, null]] as [$nama, $tk, $wali]) {
                $k = new SchoolClass();
                $k->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => $nama, 'grade_level' => $tk, 'homeroom_user_id' => $wali, 'is_active' => true])->save();
                $kelas[] = $k;
            }
            $siswa = [];
            foreach ([['W7A-001', 'Andi Naik W7a', $kelas[0]], ['W7A-002', 'Bunga Tinggal W7a', $kelas[0]], ['W7A-003', 'Citra Lulus W7a', $kelas[2]]] as [$nis, $nama, $k]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nama, 'gender' => 'L', 'status' => 'aktif'])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-07-01'));
                $siswa[] = $s->fresh();
            }
            $m = new Subject();
            $m->forceFill(['school_unit_id' => $unitX->id, 'name' => 'Bahasa Indonesia W7a', 'code' => 'BINW7'])->save();

            return [$t, $t2, $sm, $kelas[0], $kelas[1], $kelas[2], $siswa[0], $siswa[1], $siswa[2]];
        });
        [$mapelY, $jadwalY, $tahunY] = SchoolContext::run($y->id, function () use ($y, $admY) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $sm = new Semester();
            $sm->forceFill(['academic_year_id' => $t->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true])->save();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unit->id, 'academic_year_id' => $t->id, 'name' => '9Z', 'grade_level' => 9, 'is_active' => true])->save();
            $m = new Subject();
            $m->forceFill(['school_unit_id' => $unit->id, 'name' => 'Mapel Sekolah Lain W7a'])->save();
            $j = new ClassSchedule();
            $j->forceFill(['semester_id' => $sm->id, 'school_class_id' => $k->id, 'subject_id' => $m->id, 'teacher_user_id' => $admY->id, 'day_of_week' => 1,
                'start_time' => '07:00', 'end_time' => '08:00'])->save();

            return [$m, $j, $t];
        });

        // ---------- 1. Mata pelajaran ----------
        $this->line('<comment>-- 1. Mata pelajaran --</comment>');
        $this->web($adm, 'POST', '/sekolah/jadwal/mapel', ['name' => 'Matematika W7a', 'code' => 'mtk w7', 'group' => '', 'school_unit_id' => '']);
        $mtk = Subject::forSchool($x->id)->where('name', 'Matematika W7a')->first();
        $this->web($adm, 'POST', '/sekolah/jadwal/mapel', ['name' => 'Matematika W7a', 'code' => '']);
        $errDobel = (string) $this->flash('error');
        $this->web($adm, 'PUT', '/sekolah/jadwal/mapel/' . $mtk?->id, ['name' => 'Matematika W7a', 'code' => 'MTKW7', 'group' => 'Umum', 'is_active' => 1]);
        [$kY] = $this->web($adm, 'PUT', '/sekolah/jadwal/mapel/' . $mapelY->id, ['name' => 'Dibajak', 'is_active' => 1]);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal/mapel');
        $this->cek($mtk && $mtk->code === 'MTKW7' && $mtk->fresh()->code === 'MTKW7' && $mtk->fresh()->group === 'Umum' && str_contains($errDobel, 'sudah ada')
            && Subject::forSchool($x->id)->where('name', 'Matematika W7a')->count() === 1 && $kY === 404 && $mapelY->fresh()->name === 'Mapel Sekolah Lain W7a'
            && $k1 === 200 && str_contains($h1, 'Matematika W7a') && ! str_contains($h1, 'Sekolah Lain'),
            '1.1 Tambah mapel (kode dirapikan), nama dobel ditolak, ubah kode & kelompok; mapel sekolah lain 404', "{$errDobel} | {$kY}/{$k1}");

        // ---------- 2. Jadwal ----------
        $this->newLine();
        $this->line('<comment>-- 2. Jadwal pelajaran --</comment>');
        $dasar = ['semester_id' => $smt1->id, 'school_class_id' => $k7a->id, 'subject_id' => $mtk?->id, 'teacher_user_id' => $guru1->id, 'room' => 'R-7A', 'period_start' => '', 'period_end' => ''];
        $this->web($adm, 'POST', '/sekolah/jadwal', ['day_of_week' => 1, 'start_time' => '07:00', 'end_time' => '08:20', 'period_start' => 1, 'period_end' => 2] + $dasar);
        $jA = ClassSchedule::forSchool($x->id)->where('school_class_id', $k7a->id)->where('day_of_week', 1)->first();
        $this->web($adm, 'POST', '/sekolah/jadwal', ['day_of_week' => 2, 'start_time' => '07:00', 'end_time' => '08:00'] + $dasar);
        $jB = ClassSchedule::forSchool($x->id)->where('school_class_id', $k7a->id)->where('day_of_week', 2)->first();
        $this->web($adm, 'POST', '/sekolah/jadwal', ['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:00'] + $dasar);
        $errKelas = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/jadwal', ['day_of_week' => 1, 'start_time' => '07:30', 'end_time' => '08:00', 'school_class_id' => $k7b->id] + $dasar);
        $errGuru = (string) $this->flash('error');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal?kelas=' . $k7a->id);
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/jadwal?guru=' . $guru1->id);
        [$k3] = $this->web($adm, 'GET', '/sekolah/jadwal?kelas=' . $jadwalY->school_class_id);
        $this->cek($jA && substr($jA->start_time, 0, 5) === '07:00' && $jA->period_end === 2 && $jA->room === 'R-7A' && $jB && $jB->period_start === null
            && str_contains($errKelas, 'Bentrok') && str_contains($errKelas, '7A') && str_contains($errGuru, 'Bentrok') && str_contains($errGuru, 'Bu Guru Matematika W7a')
            && ClassSchedule::forSchool($x->id)->count() === 2 && $k1 === 200 && str_contains($h1, 'Matematika W7a') && str_contains($h1, '07:00–08:20') && str_contains($h1, 'Tambah jadwal')
            && $k2 === 200 && str_contains($h2, 'Kelas 7A') && $k3 === 404,
            '2.1 Tambah jadwal (jam ke-, ruang); bentrok kelas & bentrok guru ditolak; jadwal per kelas & per guru; kelas sekolah lain 404', "{$errKelas} | {$errGuru} | {$k1}/{$k2}/{$k3}");

        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal/' . $jB?->id . '/ubah');
        $this->web($adm, 'PUT', '/sekolah/jadwal/' . $jB?->id, ['day_of_week' => 3, 'start_time' => '07:10', 'end_time' => '08:30', 'subject_id' => $mtk?->id,
            'teacher_user_id' => $guru2->id, 'room' => '', 'period_start' => '', 'period_end' => '', 'is_active' => 1]);
        $b = $jB?->fresh();
        [$kY1] = $this->web($adm, 'GET', '/sekolah/jadwal/' . $jadwalY->id . '/ubah');
        [$kY2] = $this->web($adm, 'DELETE', '/sekolah/jadwal/' . $jadwalY->id);
        $this->web($adm, 'DELETE', '/sekolah/jadwal/' . $jB?->id);
        $okHapus = (string) $this->flash('success');
        $this->cek($k1 === 200 && str_contains($h1, 'Kelas <b>7A</b>') && $b && $b->day_of_week === 3 && substr($b->start_time, 0, 5) === '07:10' && (int) $b->teacher_user_id === $guru2->id
            && $b->room === null && $kY1 === 404 && $kY2 === 404 && ClassSchedule::forSchool($y->id)->whereKey($jadwalY->id)->exists()
            && ! ClassSchedule::forSchool($x->id)->whereKey($jB->id)->exists() && str_contains($okHapus, 'dihapus'),
            '2.2 Ubah jadwal (hari, jam, guru, ruang dikosongkan); hapus jadwal tanpa jurnal; jadwal sekolah lain 404', "{$k1}/{$kY1}/{$kY2} | {$okHapus}");

        $pelajaran = app(LessonService::class);
        $sesi = $pelajaran->bukaSesi($jA->fresh(), '2026-12-21', $guru1);
        $pelajaran->isiJurnal($sesi, 'Persamaan linear W7a', 'Latihan soal', $guru1);
        $this->web($adm, 'DELETE', '/sekolah/jadwal/' . $jA->id);
        $okNonaktif = (string) $this->flash('success');
        [, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal?kelas=' . $k7a->id);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/jadwal?kelas=' . $k7a->id . '&nonaktif=1');
        $this->cek(str_contains($okNonaktif, 'dinonaktifkan') && $jA->fresh()->is_active === false && ! str_contains($h1, '07:00–08:20') && str_contains($h2, '07:00–08:20')
            && str_contains($h2, 'nonaktif'),
            '2.3 Jadwal yang sudah punya jurnal mengajar tidak dihapus, hanya dinonaktifkan (tampil bila "tampilkan nonaktif")', $okNonaktif);

        // ---------- 3. Impor & unduh ----------
        $this->newLine();
        $this->line('<comment>-- 3. Impor & unduh jadwal --</comment>');
        $res = $this->webRaw($adm, 'GET', '/sekolah/jadwal/impor/template');
        $isiT = $this->isiUnduhan($res);
        $csv = "kelas;hari;jam_ke;mulai;selesai;mapel;kode_mapel;guru;ruang\n7B;Selasa;1;07:00;08:00;IPA Terpadu W7a;IPAW7;{$guru2->email};Lab\n";
        $this->webFile($adm, 'POST', '/sekolah/jadwal/impor', ['simpan' => 1, 'semester_id' => $smt1->id], ['file' => $this->berkasCsv($csv)]);
        [, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal/impor');
        $belumAda = ! Subject::forSchool($x->id)->where('name', 'IPA Terpadu W7a')->exists();
        $this->webFile($adm, 'POST', '/sekolah/jadwal/impor', ['simpan' => 0, 'buat_mapel' => 1, 'semester_id' => $smt1->id], ['file' => $this->berkasCsv($csv)]);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/jadwal/impor');
        $ujiCoba = ! ClassSchedule::forSchool($x->id)->where('school_class_id', $k7b->id)->exists() && ! Subject::forSchool($x->id)->where('name', 'IPA Terpadu W7a')->exists();
        $this->webFile($adm, 'POST', '/sekolah/jadwal/impor', ['simpan' => 1, 'buat_mapel' => 1, 'semester_id' => $smt1->id], ['file' => $this->berkasCsv($csv)]);
        $jImpor = ClassSchedule::forSchool($x->id)->with('subject')->where('school_class_id', $k7b->id)->first();
        $res2 = $this->webRaw($adm, 'GET', '/sekolah/jadwal/unduh?semester=' . $smt1->id);
        $isiU = $this->isiUnduhan($res2);
        $this->cek($res->getStatusCode() === 200 && str_contains($isiT, 'kelas') && str_contains($isiT, 'guru')
            && str_contains($h1, 'belum ada') && $belumAda && str_contains($h2, 'Belum disimpan') && $ujiCoba
            && $jImpor && $jImpor->subject?->name === 'IPA Terpadu W7a' && $jImpor->day_of_week === 2 && (int) $jImpor->teacher_user_id === $guru2->id && $jImpor->room === 'Lab'
            && $res2->getStatusCode() === 200 && str_contains($isiU, 'IPA Terpadu W7a') && str_contains($isiU, 'Selasa') && ! str_contains($isiU, 'Sekolah Lain'),
            '3.1 Template; impor tanpa "buat mapel" ditolak per baris; uji coba tidak menyimpan; impor + buat mapel tersimpan; unduh jadwal (kolom = template)');

        // ---------- 4. Jurnal mengajar ----------
        $this->newLine();
        $this->line('<comment>-- 4. Jurnal mengajar --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/jadwal/jurnal?dari=2026-12-01&sampai=2026-12-21');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/jadwal/jurnal?tab=guru&dari=2026-12-01&sampai=2026-12-21');
        [$k3, $h3] = $this->web($adm, 'GET', '/sekolah/jadwal/jurnal?tab=mapel&dari=2026-12-01&sampai=2026-12-21&kelas=' . $k7a->id);
        [$k4, $h4] = $this->web($adm, 'GET', '/sekolah/jadwal/jurnal?tab=mapel');
        $res = $this->webRaw($adm, 'GET', '/sekolah/jadwal/jurnal/unduh?dari=2026-12-01&sampai=2026-12-21');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Persamaan linear W7a') && str_contains($h1, 'Latihan soal') && $k2 === 200 && str_contains($h2, 'Pak Guru IPA W7a')
            && $k3 === 200 && str_contains($h3, 'Andi Naik W7a') && str_contains($h3, 'Matematika W7a') && $k4 === 200 && str_contains($h4, 'Pilih kelas')
            && $res->getStatusCode() === 200 && str_contains($isi, 'Persamaan linear W7a'),
            '4.1 Daftar jurnal, keterisian jurnal guru, kehadiran per mapel (wajib pilih kelas), Excel', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 5. Kenaikan kelas ----------
        $this->newLine();
        $this->line('<comment>-- 5. Kenaikan kelas --</comment>');
        $url = '/sekolah/kelas/kenaikan?dari=' . $t26->id . '&ke=' . $t27->id;
        [$k1, $h1] = $this->web($adm, 'GET', $url);
        $this->web($adm, 'POST', '/sekolah/kelas/kenaikan', ['dari' => $t26->id, 'ke' => $t27->id, 'jalankan' => 1]);
        $tetap = (int) $s1->fresh()->current_class_id === $k7a->id;
        [$k8a, $k7a27] = SchoolContext::run($x->id, function () use ($unitX, $t27) {
            $hasil = [];
            foreach ([['8A', 8], ['7A', 7]] as [$nama, $tk]) {
                $k = new SchoolClass();
                $k->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t27->id, 'name' => $nama, 'grade_level' => $tk, 'is_active' => true])->save();
                $hasil[] = $k;
            }

            return $hasil;
        });
        [$k2, $h2] = $this->web($adm, 'GET', $url);
        [$k3, $h3] = $this->web($adm, 'POST', '/sekolah/kelas/kenaikan', ['dari' => $t26->id, 'ke' => $t27->id, 'siswa' => [$s2->id => 'tinggal', $s1->id => ''], 'jalankan' => 0]);
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/kelas/kenaikan', ['dari' => $t26->id, 'ke' => $t27->id, 'jalankan' => 1]);
        [$k5] = $this->web($adm, 'GET', '/sekolah/kelas/kenaikan?dari=' . $tahunY->id . '&ke=' . $t27->id);
        $this->cek($k1 === 200 && str_contains($h1, 'belum ada kelas tingkat 8') && $tetap && $k2 === 200 && str_contains($h2, 'Andi Naik W7a') && str_contains($h2, 'lulus 1') && str_contains($h2, 'naik 2')
            && $k3 === 200 && str_contains($h3, 'tinggal 1') && $k4 === 403 && $k5 === 404 && (int) $s1->fresh()->current_class_id === $k7a->id,
            '5.1 Rencana kenaikan: kelas tujuan belum ada = kesalahan (tidak dijalankan); 7A->8A, 9A lulus; ubah per siswa (tinggal) diperiksa ulang; kepsek 403; tahun sekolah lain 404',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");

        [, , $l1] = $this->web($adm, 'POST', '/sekolah/kelas/kenaikan', ['dari' => $t26->id, 'ke' => $t27->id, 'siswa' => [$s2->id => 'tinggal'], 'tanggal' => '2027-07-01',
            'aktifkan' => 1, 'jalankan' => 1]);
        $ok = (string) $this->flash('success');
        $a = $s1->fresh();
        $b = $s2->fresh();
        $c = $s3->fresh();
        $riwayat = DB::table('student_class_histories')->where('student_id', $s1->id)->orderBy('id')->get();
        $this->cek(str_contains($l1, '/sekolah/kelas') && str_contains($ok, 'naik 1') && str_contains($ok, 'tinggal kelas 1') && str_contains($ok, 'lulus 1')
            && (int) $a->current_class_id === $k8a->id && (int) $b->current_class_id === $k7a27->id && $c->status === 'lulus' && $c->current_class_id === null
            && $riwayat->count() === 2 && $riwayat->first()->ended_at !== null && $t27->fresh()->is_active && ! $t26->fresh()->is_active,
            '5.2 Jalankan: Andi naik 8A, Bunga tinggal di 7A tahun baru, Citra lulus; riwayat kelas lama ditutup; tahun ajaran baru aktif', $ok);

        // ---------- 6. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 6. Akses & menu --</comment>');
        [$k1, $h1] = $this->web($kepsek, 'GET', '/sekolah/jadwal?semester=' . $smt1->id . '&kelas=' . $k7b->id);
        [$k2] = $this->web($kepsek, 'POST', '/sekolah/jadwal', ['day_of_week' => 4, 'start_time' => '07:00', 'end_time' => '08:00'] + $dasar);
        [$k3] = $this->web($kepsek, 'POST', '/sekolah/jadwal/mapel', ['name' => 'Mapel Kepsek W7a']);
        [$k4, $h4] = $this->web($kepsek, 'GET', '/sekolah/kelas/kenaikan?dari=' . $t26->id . '&ke=' . $t27->id);
        [$k5, , $l5] = $this->web($guru1, 'GET', '/sekolah/jadwal');
        [$k6, $h6] = $this->web($adm, 'GET', '/sekolah/kelas');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k7] = $this->web($adm, 'GET', '/sekolah/jadwal');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $audit = DB::table('school_audit_logs')->where('auditable_type', (new ClassSchedule())->getMorphClass())->where('auditable_id', $jImpor?->id)->first();
        $this->cek($k1 === 200 && str_contains($h1, 'IPA Terpadu W7a') && ! str_contains($h1, 'Tambah jadwal') && $k2 === 403 && $k3 === 403 && $k4 === 200 && ! str_contains($h4, 'Jalankan kenaikan')
            && $k5 === 302 && str_ends_with(rtrim($l5, '/'), '/sekolah') && $k6 === 200 && str_contains($h6, 'Kenaikan kelas') && $k7 === 402 && in_array('Jadwal', $label, true)
            && ! in_array('Keuangan', $label, true) && $audit && $audit->source === 'web',
            '6.1 Kepsek hanya melihat (tambah jadwal / mapel 403, tombol kenaikan tersembunyi); guru dialihkan; langganan habis 402; menu Jadwal (Keuangan belum tampil); audit "web"',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}");
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w7auji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'jadwal_w7auji.csv', 'text/csv', null, true);
    }

    /** Pesan flash / galat validasi dari permintaan TERAKHIR (umur flash: hanya sampai permintaan berikutnya selesai). */
    private function flash(string $kunci): mixed
    {
        return app('session.store')->get($kunci);
    }

    /** POST multipart dengan berkas. @return array{0: int, 1: string, 2: string} */
    private function webFile(User $u, string $metode, string $url, array $isi, array $berkas): array
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], $berkas,
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/sekolah')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
    }

    private function langganan(Company $c, SubscriptionPlan $plan): CompanySubscription
    {
        return CompanySubscription::create(['company_id' => $c->id, 'plan_id' => $plan->id, 'status' => 'active',
            'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)]);
    }

    private function lembaga(string $nama, string $jenis): Company
    {
        $c = new Company();
        $c->forceFill([
            'name' => $nama, 'email' => 'uji-w7a-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W7a',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w7a-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w7a'),
        ])->save();

        return $u->fresh();
    }

    private function webRaw(User $u, string $metode, string $url, array $isi = []): Response
    {
        app('auth')->forgetGuards();
        app('auth')->guard('web')->setUser($u->fresh());
        $res = app(HttpKernel::class)->handle(Request::create($url, $metode, $isi, [], [],
            ['HTTP_ACCEPT' => 'text/html', 'REMOTE_ADDR' => '10.9.8.7', 'HTTP_REFERER' => url('/sekolah')]));
        Cache::store('array')->flush();
        app('auth')->forgetGuards();

        return $res;
    }

    /** @return array{0: int, 1: string, 2: string} status, html, alamat redirect */
    private function web(User $u, string $metode, string $url, array $isi = []): array
    {
        $res = $this->webRaw($u, $metode, $url, $isi);

        return [$res->getStatusCode(), (string) $res->getContent(), (string) $res->headers->get('Location', '')];
    }

    /** Isi teks unduhan: xlsx -> isi lembar, csv -> apa adanya. */
    private function isiUnduhan(Response $res): string
    {
        if ($res instanceof BinaryFileResponse) {
            $f = $res->getFile()->getPathname();
            $this->sementara[] = $f;
            $zip = new ZipArchive();
            if (str_contains((string) $res->headers->get('Content-Disposition'), '.xlsx') && $zip->open($f) === true) {
                $isi = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
                $zip->close();

                return html_entity_decode($isi, ENT_QUOTES | ENT_XML1, 'UTF-8');
            }

            return (string) file_get_contents($f);
        }
        ob_start();
        $res->sendContent();

        return (string) ob_get_clean();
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
