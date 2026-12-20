<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Announcement;
use App\Models\School\Guardian;
use App\Models\School\PointThreshold;
use App\Models\School\PointThresholdHit;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\School\StudentLeaveRequest;
use App\Models\School\StudentPoint;
use App\Models\School\ViolationType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\AnnouncementService;
use App\Services\School\LeaveRequestService;
use App\Services\School\PointService;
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
 * Tahap W6: uji web sekolah kesiswaan - izin siswa / guru & staf / asrama (setujui, tolak, batalkan, catat izin lewat NIS; absensi ikut terisi &
 * dikembalikan), pengumuman ke wali (sasaran kelas / semua / siswa, jadwal tayang, terbit, batal, statistik penerima), poin pelanggaran & prestasi
 * (bawaan, jenis, ambang, catat & batalkan, peringatan & tindak lanjut, sinkron otomatis, rekap + Excel), akses kepala sekolah / guru,
 * pemisahan data antar sekolah.
 *
 *   php artisan company:test-w6        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW6 extends Command
{
    protected $signature = 'company:test-w6';

    protected $description = 'Tahap W6: uji web sekolah izin, pengumuman, poin pelanggaran (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'school_classes',
        'students', 'student_class_histories', 'guardians', 'guardian_student', 'student_attendances', 'staff_attendances', 'student_leave_requests',
        'staff_leave_requests', 'school_announcements', 'school_announcement_recipients', 'school_violation_types', 'school_point_thresholds',
        'school_student_points', 'school_point_threshold_hits', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W6: web sekolah izin, pengumuman, poin pelanggaran & prestasi ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.permissions.index', 'school.web.permissions.students.record', 'school.web.permissions.students.decide', 'school.web.permissions.students.cancel',
            'school.web.permissions.staff.decide', 'school.web.permissions.staff.cancel', 'school.web.permissions.boarding.decide', 'school.web.permissions.boarding.cancel',
            'school.web.announcements.index', 'school.web.announcements.create', 'school.web.announcements.store', 'school.web.announcements.show',
            'school.web.announcements.publish', 'school.web.announcements.cancel', 'school.web.points.index', 'school.web.points.export', 'school.web.points.alerts.handle',
            'school.web.points.student', 'school.web.points.record', 'school.web.points.void', 'school.web.points.types', 'school.web.points.defaults',
            'school.web.points.types.store', 'school.web.points.types.update', 'school.web.points.thresholds.store', 'school.web.points.thresholds.update',
            'school.web.points.thresholds.destroy', 'school.web.points.sync'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W6 terdaftar (izin, pengumuman, poin)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.permissions.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman izin memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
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
            'name' => 'UJI W6 Sekolah', 'slug' => 'uji-w6-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W6', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W6 SMP Tertib', 'school');
        $y = $this->lembaga('UJI W6 SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Tertib W6');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Tertib W6');
        $guru = $this->buatUser($x->id, 'guru', 'Pak Guru Dinas W6');
        $staf = $this->buatUser($x->id, 'staf', 'Staf TU W6');
        $admY = $this->buatUser($y->id, 'admin', 'Admin Sekolah Lain W6');
        $stafY = $this->buatUser($y->id, 'staf', 'Staf Sekolah Lain W6');
        $unitX = SchoolUnit::forSchool($x->id)->first();
        $tzUnit = $unitX->timezone ?: $tz;

        [$k7a, $k7b, $s1, $s2, $s3] = SchoolContext::run($x->id, function () use ($unitX, $guru) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $a = new SchoolClass();
            $a->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru->id, 'is_active' => true])->save();
            $b = new SchoolClass();
            $b->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7B', 'grade_level' => 7, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['W6-001', 'Andi Tertib W6', $a], ['W6-002', 'Bunga Izin W6', $a], ['W6-003', 'Citra Kelas B W6', $b]] as [$nis, $nama, $k]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nama, 'gender' => 'L', 'status' => 'aktif'])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
                $siswa[] = $s->fresh();
            }
            $g1 = Guardian::create(['name' => 'Wali Andi W6', 'phone' => '6281266660001']);
            $g1->linkStudent($siswa[0], 'wali', true, true);
            $g2 = Guardian::create(['name' => 'Wali Bunga W6', 'phone' => '6281266660002']);
            $g2->linkStudent($siswa[1], 'wali', true, false);

            return [$a, $b, $siswa[0], $siswa[1], $siswa[2]];
        });
        [$sY, $kelasY, $pengY] = SchoolContext::run($y->id, function () use ($y, $admY) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unit->id, 'academic_year_id' => $t->id, 'name' => '9Z', 'grade_level' => 9, 'is_active' => true])->save();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'W6Y-001', 'name' => 'Siswa Sekolah Lain W6', 'gender' => 'P', 'status' => 'aktif'])->save();
            $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
            $p = app(AnnouncementService::class)->buat($admY, ['title' => 'Pengumuman Sekolah Lain W6', 'body' => 'Isi lain', 'audience' => 'semua']);

            return [$s->fresh(), $k, $p];
        });
        $izinSvc = app(LeaveRequestService::class);
        $izinS2 = $izinSvc->submitStudentLeave($staf, $s2, 'izin', '2026-12-21', '2026-12-22', 'Acara keluarga W6');
        $izinGuru = $izinSvc->submitStaffLeave($guru, 'dinas', '2026-12-22', '2026-12-22', 'Workshop kurikulum W6');
        $izinY = $izinSvc->submitStudentLeave($stafY, $sY, 'izin', '2026-12-21', '2026-12-21', 'Izin sekolah lain W6');

        // ---------- 1. Izin ----------
        $this->line('<comment>-- 1. Izin siswa, guru & staf, asrama --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/izin');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/izin?jenis=pegawai');
        [$k3, $h3] = $this->web($adm, 'GET', '/sekolah/izin?jenis=asrama');
        [$k4, $h4] = $this->web($adm, 'GET', '/sekolah/izin?status=semua&q=W6-002');
        $this->cek($izinS2->status === 'menunggu' && $izinGuru->status === 'menunggu' && $k1 === 200 && str_contains($h1, 'Bunga Izin W6') && str_contains($h1, 'Acara keluarga W6')
            && str_contains($h1, 'Setujui') && ! str_contains($h1, 'Sekolah Lain') && $k2 === 200 && str_contains($h2, 'Pak Guru Dinas W6') && str_contains($h2, 'Workshop kurikulum W6')
            && $k3 === 200 && str_contains($h3, 'Tidak ada izin') && $k4 === 200 && str_contains($h4, 'Bunga Izin W6'),
            '1.1 Daftar izin menunggu: siswa, guru & staf, asrama, cari NIS; izin sekolah lain tidak tampil', "{$k1}/{$k2}/{$k3}/{$k4}");

        $this->web($adm, 'POST', '/sekolah/izin/siswa/' . $izinS2->id . '/putuskan', ['approve' => 1, 'note' => 'Disetujui W6']);
        $ok = (string) $this->flash('success');
        $baris = StudentAttendance::forSchool($x->id)->where('student_id', $s2->id)->where('leave_request_id', $izinS2->id)->get();
        $this->web($adm, 'POST', '/sekolah/izin/siswa/' . $izinS2->id . '/putuskan', ['approve' => 0]);
        $errDua = (string) $this->flash('error');
        [$kY] = $this->web($adm, 'POST', '/sekolah/izin/siswa/' . $izinY->id . '/putuskan', ['approve' => 1]);
        $i = $izinS2->fresh();
        $this->cek($i->status === 'disetujui' && (int) $i->decided_by === $adm->id && $i->decision_note === 'Disetujui W6' && str_contains($ok, 'disetujui')
            && $baris->count() >= 1 && $baris->every(fn ($b) => $b->status === 'izin' && $b->source === 'izin') && $baris->contains(fn ($b) => Carbon::parse($b->date)->toDateString() === '2026-12-21')
            && str_contains($errDua, 'sudah diputuskan') && $kY === 404 && $izinY->fresh()->status === 'menunggu',
            '1.2 Setujui izin siswa: absensi hari sekolah diisi "izin"; diputuskan dua kali ditolak; izin sekolah lain 404', "{$ok} | {$errDua} | {$kY} | {$baris->count()}");

        $this->web($adm, 'POST', '/sekolah/izin/siswa/' . $izinS2->id . '/batalkan', ['note' => 'Ternyata masuk']);
        $this->cek($izinS2->fresh()->status === 'dibatalkan' && ! StudentAttendance::forSchool($x->id)->where('student_id', $s2->id)->exists(),
            '1.3 Batalkan izin yang sudah disetujui: absensi yang dibuat izin dihapus lagi');

        [, , $l1] = $this->web($adm, 'POST', '/sekolah/izin/siswa', ['nis' => 'W6-001', 'type' => 'sakit', 'start_date' => '2026-12-21', 'end_date' => '', 'reason' => 'Demam W6']);
        $catat = StudentLeaveRequest::forSchool($x->id)->where('student_id', $s1->id)->first();
        $absen1 = StudentAttendance::forSchool($x->id)->where('student_id', $s1->id)->where('date', '2026-12-21')->first();
        $this->web($adm, 'POST', '/sekolah/izin/siswa', ['nis' => 'W6Y-001', 'type' => 'izin', 'start_date' => '2026-12-21', 'reason' => 'Coba']);
        $errNis = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/izin/siswa', ['nis' => 'W6-003', 'type' => 'izin', 'start_date' => '2026-11-01', 'end_date' => '2026-11-02', 'reason' => 'Terlalu lama']);
        $errMundur = (string) $this->flash('error');
        $this->cek($catat && $catat->status === 'disetujui' && $catat->type === 'sakit' && $catat->end_date->toDateString() === '2026-12-21' && str_contains($l1, 'status=disetujui')
            && $absen1 && $absen1->status === 'sakit' && str_contains($errNis, 'tidak ditemukan') && str_contains($errMundur, 'mundur maksimal 30')
            && ! StudentLeaveRequest::forSchool($x->id)->where('student_id', $s3->id)->exists(),
            '1.4 Catat izin siswa lewat NIS (langsung disetujui, absensi = sakit); NIS sekolah lain & mundur > 30 hari ditolak', "{$errNis} | {$errMundur}");

        $this->web($adm, 'POST', '/sekolah/izin/pegawai/' . $izinGuru->id . '/putuskan', ['approve' => 1]);
        $sg = StaffAttendance::forSchool($x->id)->where('user_id', $guru->id)->where('leave_request_id', $izinGuru->id)->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/izin?jenis=pegawai&status=disetujui');
        $this->cek($izinGuru->fresh()->status === 'disetujui' && $sg && $sg->status === 'dinas' && $k1 === 200 && str_contains($h1, 'Pak Guru Dinas W6') && str_contains($h1, 'Admin Tertib W6'),
            '1.5 Setujui izin dinas guru: absensi pegawai diisi "dinas"', (string) $this->flash('error'));

        // ---------- 2. Pengumuman ----------
        $this->newLine();
        $this->line('<comment>-- 2. Pengumuman ke wali --</comment>');
        [$k0] = $this->web($adm, 'GET', '/sekolah/pengumuman/tambah');
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Rapat Wali 7A W6', 'body' => "Rapat wali murid kelas 7A\nSabtu pukul 08.00", 'audience' => 'kelas',
            'school_unit_id' => '', 'grade_level' => '', 'school_class_id' => $k7a->id, 'nis_list' => '', 'publish_at' => '', 'expires_at' => '', 'publish' => 1]);
        $p1 = Announcement::forSchool($x->id)->where('title', 'Rapat Wali 7A W6')->first();
        $pen = $p1 ? DB::table('school_announcement_recipients')->where('announcement_id', $p1->id)->get()->keyBy('student_id') : collect();
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/pengumuman/' . $p1?->id);
        $this->cek($k0 === 200 && $p1 && $p1->status === 'terbit' && (int) $p1->school_class_id === $k7a->id && str_ends_with($l1, '/sekolah/pengumuman/' . $p1->id)
            && $pen->count() === 2 && $pen->get($s1->id)?->notify_status === 'menunggu' && $pen->get($s2->id)?->notify_status === 'lewati'
            && $k2 === 200 && str_contains($h2, 'Wali Andi W6') && str_contains($h2, 'tidak dikirim') && str_contains($h2, '1 notifikasi menunggu'),
            '2.1 Pengumuman kelas 7A langsung terbit: 2 wali penerima (wali yang mematikan notifikasi = tidak dikirim); statistik & daftar penerima', "{$k0}/{$k2} | {$l1}");

        $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Libur Semester W6', 'body' => 'Libur mulai 26 Desember', 'audience' => 'semua',
            'publish_at' => '2026-12-25T07:00', 'expires_at' => '2026-12-31T17:00', 'publish' => 0]);
        $p2 = Announcement::forSchool($x->id)->where('title', 'Libur Semester W6')->first();
        $draf = $p2 && $p2->status === 'draf' && ! DB::table('school_announcement_recipients')->where('announcement_id', $p2->id)->exists()
            && $p2->publish_at->eq(Carbon::parse('2026-12-25 07:00', $tzUnit)) && $p2->expires_at->eq(Carbon::parse('2026-12-31 17:00', $tzUnit));
        $this->web($adm, 'POST', '/sekolah/pengumuman/' . $p2?->id . '/terbitkan');
        $okTerbit = (string) $this->flash('success');
        $terbit = $p2?->fresh()->status === 'terbit' && DB::table('school_announcement_recipients')->where('announcement_id', $p2->id)->count() === 2;
        $this->web($adm, 'POST', '/sekolah/pengumuman/' . $p2?->id . '/batalkan');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/pengumuman');
        $this->cek($draf && $terbit && str_contains($okTerbit, 'diterbitkan ke 2 wali') && $p2->fresh()->status === 'dibatalkan'
            && ! DB::table('school_announcement_recipients')->where('announcement_id', $p2->id)->where('notify_status', 'menunggu')->exists()
            && $k1 === 200 && str_contains($h1, 'Rapat Wali 7A W6') && str_contains($h1, 'Libur Semester W6') && ! str_contains($h1, 'Sekolah Lain'),
            '2.2 Draf "semua wali" dengan jadwal tayang (jam lokal), diterbitkan, lalu dibatalkan (antrean notifikasi dihentikan); daftar tanpa data sekolah lain', $okTerbit);

        $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Untuk Andi W6', 'body' => 'Isi', 'audience' => 'siswa', 'nis_list' => "W6-001, W6Y-001", 'publish' => 1]);
        $errNis = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Untuk Andi W6', 'body' => 'Isi', 'audience' => 'siswa', 'nis_list' => '', 'publish' => 1]);
        $errKosong = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Untuk Andi W6', 'body' => 'Isi', 'audience' => 'siswa', 'nis_list' => "W6-001\n", 'publish' => 1]);
        $p3 = Announcement::forSchool($x->id)->where('title', 'Untuk Andi W6')->get();
        $this->web($adm, 'POST', '/sekolah/pengumuman', ['title' => 'Kelas 7B W6', 'body' => 'Isi', 'audience' => 'kelas', 'school_class_id' => $k7b->id, 'publish' => 1]);
        $errWali = (string) $this->flash('error');
        [$kY1] = $this->web($adm, 'GET', '/sekolah/pengumuman/' . $pengY->id);
        [$kY2] = $this->web($adm, 'POST', '/sekolah/pengumuman/' . $pengY->id . '/terbitkan');
        $this->cek(str_contains($errNis, 'NIS tidak ditemukan di sekolah ini: W6Y-001') && str_contains($errKosong, 'minimal satu NIS') && $p3->count() === 1
            && $p3->first()->target_student_ids === [$s1->id] && DB::table('school_announcement_recipients')->where('announcement_id', $p3->first()->id)->count() === 1
            && str_contains($errWali, 'Tidak ada wali penerima') && ! Announcement::forSchool($x->id)->where('title', 'Kelas 7B W6')->exists()
            && $kY1 === 404 && $kY2 === 404 && $pengY->fresh()->status === 'draf',
            '2.3 Sasaran siswa lewat NIS (NIS sekolah lain / kosong ditolak); kelas tanpa wali tidak tersimpan sama sekali; pengumuman sekolah lain 404',
            "{$errNis} | {$errKosong} | {$errWali} | {$kY1}/{$kY2}");

        // ---------- 3. Poin ----------
        $this->newLine();
        $this->line('<comment>-- 3. Poin pelanggaran & prestasi --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/poin');
        $this->web($adm, 'POST', '/sekolah/poin/bawaan');
        $okBawaan = (string) $this->flash('success');
        $nJenis = ViolationType::forSchool($x->id)->count();
        $nAmbang = PointThreshold::forSchool($x->id)->count();
        $this->web($adm, 'POST', '/sekolah/poin/bawaan');
        $errBawaan = (string) $this->flash('error');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/poin/jenis');
        $this->cek($k1 === 200 && str_contains($h1, 'Belum ada jenis') && str_contains($okBawaan, '7 jenis & 4 ambang') && $nJenis === 7 && $nAmbang === 4
            && str_contains($errBawaan, 'sudah ada') && ViolationType::forSchool($x->id)->count() === 7 && $k2 === 200 && str_contains($h2, 'Berkelahi') && str_contains($h2, 'Surat Peringatan 1')
            && ViolationType::forSchool($y->id)->doesntExist(),
            '3.1 Isi jenis & ambang bawaan (7 jenis, 4 ambang) sekali saja; halaman jenis & ambang', "{$okBawaan} | {$errBawaan}");

        $tipe = ['code' => '', 'name' => 'Merokok W6', 'category' => 'pelanggaran', 'points' => 30, 'auto_source' => '', 'effective_from' => '', 'description' => '', 'school_unit_id' => ''];
        $this->web($adm, 'POST', '/sekolah/poin/jenis', $tipe);
        $rokok = ViolationType::forSchool($x->id)->where('name', 'Merokok W6')->first();
        $this->web($adm, 'POST', '/sekolah/poin/jenis', $tipe);
        $errDobel = (string) $this->flash('error');
        $this->web($adm, 'PUT', '/sekolah/poin/jenis/' . $rokok?->id, ['points' => 35, 'is_active' => 0]);
        $mati = $rokok?->fresh();
        $this->web($adm, 'POST', '/sekolah/poin/siswa/' . $s1->id, ['violation_type_id' => $rokok?->id, 'date' => '2026-12-21']);
        $errMati = (string) $this->flash('error');
        $this->web($adm, 'PUT', '/sekolah/poin/jenis/' . $rokok?->id, ['points' => 30, 'is_active' => 1]);
        $this->cek($rokok && $rokok->points === 30 && $rokok->auto_source === null && $rokok->code === null && $errDobel !== '' && ViolationType::forSchool($x->id)->where('name', 'Merokok W6')->count() === 1
            && $mati && ! $mati->is_active && $mati->points === 35 && str_contains($errMati, 'tidak aktif') && $rokok->fresh()->is_active && $rokok->fresh()->points === 30,
            '3.2 Tambah jenis "Merokok" 30 poin; nama dobel ditolak; dinonaktifkan (tidak bisa dicatat) lalu diaktifkan lagi', "{$errDobel} | {$errMati}");

        $this->web($adm, 'POST', '/sekolah/poin/siswa/' . $s1->id, ['violation_type_id' => $rokok?->id, 'date' => '2026-12-21', 'notes' => 'Di kantin']);
        $okCatat = (string) $this->flash('success');
        $poin = StudentPoint::forSchool($x->id)->where('student_id', $s1->id)->where('violation_type_id', $rokok?->id)->first();
        $alp = ViolationType::forSchool($x->id)->where('auto_source', 'alpa')->first();
        $this->web($adm, 'POST', '/sekolah/poin/siswa/' . $s1->id, ['violation_type_id' => $alp?->id, 'date' => '2026-12-21']);
        $errOto = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/poin/siswa/' . $s1->id, ['violation_type_id' => $rokok?->id, 'date' => '2026-12-25']);
        $errDepan = (string) $this->flash('error');
        $hit = PointThresholdHit::forSchool($x->id)->where('student_id', $s1->id)->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/poin');
        $this->cek($poin && $poin->source === 'manual' && (int) $poin->recorded_by === $adm->id && $poin->notes === 'Di kantin' && str_contains($okCatat, 'dicatat')
            && str_contains($errOto, 'dicatat otomatis') && str_contains($errDepan, 'masa depan') && StudentPoint::forSchool($x->id)->count() === 1
            && $hit && $hit->total_points === 30 && $hit->threshold?->points === 25 && $k1 === 200 && str_contains($h1, 'Teguran wali kelas') && str_contains($h1, 'Andi Tertib W6'),
            '3.3 Catat poin manual (30) -> ambang 25 tercapai & tampil di peringatan; jenis otomatis & tanggal depan ditolak', "{$okCatat} | {$errOto} | {$errDepan}");

        $this->web($adm, 'POST', '/sekolah/poin/peringatan/' . $hit?->id . '/tangani', ['notes' => '']);
        $belum = $hit?->fresh()->handled_at === null && $this->flash('errors') !== null;
        $this->web($adm, 'POST', '/sekolah/poin/peringatan/' . $hit?->id . '/tangani', ['notes' => 'Dibina wali kelas W6']);
        $h = $hit?->fresh();
        [, $h1] = $this->web($adm, 'GET', '/sekolah/poin');
        $this->cek($belum && $h && $h->handled_at !== null && (int) $h->handled_by === $adm->id && $h->handled_notes === 'Dibina wali kelas W6' && str_contains($h1, 'Tidak ada peringatan'),
            '3.4 Tindak lanjut peringatan: catatan wajib; setelah ditangani hilang dari daftar "belum"');

        $this->web($adm, 'POST', '/sekolah/poin/' . $poin?->id . '/batal', ['reason' => 'Salah catat W6']);
        $tot = app(PointService::class)->total($s1->fresh(), '2026-12-21');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/poin/siswa/' . $s1->id);
        [$kY] = $this->web($adm, 'GET', '/sekolah/poin/siswa/' . $sY->id);
        $this->cek($poin?->fresh()->voided_at !== null && $poin->fresh()->void_reason === 'Salah catat W6' && $tot['total'] === 0 && PointThresholdHit::whereKey($hit->id)->exists()
            && $k1 === 200 && str_contains($h1, 'Dibatalkan: Salah catat W6') && str_contains($h1, 'Catat poin') && $kY === 404,
            '3.5 Batalkan poin dengan alasan: total kembali 0 (peringatan yang sudah ditangani tetap tercatat); poin siswa sekolah lain 404', "{$k1}/{$kY}");

        SchoolContext::run($x->id, function () use ($unitX, $s2, $k7a) {
            $a = new StudentAttendance();
            $a->forceFill(['school_unit_id' => $unitX->id, 'student_id' => $s2->id, 'school_class_id' => $k7a->id, 'date' => '2026-12-18',
                'status' => 'alpa', 'late_minutes' => 0, 'source' => 'manual'])->save();
        });
        $this->web($adm, 'POST', '/sekolah/poin/sinkron', ['from' => '2026-12-01', 'to' => '2026-12-21']);
        $okSinkron = (string) $this->flash('success');
        $this->web($adm, 'POST', '/sekolah/poin/sinkron', ['from' => '2026-08-01', 'to' => '2026-12-21']);
        $errPanjang = (string) $this->flash('error');
        $tot2 = app(PointService::class)->total($s2->fresh(), '2026-12-21');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/poin?kelas=' . $k7a->id);
        $res = $this->webRaw($adm, 'GET', '/sekolah/poin/unduh?kelas=' . $k7a->id);
        $isi = $this->isiUnduhan($res);
        [$kY] = $this->web($adm, 'GET', '/sekolah/poin?kelas=' . $kelasY->id);
        $this->cek(str_contains($okSinkron, '1 dibuat') && str_contains($errPanjang, '92 hari') && $tot2['total'] === 10
            && StudentPoint::forSchool($x->id)->where('student_id', $s2->id)->where('source', 'otomatis')->count() === 1
            && $k1 === 200 && str_contains($h1, 'Bunga Izin W6') && str_contains($h1, 'Andi Tertib W6') && $res->getStatusCode() === 200 && str_contains($isi, 'Bunga Izin W6')
            && str_contains($isi, 'Ambang tercapai') && ! str_contains($isi, 'Citra Kelas B') && $kY === 404,
            '3.6 Sinkron poin otomatis (alpa 18 Des = 10 poin), rentang > 92 hari ditolak; rekap kelas + Excel; kelas sekolah lain 404', "{$okSinkron} | {$errPanjang} | {$k1}/{$kY}");

        $this->web($adm, 'POST', '/sekolah/poin/ambang', ['points' => 200, 'name' => 'Dikembalikan ke orang tua W6', 'action' => '', 'notify_guardian' => 1]);
        $a200 = PointThreshold::forSchool($x->id)->where('points', 200)->first();
        $this->web($adm, 'POST', '/sekolah/poin/ambang', ['points' => 200, 'name' => 'Dobel W6']);
        $errAmbang = (string) $this->flash('error');
        $this->web($adm, 'DELETE', '/sekolah/poin/ambang/' . $a200?->id);
        $this->web($adm, 'DELETE', '/sekolah/poin/ambang/' . $hit?->threshold_id);
        $errHapus = (string) $this->flash('error');
        $this->cek($a200 && $a200->notify_guardian && $errAmbang !== '' && PointThreshold::forSchool($x->id)->where('points', 200)->doesntExist()
            && str_contains($errHapus, 'sudah pernah tercapai') && PointThreshold::whereKey($hit->threshold_id)->exists() && PointThreshold::forSchool($x->id)->count() === 4,
            '3.7 Ambang 200 ditambah & dihapus; poin dobel ditolak; ambang yang pernah tercapai tidak bisa dihapus', "{$errAmbang} | {$errHapus}");

        // ---------- 4. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 4. Akses & menu --</comment>');
        $izinBaru = $izinSvc->submitStudentLeave($staf, $s3, 'izin', '2026-12-22', '2026-12-22', 'Menunggu W6');
        [$k1, $h1] = $this->web($kepsek, 'GET', '/sekolah/izin');
        [$k2] = $this->web($kepsek, 'POST', '/sekolah/izin/siswa/' . $izinBaru->id . '/putuskan', ['approve' => 1]);
        [$k3, $h3] = $this->web($kepsek, 'GET', '/sekolah/poin/jenis');
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/poin/siswa/' . $s1->id, ['violation_type_id' => $rokok?->id]);
        [$k5, $h5] = $this->web($kepsek, 'GET', '/sekolah/pengumuman');
        [$k6] = $this->web($kepsek, 'GET', '/sekolah/pengumuman/tambah');
        [$k7, , $l7] = $this->web($guru, 'GET', '/sekolah/izin');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k8] = $this->web($adm, 'GET', '/sekolah/poin');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $audit = DB::table('school_audit_logs')->where('auditable_type', $p1->getMorphClass())->where('auditable_id', $p1->id)->first();
        $this->cek($k1 === 200 && str_contains($h1, 'Menunggu W6') && ! str_contains($h1, '>Setujui<') && $k2 === 403 && $izinBaru->fresh()->status === 'menunggu'
            && $k3 === 200 && ! str_contains($h3, 'Tambah jenis') && $k4 === 403 && $k5 === 200 && ! str_contains($h5, 'Buat pengumuman') && $k6 === 403
            && $k7 === 302 && str_ends_with(rtrim($l7, '/'), '/sekolah') && $k8 === 402 && ! array_diff(['Izin', 'Pengumuman', 'Poin'], $label) && $audit && $audit->source === 'web',
            '4.1 Kepsek hanya melihat (setujui / catat poin / buat pengumuman 403); guru dialihkan; langganan habis 402; menu Kesiswaan; audit "web"',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}/{$k7}/{$k8}");
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w6uji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'siswa_w6uji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w6-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W6',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w6-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w6'),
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
