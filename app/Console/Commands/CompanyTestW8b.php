<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ClassSchedule;
use App\Models\School\LessonAttendance;
use App\Models\School\LessonSession;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\StaffAttendance;
use App\Models\School\StaffLeaveRequest;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\School\StudentPoint;
use App\Models\School\Subject;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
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
 * Tahap W8b: uji menu web guru / staf ("Tugas Saya") - jadwal mengajar, buka pertemuan, daftar hadir & jurnal, guru pengganti, tandai kosong,
 * absensi kelas perwalian / kelas yang diajar, izin siswa (catat & putuskan), catat poin, absen saya & izin pegawai, langganan, pemisahan data.
 *
 *   php artisan company:test-w8b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN.
 */
class CompanyTestW8b extends Command
{
    protected $signature = 'company:test-w8b';

    protected $description = 'Tahap W8b: uji menu web guru & staf - Tugas Saya (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'semesters', 'school_classes',
        'students', 'student_class_histories', 'school_subjects', 'school_class_schedules', 'school_lesson_sessions', 'school_lesson_attendances',
        'student_attendances', 'staff_attendances', 'student_leave_requests', 'staff_leave_requests', 'school_violation_types', 'school_point_thresholds',
        'school_student_points', 'school_point_threshold_hits', 'personal_access_tokens', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W8b: menu web guru & staf (Tugas Saya) ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.my.teaching', 'school.web.my.teaching.open', 'school.web.my.teaching.empty', 'school.web.my.teaching.show',
            'school.web.my.teaching.attendance', 'school.web.my.teaching.journal', 'school.web.my.homeroom', 'school.web.my.homeroom.leaves',
            'school.web.my.homeroom.leaves.decide', 'school.web.my.students.show', 'school.web.my.students.leave', 'school.web.my.students.point',
            'school.web.my.attendance', 'school.web.my.attendance.leave', 'school.web.my.attendance.leave.cancel'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W8b terdaftar (Tugas Saya: mengajar, wali kelas, absen saya)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.my.teaching')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,guru,staf,musyrif', $mw, true),
            'Menu Tugas Saya memakai penjaga tenant.web:school,guru,staf,musyrif + konteks sekolah (SchoolWeb)', implode(', ', $mw));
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
            'name' => 'UJI W8b Sekolah', 'slug' => 'uji-w8b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W8b', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W8b SMP Guru', 'school');
        $y = $this->lembaga('UJI W8b SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Guru W8b');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Guru W8b');
        $guru1 = $this->buatUser($x->id, 'guru', 'Pak Wali 7A W8b');
        $guru2 = $this->buatUser($x->id, 'guru', 'Bu Mapel W8b');
        $guruY = $this->buatUser($y->id, 'guru', 'Guru Sekolah Lain W8b');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        [$k7a, $k7b, $a1, $a2, $b1, $j1, $j2, $jenis] = SchoolContext::run($x->id, function () use ($unitX, $guru1, $guru2) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $sm = new Semester();
            $sm->forceFill(['academic_year_id' => $t->id, 'number' => 1, 'name' => 'Ganjil', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true])->save();
            $a = new SchoolClass();
            $a->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru1->id, 'is_active' => true])->save();
            $b = new SchoolClass();
            $b->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7B', 'grade_level' => 7, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['W8B-001', 'Andi Rajin W8b', $a], ['W8B-002', 'Bunga Sakit W8b', $a], ['W8B-003', 'Citra Kelas B W8b', $b]] as [$nis, $nama, $k]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nama, 'gender' => 'L', 'status' => 'aktif'])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
                $siswa[] = $s->fresh();
            }
            $m1 = new Subject();
            $m1->forceFill(['school_unit_id' => $unitX->id, 'name' => 'Bahasa Indonesia W8b', 'code' => 'BINW8B'])->save();
            $m2 = new Subject();
            $m2->forceFill(['school_unit_id' => $unitX->id, 'name' => 'Matematika W8b', 'code' => 'MTKW8B'])->save();
            $j1 = new ClassSchedule();
            $j1->forceFill(['semester_id' => $sm->id, 'school_class_id' => $a->id, 'subject_id' => $m1->id, 'teacher_user_id' => $guru1->id, 'day_of_week' => 1,
                'start_time' => '07:00', 'end_time' => '08:00', 'room' => 'R-7A', 'is_active' => true])->save();
            $j2 = new ClassSchedule();
            $j2->forceFill(['semester_id' => $sm->id, 'school_class_id' => $a->id, 'subject_id' => $m2->id, 'teacher_user_id' => $guru2->id, 'day_of_week' => 1,
                'start_time' => '08:00', 'end_time' => '09:00', 'is_active' => true])->save();
            $v = new ViolationType();
            $v->forceFill(['school_unit_id' => $unitX->id, 'name' => 'Tidak bawa buku W8b', 'category' => 'pelanggaran', 'points' => 5, 'is_active' => true])->save();
            $hadir = new StudentAttendance();
            $hadir->forceFill(['school_unit_id' => $unitX->id, 'student_id' => $siswa[0]->id, 'school_class_id' => $a->id, 'date' => '2026-12-21',
                'status' => 'hadir', 'late_minutes' => 0, 'source' => 'manual'])->save();
            foreach ([['2026-12-21', 'terlambat', 10, '2026-12-21 07:10:00'], ['2026-12-18', 'hadir', 0, '2026-12-18 06:50:00']] as [$tgl, $st, $mnt, $jam]) {
                $p = new StaffAttendance();
                $p->forceFill(['school_unit_id' => $unitX->id, 'user_id' => $guru1->id, 'date' => $tgl, 'status' => $st, 'late_minutes' => $mnt,
                    'check_in_at' => $jam, 'source' => 'manual'])->save();
            }

            return [$a, $b, $siswa[0], $siswa[1], $siswa[2], $j1, $j2, $v];
        });
        $sY = SchoolContext::run($y->id, function () use ($y) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'W8BY-001', 'name' => 'Siswa Sekolah Lain W8b', 'gender' => 'P', 'status' => 'aktif'])->save();

            return $s;
        });

        // ---------- 1. Akses & menu ----------
        $this->line('<comment>-- 1. Akses & menu Tugas Saya --</comment>');
        [$k1, $h1] = $this->web($guru1, 'GET', '/sekolah');
        [$k2, , $l2] = $this->web($adm, 'GET', '/sekolah/saya/mengajar');
        [$k3, , $l3] = $this->web($kepsek, 'GET', '/sekolah/saya/absen');
        $label = collect(TenantMenu::untuk($guru1))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 200 && str_contains($h1, 'Tugas Saya') && ! str_contains($h1, 'sedang disiapkan') && ! str_contains($h1, 'Absensi per kelas hari ini')
            && $k2 === 302 && str_ends_with(rtrim($l2, '/'), '/sekolah') && $k3 === 302 && ! array_diff(['Mengajar', 'Wali Kelas', 'Absen Saya'], $label),
            '1.1 Dashboard guru menunjuk menu Tugas Saya (Mengajar / Wali Kelas / Absen Saya); admin & kepsek dialihkan dari /sekolah/saya', "{$k1}/{$k2}/{$k3}");

        // ---------- 2. Mengajar ----------
        $this->newLine();
        $this->line('<comment>-- 2. Mengajar: buka pertemuan, daftar hadir, jurnal, pengganti, kosong --</comment>');
        [$k1, $h1] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar');
        [, , $l2] = $this->web($guru1, 'POST', '/sekolah/saya/mengajar/buka', ['schedule_id' => $j1->id, 'date' => '2026-12-21']);
        $sesi = LessonSession::forSchool($x->id)->where('class_schedule_id', $j1->id)->whereDate('date', '2026-12-21')->first();
        [$k3, $h3] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar/' . $sesi?->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Bahasa Indonesia W8b') && str_contains($h1, 'R-7A') && str_contains($h1, 'Buka pertemuan')
            && str_contains($h1, 'Matematika W8b (Bu Mapel W8b)') && $sesi && $sesi->status === 'terlaksana' && str_ends_with($l2, '/sekolah/saya/mengajar/' . $sesi->id)
            && $k3 === 200 && str_contains($h3, 'Andi Rajin W8b') && str_contains($h3, 'Bunga Sakit W8b') && ! str_contains($h3, 'Citra Kelas B W8b'),
            '2.1 Jadwal hari ini tampil (plus jadwal guru lain untuk menggantikan); buka pertemuan membuat daftar hadir kelas 7A', "{$k1}/{$k3}");

        $this->web($guru1, 'PUT', '/sekolah/saya/mengajar/' . $sesi?->id . '/hadir', ['status' => [$a1->id => 'hadir', $a2->id => 'alpa'], 'catatan' => [$a2->id => 'Tanpa kabar W8b']]);
        $okHadir = (string) $this->flash('success');
        $this->web($guru1, 'PUT', '/sekolah/saya/mengajar/' . $sesi?->id . '/hadir', ['status' => [$a1->id => 'bolos']]);
        $errHadir = $this->flash('errors');
        $this->web($guru1, 'PUT', '/sekolah/saya/mengajar/' . $sesi?->id . '/jurnal', ['topic' => 'Teks deskripsi W8b', 'notes' => 'Lanjut minggu depan']);
        $bA2 = LessonAttendance::forSchool($x->id)->where('lesson_session_id', $sesi?->id)->where('student_id', $a2->id)->first();
        [$k4, $h4] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar');
        $this->cek(str_contains($okHadir, 'Daftar hadir disimpan') && $bA2?->status === 'alpa' && $bA2->notes === 'Tanpa kabar W8b' && $bA2->source === 'guru'
            && $errHadir !== null && $errHadir->has('status.' . $a1->id) && $sesi?->fresh()->topic === 'Teks deskripsi W8b' && $sesi->fresh()->notes === 'Lanjut minggu depan'
            && $k4 === 200 && str_contains($h4, 'Daftar hadir &amp; jurnal') && str_contains($h4, 'Pertemuan 14 hari terakhir'),
            '2.2 Simpan daftar hadir (status + catatan, sumber "guru"); status tak dikenal ditolak; jurnal materi tersimpan & tampil di riwayat', $okHadir);

        [$kG2] = $this->web($guru2, 'GET', '/sekolah/saya/mengajar/' . $sesi?->id);
        [$kGY] = $this->web($guruY, 'GET', '/sekolah/saya/mengajar/' . $sesi?->id);
        [$kGY2] = $this->web($guruY, 'POST', '/sekolah/saya/mengajar/buka', ['schedule_id' => $j1->id, 'date' => '2026-12-21']);
        $this->web($guru1, 'POST', '/sekolah/saya/mengajar/buka', ['schedule_id' => $j2->id, 'date' => '2026-12-21', 'substitute' => '1']);
        $ganti = LessonSession::forSchool($x->id)->where('class_schedule_id', $j2->id)->first();
        [$kG] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar/' . $ganti?->id);
        $this->web($guru1, 'POST', '/sekolah/saya/mengajar/buka', ['schedule_id' => $j1->id, 'date' => '2026-12-28']);
        $errDepan = (string) $this->flash('error');
        $this->web($guru1, 'POST', '/sekolah/saya/mengajar/kosong', ['schedule_id' => $j1->id, 'date' => '2026-12-14', 'reason' => 'Rapat guru W8b']);
        $kosong = LessonSession::forSchool($x->id)->where('class_schedule_id', $j1->id)->whereDate('date', '2026-12-14')->first();
        [$k5, $h5] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar?tanggal=2026-12-14');
        $this->cek($kG2 === 404 && $kGY === 404 && $kGY2 === 404 && $ganti && $ganti->status === 'diganti' && (int) $ganti->taught_by_user_id === $guru1->id && $kG === 200
            && str_contains($errDepan, 'belum tiba') && ! LessonSession::forSchool($x->id)->whereDate('date', '2026-12-28')->exists()
            && $kosong && $kosong->status === 'kosong' && $k5 === 200 && str_contains($h5, '>kosong</span>'),
            '2.3 Pertemuan guru lain 404 (juga dari sekolah lain); buka sebagai guru pengganti; tanggal yang belum tiba ditolak; tandai kosong dengan alasan',
            "{$kG2}/{$kGY}/{$kGY2}/{$kG} | {$errDepan}");

        // ---------- 3. Wali kelas & siswa ----------
        $this->newLine();
        $this->line('<comment>-- 3. Wali kelas: absensi kelas, izin siswa, poin --</comment>');
        [$k1, $h1] = $this->web($guru1, 'GET', '/sekolah/saya/wali-kelas');
        [$k2, $h2] = $this->web($guru2, 'GET', '/sekolah/saya/wali-kelas');
        [$k3, $h3] = $this->web($guru2, 'GET', '/sekolah/saya/wali-kelas?kelas=' . $k7b->id);
        $this->cek($k1 === 200 && str_contains($h1, '7A (perwalian)') && str_contains($h1, 'Andi Rajin W8b') && str_contains($h1, 'Hadir') && ! str_contains($h1, 'Citra Kelas B W8b')
            && $k2 === 200 && str_contains($h2, '7A (diajar)') && str_contains($h2, 'Bunga Sakit W8b') && $k3 === 200 && str_contains($h3, 'bukan wali kelas') && ! str_contains($h3, 'Citra Kelas B W8b'),
            '3.1 Absensi harian kelas perwalian & kelas yang diajar; kelas lain ditolak', "{$k1}/{$k2}/{$k3}");

        $this->web($guru2, 'POST', '/sekolah/saya/siswa/' . $a2->id . '/izin', ['type' => 'sakit', 'start_date' => '2026-12-21', 'reason' => 'Demam W8b']);
        $okIzin = (string) $this->flash('success');
        $izin = StudentLeaveRequest::forSchool($x->id)->where('student_id', $a2->id)->first();
        $this->web($guru2, 'POST', '/sekolah/saya/siswa/' . $b1->id . '/izin', ['type' => 'izin', 'start_date' => '2026-12-21', 'reason' => 'Coba W8b']);
        $errBukan = (string) $this->flash('error');
        [$k4, $h4] = $this->web($guru1, 'GET', '/sekolah/saya/wali-kelas/izin');
        [$k5, $h5] = $this->web($guru2, 'GET', '/sekolah/saya/wali-kelas/izin');
        $this->web($guru2, 'POST', '/sekolah/saya/wali-kelas/izin/' . $izin?->id . '/putuskan', ['approve' => '1']);
        $errPutus = (string) $this->flash('error');
        $menunggu = $izin?->fresh()->status;
        $this->web($guru1, 'POST', '/sekolah/saya/wali-kelas/izin/' . $izin?->id . '/putuskan', ['approve' => '1', 'note' => 'Semoga lekas sembuh']);
        $okPutus = (string) $this->flash('success');
        $this->web($guru1, 'POST', '/sekolah/saya/siswa/' . $a1->id . '/izin', ['type' => 'izin', 'start_date' => '2026-12-22', 'end_date' => '2026-12-23', 'reason' => 'Lomba W8b']);
        $izinWali = StudentLeaveRequest::forSchool($x->id)->where('student_id', $a1->id)->first();
        $this->cek($izin && $menunggu === 'menunggu' && str_contains($okIzin, 'menunggu persetujuan') && $izin->end_date?->toDateString() === '2026-12-21'
            && str_contains($errBukan, 'tidak mengajar') && ! StudentLeaveRequest::forSchool($x->id)->where('student_id', $b1->id)->exists()
            && $k4 === 200 && str_contains($h4, 'Bunga Sakit W8b') && str_contains($h4, 'Setujui') && $k5 === 200 && str_contains($h5, 'belum menjadi wali kelas') && ! str_contains($h5, 'Demam W8b')
            && str_contains($errPutus, 'tidak berhak') && $izin->fresh()->status === 'disetujui' && $izin->fresh()->decision_note === 'Semoga lekas sembuh' && str_contains($okPutus, 'disetujui')
            && $izinWali && $izinWali->status === 'disetujui',
            '3.2 Guru mapel mencatat izin (menunggu) -> wali kelas menyetujui; guru mapel tidak bisa memutuskan; siswa kelas yang tidak diajar ditolak; izin dari wali kelas langsung disetujui',
            "{$okIzin} | {$errBukan} | {$errPutus}");

        [$k1, $h1] = $this->web($guru1, 'GET', '/sekolah/saya/siswa/' . $a1->id);
        $this->web($guru1, 'POST', '/sekolah/saya/siswa/' . $a1->id . '/poin', ['violation_type_id' => $jenis->id, 'date' => '', 'notes' => '']);
        $okPoin = (string) $this->flash('success');
        $poin = StudentPoint::forSchool($x->id)->where('student_id', $a1->id)->first();
        [$k2, , $l2] = $this->web($guru2, 'GET', '/sekolah/saya/siswa/' . $b1->id);
        $errLihat = (string) $this->flash('error');
        [$k3] = $this->web($guru1, 'GET', '/sekolah/saya/siswa/' . $sY->id);
        [$k4, $h4] = $this->web($guru1, 'GET', '/sekolah/saya/siswa/' . $a1->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Tidak bawa buku W8b') && str_contains($h1, 'Catat izin') && str_contains($okPoin, 'Poin dicatat') && $poin
            && $poin->date?->toDateString() === '2026-12-21' && (int) $poin->points === 5 && $k2 === 302 && str_ends_with($l2, '/sekolah/saya/wali-kelas')
            && str_contains($errLihat, 'tidak mengajar') && $k3 === 404 && $k4 === 200 && str_contains($h4, 'font-weight-bold">5'),
            '3.3 Halaman siswa: catat poin (tanggal kosong = hari ini) & total terbarui; siswa yang tidak diajar ditolak; siswa sekolah lain 404', "{$okPoin} | {$errLihat} | {$k3}");

        // ---------- 4. Absen saya ----------
        $this->newLine();
        $this->line('<comment>-- 4. Absen saya & izin pegawai --</comment>');
        [$k1, $h1] = $this->web($guru1, 'GET', '/sekolah/saya/absen');
        [$k2, $h2] = $this->web($guru1, 'GET', '/sekolah/saya/absen?bulan=2026-11');
        [$k3, $h3] = $this->web($guru1, 'GET', '/sekolah/saya/absen?bulan=2027-05');
        $this->cek($k1 === 200 && str_contains($h1, 'terlambat 10 menit') && str_contains($h1, 'Total terlambat 10 menit') && str_contains($h1, '06:50')
            && $k2 === 200 && str_contains($h2, 'Belum ada catatan absen.') && $k3 === 200 && str_contains($h3, 'value="2026-12"'),
            '4.1 Absen hari ini & rekap bulan (bulan lalu kosong; bulan depan dikembalikan ke bulan ini)', "{$k1}/{$k2}/{$k3}");

        $this->web($guru1, 'POST', '/sekolah/saya/absen/izin', ['type' => 'dinas', 'start_date' => '2026-12-23', 'end_date' => '', 'reason' => 'Workshop W8b']);
        $okAju = (string) $this->flash('success');
        $iz = StaffLeaveRequest::forSchool($x->id)->where('user_id', $guru1->id)->first();
        $this->web($guru1, 'POST', '/sekolah/saya/absen/izin', ['type' => 'cuti', 'start_date' => '2026-12-24', 'reason' => 'Salah jenis W8b']);
        $errJenis = $this->flash('errors');
        [$kLain] = $this->web($guru2, 'POST', '/sekolah/saya/absen/izin/' . $iz?->id . '/batal');
        [, $h4] = $this->web($guru1, 'GET', '/sekolah/saya/absen');
        $this->web($guru1, 'POST', '/sekolah/saya/absen/izin/' . $iz?->id . '/batal');
        $okBatal = (string) $this->flash('success');
        $this->cek($iz && $iz->type === 'dinas' && $iz->status === 'menunggu' && $iz->end_date?->toDateString() === '2026-12-23' && str_contains($okAju, 'menunggu persetujuan')
            && $errJenis !== null && $errJenis->has('type') && StaffLeaveRequest::forSchool($x->id)->where('user_id', $guru1->id)->count() === 1
            && $kLain === 404 && str_contains($h4, 'Workshop W8b') && $iz->fresh()->status === 'dibatalkan' && str_contains($okBatal, 'dibatalkan'),
            '4.2 Ajukan izin dinas (tanggal selesai kosong = 1 hari), jenis tak dikenal ditolak, izin orang lain 404, batalkan izin sendiri', "{$okAju} | {$okBatal} | {$kLain}");

        // ---------- 5. Langganan & audit ----------
        $this->newLine();
        $this->line('<comment>-- 5. Langganan & pemisahan data --</comment>');
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1] = $this->web($guru1, 'GET', '/sekolah/saya/mengajar');
        [$k2] = $this->web($guru1, 'POST', '/sekolah/saya/absen/izin', ['type' => 'izin', 'start_date' => '2026-12-28', 'reason' => 'Terkunci W8b']);
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        [$k3, $h3] = $this->web($guruY, 'GET', '/sekolah/saya/mengajar');
        [$k4, $h4] = $this->web($guruY, 'GET', '/sekolah/saya/wali-kelas');
        $audit = DB::table('school_audit_logs')->where('auditable_type', (new LessonSession())->getMorphClass())
            ->whereIn('auditable_id', array_filter([$sesi?->id, $ganti?->id, $kosong?->id]))->get();
        $this->cek($k1 === 402 && $k2 === 402 && StaffLeaveRequest::forSchool($x->id)->where('reason', 'Terkunci W8b')->doesntExist()
            && $k3 === 200 && ! str_contains($h3, 'Bahasa Indonesia W8b') && ! str_contains($h3, 'Matematika W8b') && $k4 === 200 && ! str_contains($h4, 'Andi Rajin W8b')
            && $audit->isNotEmpty() && $audit->every(fn ($a) => $a->source === 'web'),
            '5.1 Langganan habis 402 (tidak tersimpan); guru sekolah lain tidak melihat jadwal / siswa sekolah ini; audit pertemuan bersumber "web"', "{$k1}/{$k2}/{$k3}/{$k4} audit=" . $audit->count());
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w8buji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'pegawai_w8buji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w8b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W8b',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w8b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w8b'),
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
