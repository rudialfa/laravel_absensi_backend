<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\ActivityAttendance;
use App\Models\School\ActivityMember;
use App\Models\School\ActivitySchedule;
use App\Models\School\DormMovement;
use App\Models\School\DormResident;
use App\Models\School\DormRoom;
use App\Models\School\Dormitory;
use App\Models\School\SchoolActivity;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolUnit;
use App\Models\School\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\BoardingService;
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
 * Tahap W7b: uji web sekolah kegiatan (tambah / ubah, jadwal, anggota lewat NIS & kelas, cakupan kelas, alat RFID kegiatan, kehadiran per sesi, rekap)
 * dan asrama (asrama & kamar, penghuni: tempatkan / pindah / keluar, keluar-masuk manual dengan & tanpa izin, santri di luar, rekap),
 * akses kepala sekolah / guru, pemisahan data antar sekolah.
 *
 *   php artisan company:test-w7b        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW7b extends Command
{
    protected $signature = 'company:test-w7b';

    protected $description = 'Tahap W7b: uji web sekolah kegiatan & asrama (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'school_classes',
        'students', 'student_class_histories', 'school_devices', 'school_activities', 'activity_schedules', 'activity_members', 'activity_classes',
        'activity_devices', 'activity_attendances', 'dormitories', 'dorm_rooms', 'dorm_residents', 'dorm_movements', 'boarding_leaves',
        'school_push_outbox', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W7b: web sekolah kegiatan & asrama ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.activities.index', 'school.web.activities.store', 'school.web.activities.recap', 'school.web.activities.recap.export',
            'school.web.activities.schedules.destroy', 'school.web.activities.show', 'school.web.activities.update', 'school.web.activities.schedules.store',
            'school.web.activities.members.store', 'school.web.activities.members.destroy', 'school.web.activities.classes.store', 'school.web.activities.classes.destroy',
            'school.web.activities.devices.store', 'school.web.activities.devices.destroy', 'school.web.activities.attendance', 'school.web.activities.attendance.save',
            'school.web.boarding.index', 'school.web.boarding.store', 'school.web.boarding.outside', 'school.web.boarding.movements.store', 'school.web.boarding.recap',
            'school.web.boarding.recap.export', 'school.web.boarding.rooms.update', 'school.web.boarding.residents.release', 'school.web.boarding.show',
            'school.web.boarding.update', 'school.web.boarding.rooms.store', 'school.web.boarding.residents.store'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W7b terdaftar (kegiatan, asrama)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.activities.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman kegiatan memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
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
            'name' => 'UJI W7b Sekolah', 'slug' => 'uji-w7b-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W7b', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W7b SMP Asrama', 'school');
        $y = $this->lembaga('UJI W7b SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Asrama W7b');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Asrama W7b');
        $guru = $this->buatUser($x->id, 'guru', 'Kak Pembina Pramuka W7b');
        $musyrif = $this->buatUser($x->id, 'musyrif', 'Ustadz Musyrif W7b');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        [$k7a, $k7b, $s1, $s2, $s3] = SchoolContext::run($x->id, function () use ($unitX) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $kelas = [];
            foreach (['7A', '7B'] as $nama) {
                $k = new SchoolClass();
                $k->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => $nama, 'grade_level' => 7, 'is_active' => true])->save();
                $kelas[] = $k;
            }
            $siswa = [];
            foreach ([['W7B-001', 'Andi Santri W7b', 'L', $kelas[0]], ['W7B-002', 'Budi Santri W7b', 'L', $kelas[0]], ['W7B-003', 'Citra Santriwati W7b', 'P', $kelas[1]]] as [$nis, $nama, $jk, $k]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nama, 'gender' => $jk, 'status' => 'aktif'])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-07-01'));
                $siswa[] = $s->fresh();
            }

            return [$kelas[0], $kelas[1], $siswa[0], $siswa[1], $siswa[2]];
        });
        [$sY, $kegY, $asramaY] = SchoolContext::run($y->id, function () use ($y) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'W7BY-001', 'name' => 'Santri Sekolah Lain W7b', 'gender' => 'L', 'status' => 'aktif'])->save();
            $k = new SchoolActivity();
            $k->forceFill(['name' => 'Kegiatan Sekolah Lain W7b', 'category' => 'ekskul', 'participant_scope' => 'anggota', 'is_active' => true])->save();
            $d = new Dormitory();
            $d->forceFill(['name' => 'Asrama Sekolah Lain W7b', 'is_active' => true])->save();

            return [$s, $k, $d];
        });

        // ---------- 1. Kegiatan ----------
        $this->line('<comment>-- 1. Kegiatan --</comment>');
        $isi = ['name' => 'Pramuka W7b', 'category' => 'ekskul', 'participant_scope' => 'anggota', 'supervisor_user_id' => $guru->id, 'school_unit_id' => '',
            'open_before_minutes' => 15, 'late_after_minutes' => 10, 'is_mandatory' => 1, 'skip_holidays' => 1];
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/kegiatan', $isi);
        $pramuka = SchoolActivity::forSchool($x->id)->where('name', 'Pramuka W7b')->first();
        $this->web($adm, 'POST', '/sekolah/kegiatan', $isi);
        $errDobel = (string) $this->flash('error');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kegiatan');
        [$kY1] = $this->web($adm, 'GET', '/sekolah/kegiatan/' . $kegY->id);
        [$kY2] = $this->web($adm, 'PUT', '/sekolah/kegiatan/' . $kegY->id, ['name' => 'Dibajak', 'category' => 'ekskul']);
        $this->cek($pramuka && $pramuka->is_mandatory && $pramuka->skip_holidays && (int) $pramuka->supervisor_user_id === $guru->id && str_ends_with($l1, '/sekolah/kegiatan/' . $pramuka->id)
            && str_contains($errDobel, 'sudah ada') && SchoolActivity::forSchool($x->id)->count() === 1 && $k1 === 200 && str_contains($h1, 'Pramuka W7b') && str_contains($h1, 'wajib')
            && ! str_contains($h1, 'Sekolah Lain') && $kY1 === 404 && $kY2 === 404 && $kegY->fresh()->name === 'Kegiatan Sekolah Lain W7b',
            '1.1 Tambah kegiatan wajib (pembina, menit buka/telat); nama dobel ditolak; kegiatan sekolah lain 404', "{$errDobel} | {$k1}/{$kY1}/{$kY2}");

        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/jadwal', ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00']);
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/jadwal', ['day_of_week' => '', 'start_time' => '15:00', 'end_time' => '14:00']);
        $errJam = (string) $this->flash('error');
        $jadwal = ActivitySchedule::forSchool($x->id)->where('school_activity_id', $pramuka?->id)->get();
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/anggota', ['nis_list' => 'W7B-001, W7B-002']);
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/anggota', ['nis_list' => 'W7B-001 W7BY-001']);
        $errNis = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/anggota', ['nis_list' => '', 'class_id' => $k7b->id]);
        $tiga = ActivityMember::forSchool($x->id)->where('school_activity_id', $pramuka?->id)->whereNull('left_at')->count();
        $this->web($adm, 'DELETE', '/sekolah/kegiatan/' . $pramuka?->id . '/anggota/' . $s3->id);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kegiatan/' . $pramuka?->id);
        $this->cek($jadwal->count() === 1 && $jadwal->first()->day_of_week === 1 && str_contains($errJam, 'sesudah jam mulai') && str_contains($errNis, 'NIS tidak ditemukan di sekolah ini: W7BY-001')
            && $tiga === 3 && ActivityMember::forSchool($x->id)->where('student_id', $s3->id)->whereNotNull('left_at')->exists()
            && $k1 === 200 && str_contains($h1, 'Andi Santri W7b') && str_contains($h1, 'Budi Santri W7b') && str_contains($h1, 'Anggota (2)'),
            '1.2 Jadwal Senin 09:00-10:00 (jam terbalik ditolak); anggota lewat NIS & satu kelas (NIS sekolah lain ditolak); anggota dikeluarkan', "{$errJam} | {$errNis}");

        $this->web($adm, 'POST', '/sekolah/kegiatan', ['name' => 'Upacara W7b', 'category' => 'upacara', 'participant_scope' => 'kelas']);
        $upacara = SchoolActivity::forSchool($x->id)->where('name', 'Upacara W7b')->first();
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $upacara?->id . '/kelas', ['class_id' => $k7a->id]);
        $nKelas = DB::table('activity_classes')->where('school_activity_id', $upacara?->id)->count();
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $upacara?->id . '/anggota', ['nis_list' => 'W7B-003']);
        $errCakupan = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/kelas', ['class_id' => $k7a->id]);
        $errKelas = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/alat', ['name' => 'Alat Pramuka W7b', 'mode' => 'kegiatan', 'location' => 'Lapangan', 'school_unit_id' => $unitX->id]);
        $this->web($adm, 'POST', '/sekolah/alat', ['name' => 'Gerbang W7b', 'mode' => 'gerbang', 'location' => 'Depan', 'school_unit_id' => $unitX->id]);
        $alatK = SchoolDevice::forSchool($x->id)->where('name', 'Alat Pramuka W7b')->first();
        $alatG = SchoolDevice::forSchool($x->id)->where('name', 'Gerbang W7b')->first();
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/alat', ['device_id' => $alatK?->id]);
        $nAlat = DB::table('activity_devices')->where('school_activity_id', $pramuka?->id)->count();
        $this->web($adm, 'POST', '/sekolah/kegiatan/' . $pramuka?->id . '/alat', ['device_id' => $alatG?->id]);
        $errAlat = (string) $this->flash('error');
        $this->web($adm, 'DELETE', '/sekolah/kegiatan/' . $pramuka?->id . '/alat/' . $alatK?->id);
        $this->web($adm, 'DELETE', '/sekolah/kegiatan/' . $upacara?->id . '/kelas/' . $k7a->id);
        $this->cek($upacara && $nKelas === 1 && str_contains($errCakupan, 'tidak memakai daftar anggota') && str_contains($errKelas, 'cakupan peserta')
            && $alatK && $nAlat === 1 && str_contains($errAlat, 'mode kegiatan') && ! DB::table('activity_devices')->where('school_activity_id', $pramuka?->id)->exists()
            && ! DB::table('activity_classes')->where('school_activity_id', $upacara?->id)->exists(),
            '1.3 Kegiatan cakupan kelas (hubungkan / lepas kelas; tidak bisa diberi anggota); alat mode kegiatan dihubungkan & dilepas (alat gerbang ditolak)',
            "{$errCakupan} | {$errKelas} | {$errAlat}");

        $url = '/sekolah/kegiatan/' . $pramuka?->id . '/kehadiran';
        [$k1, $h1] = $this->web($adm, 'GET', $url . '?tanggal=2026-12-21');
        [$k2, $h2] = $this->web($adm, 'GET', $url . '?tanggal=2026-12-15');
        $this->web($adm, 'PUT', $url, ['tanggal' => '2026-12-21', 'jadwal' => $jadwal->first()?->id,
            'status' => [$s1->id => 'hadir', $s2->id => 'izin', $s3->id => 'hadir'], 'catatan' => [$s2->id => 'Sakit perut']]);
        $ok1 = (string) $this->flash('success');
        $this->web($adm, 'PUT', $url, ['tanggal' => '2026-12-21', 'jadwal' => $jadwal->first()?->id, 'status' => [$s1->id => 'hadir', $s2->id => 'izin'], 'catatan' => [$s2->id => 'Sakit perut']]);
        $ok2 = (string) $this->flash('success');
        $this->web($adm, 'PUT', $url, ['tanggal' => '2026-12-28', 'jadwal' => $jadwal->first()?->id, 'status' => [$s1->id => 'hadir']]);
        $errDepan = (string) $this->flash('error');
        $hadir = ActivityAttendance::forSchool($x->id)->where('school_activity_id', $pramuka?->id)->get()->keyBy('student_id');
        [$k3, $h3] = $this->web($adm, 'GET', '/sekolah/kegiatan/rekap?dari=2026-12-01&sampai=2026-12-21');
        $res = $this->webRaw($adm, 'GET', '/sekolah/kegiatan/rekap/unduh?dari=2026-12-01&sampai=2026-12-21&kegiatan=' . $pramuka?->id);
        $isiX = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Santri W7b') && str_contains($h1, 'belum 2') && $k2 === 200 && str_contains($h2, 'Tidak ada jadwal')
            && str_contains($ok1, '2 kehadiran') && str_contains($ok2, 'Tidak ada perubahan') && str_contains($errDepan, 'akan datang')
            && $hadir->count() === 2 && $hadir->get($s1->id)?->status === 'hadir' && $hadir->get($s2->id)?->status === 'izin' && $hadir->get($s2->id)?->notes === 'Sakit perut'
            && $hadir->get($s1->id)?->source === 'manual' && (int) $hadir->get($s1->id)?->recorded_by === $adm->id && ! $hadir->has($s3->id)
            && $k3 === 200 && str_contains($h3, 'Pramuka W7b') && str_contains($h3, 'Budi Santri W7b') && $res->getStatusCode() === 200 && str_contains($isiX, 'Andi Santri W7b'),
            '1.4 Kehadiran sesi: isi hadir & izin + catatan (bukan peserta diabaikan, tanpa perubahan tidak disimpan ulang, tanggal depan ditolak); rekap + Excel',
            "{$ok1} | {$ok2} | {$errDepan}");

        $this->web($adm, 'PUT', '/sekolah/kegiatan/' . $pramuka?->id, ['name' => 'Pramuka Inti W7b', 'category' => 'ekskul', 'participant_scope' => 'anggota',
            'supervisor_user_id' => '', 'school_unit_id' => '', 'open_before_minutes' => 20, 'late_after_minutes' => 5, 'is_mandatory' => 0, 'skip_holidays' => 1]);
        $p = $pramuka?->fresh();
        $this->cek($p && $p->name === 'Pramuka Inti W7b' && ! $p->is_active && ! $p->is_mandatory && $p->supervisor_user_id === null && $p->open_before_minutes === 20,
            '1.5 Ubah kegiatan: nama, pembina dikosongkan, tidak wajib, dinonaktifkan', (string) $this->flash('error'));

        // ---------- 2. Asrama ----------
        $this->newLine();
        $this->line('<comment>-- 2. Asrama --</comment>');
        $asr = ['name' => 'Asrama Putra W7b', 'gender' => 'L', 'supervisor_user_id' => $musyrif->id, 'curfew_time' => '21:00', 'school_unit_id' => ''];
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/asrama', $asr);
        $putra = Dormitory::forSchool($x->id)->where('name', 'Asrama Putra W7b')->first();
        $this->web($adm, 'POST', '/sekolah/asrama', $asr);
        $errDobel = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/asrama/' . $putra?->id . '/kamar', ['name' => 'A1', 'capacity' => 1]);
        $this->web($adm, 'POST', '/sekolah/asrama/' . $putra?->id . '/kamar', ['name' => 'A2', 'capacity' => '']);
        $this->web($adm, 'POST', '/sekolah/asrama/' . $putra?->id . '/kamar', ['name' => 'A1']);
        $errKamar = (string) $this->flash('error');
        $a1 = DormRoom::forSchool($x->id)->where('dormitory_id', $putra?->id)->where('name', 'A1')->first();
        $a2 = DormRoom::forSchool($x->id)->where('dormitory_id', $putra?->id)->where('name', 'A2')->first();
        [$kY] = $this->web($adm, 'GET', '/sekolah/asrama/' . $asramaY->id);
        $this->cek($putra && $putra->gender === 'L' && substr((string) $putra->curfew_time, 0, 5) === '21:00' && (int) $putra->supervisor_user_id === $musyrif->id
            && str_ends_with($l1, '/sekolah/asrama/' . $putra->id) && str_contains($errDobel, 'sudah ada') && $a1 && $a1->capacity === 1 && $a2 && $a2->capacity === null
            && str_contains($errKamar, 'sudah ada') && $kY === 404,
            '2.1 Tambah asrama putra (musyrif, jam malam 21:00); nama dobel ditolak; kamar A1 (kapasitas 1) & A2 (bebas), kamar dobel ditolak; asrama sekolah lain 404',
            "{$errDobel} | {$errKamar} | {$kY}");

        $urlP = '/sekolah/asrama/' . $putra?->id . '/penghuni';
        $this->web($adm, 'POST', $urlP, ['nis' => 'W7B-001', 'room_id' => $a1?->id, 'date' => '2026-12-01']);
        $this->web($adm, 'POST', $urlP, ['nis' => 'W7B-002', 'room_id' => $a1?->id, 'date' => '2026-12-01']);
        $errPenuh = (string) $this->flash('error');
        $this->web($adm, 'POST', $urlP, ['nis' => 'W7B-002', 'room_id' => $a2?->id, 'date' => '2026-12-01']);
        $this->web($adm, 'POST', $urlP, ['nis' => 'W7B-003', 'room_id' => $a2?->id]);
        $errPutri = (string) $this->flash('error');
        $this->web($adm, 'POST', $urlP, ['nis' => 'W7BY-001', 'room_id' => '']);
        $errLain = (string) $this->flash('error');
        $this->web($adm, 'POST', $urlP, ['student_id' => $s1->id, 'room_id' => $a2?->id, 'date' => '2026-12-10']);
        $this->web($adm, 'PUT', '/sekolah/asrama/kamar/' . $a2?->id, ['name' => 'A2', 'capacity' => 1, 'is_active' => 1]);
        $errKap = (string) $this->flash('error');
        $this->web($adm, 'PUT', '/sekolah/asrama/' . $putra?->id, ['name' => 'Asrama Putra W7b', 'gender' => 'L', 'curfew_time' => '21:00', 'supervisor_user_id' => $musyrif->id, 'is_active' => 0]);
        $errNonaktif = (string) $this->flash('error');
        $r1 = DormResident::forSchool($x->id)->where('student_id', $s1->id)->orderBy('id')->get();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/asrama/' . $putra?->id);
        $this->cek($r1->count() === 2 && $r1->first()->end_date?->toDateString() === '2026-12-10' && (int) $r1->last()->dorm_room_id === $a2?->id && $r1->last()->end_date === null
            && $s1->fresh()->is_boarding && str_contains($errPenuh, 'sudah penuh') && str_contains($errPutri, 'khusus putra') && str_contains($errLain, 'tidak ditemukan')
            && str_contains($errKap, 'Kapasitas tidak boleh') && str_contains($errNonaktif, 'masih berpenghuni') && $putra->fresh()->is_active
            && $k1 === 200 && str_contains($h1, 'Budi Santri W7b') && str_contains($h1, '2 penghuni'),
            '2.2 Tempatkan lewat NIS (kamar penuh, santri putri di asrama putra, NIS sekolah lain ditolak); pindah kamar (masa lama ditutup); kapasitas < penghuni & nonaktif berpenghuni ditolak',
            "{$errPenuh} | {$errPutri} | {$errLain} | {$errKap} | {$errNonaktif}");

        $this->web($adm, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-001', 'arah' => 'keluar', 'jam' => '2026-12-21T08:00', 'catatan' => 'Lupa kartu']);
        $errTanpa = (string) $this->flash('error');
        $izin = app(BoardingService::class)->submit($adm, $s2->fresh(), 'keluar', '2026-12-21 09:30', '2026-12-21 12:00', 'Periksa gigi W7b');
        $this->web($adm, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-002', 'arah' => 'keluar', 'jam' => '2026-12-21T09:45']);
        $okIzin = (string) $this->flash('success');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/asrama/di-luar');
        $this->web($adm, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-001', 'arah' => 'masuk', 'jam' => '2026-12-21T09:00']);
        $okMasuk = (string) $this->flash('success');
        $this->web($adm, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-001', 'arah' => 'masuk', 'jam' => '']);
        $errDobelMasuk = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-002', 'arah' => 'masuk', 'jam' => '2026-12-21T11:30']);
        $errDepan = (string) $this->flash('error');
        $g1 = DormMovement::forSchool($x->id)->where('student_id', $s1->id)->orderBy('moved_at')->get();
        $this->cek(str_contains($errTanpa, 'TANPA IZIN') && $g1->count() === 2 && $g1->first()->flag === 'tanpa_izin' && $g1->first()->source === 'manual' && (int) $g1->first()->recorded_by === $adm->id
            && $g1->first()->notes === 'Lupa kartu' && $izin->status === 'disetujui' && str_contains($okIzin, 'Keluar asrama (izin keluar') && $izin->fresh()->status === 'keluar'
            && $k1 === 200 && str_contains($h1, 'Andi Santri W7b') && str_contains($h1, 'tanpa izin') && str_contains($h1, 'Budi Santri W7b')
            && str_contains($okMasuk, 'Kembali ke asrama') && str_contains($errDobelMasuk, 'sudah tercatat di dalam') && str_contains($errDepan, 'lebih maju'),
            '2.3 Catat keluar/masuk manual: keluar tanpa izin ditandai; keluar dengan izin disetujui memakai izinnya; daftar "di luar"; masuk dobel & jam depan ditolak',
            "{$errTanpa} | {$okIzin} | {$okMasuk} | {$errDobelMasuk} | {$errDepan}");

        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/asrama/rekap?dari=2026-12-01&sampai=2026-12-21');
        $res = $this->webRaw($adm, 'GET', '/sekolah/asrama/rekap/unduh?dari=2026-12-01&sampai=2026-12-21&asrama=' . $putra?->id);
        $isiX = $this->isiUnduhan($res);
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/asrama');
        $this->web($adm, 'POST', '/sekolah/asrama/penghuni/' . $s1->id . '/keluar', ['date' => '2026-12-21']);
        [$k3] = $this->web($adm, 'POST', '/sekolah/asrama/penghuni/' . $s1->id . '/keluar');
        $this->cek($k1 === 200 && str_contains($h1, 'Asrama Putra W7b') && str_contains($h1, 'Andi Santri W7b') && $res->getStatusCode() === 200 && str_contains($isiX, 'Budi Santri W7b')
            && $k2 === 200 && str_contains($h2, 'Asrama Putra W7b') && ! str_contains($h2, 'Sekolah Lain') && str_contains($h2, 'Sedang di luar asrama')
            && ! DormResident::forSchool($x->id)->where('student_id', $s1->id)->whereNull('end_date')->exists() && ! $s1->fresh()->is_boarding && $k3 === 404,
            '2.4 Rekap asrama + Excel; daftar asrama (penghuni, di luar); santri keluar asrama (status mukim dicabut)', "{$k1}/{$k2}/{$k3}");

        // ---------- 3. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 3. Akses & menu --</comment>');
        [$k1, $h1] = $this->web($kepsek, 'GET', '/sekolah/kegiatan');
        [$k2] = $this->web($kepsek, 'POST', '/sekolah/kegiatan', ['name' => 'Kegiatan Kepsek W7b', 'category' => 'ekskul']);
        [$k3, $h3] = $this->web($kepsek, 'GET', '/sekolah/asrama/' . $putra?->id);
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/asrama/gerak', ['nis' => 'W7B-002', 'arah' => 'masuk']);
        [$k5, $h5] = $this->web($kepsek, 'GET', '/sekolah/kegiatan/' . $pramuka?->id . '/kehadiran?tanggal=2026-12-21');
        [$k6, , $l6] = $this->web($guru, 'GET', '/sekolah/asrama');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k7] = $this->web($adm, 'GET', '/sekolah/kegiatan');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $audit = DB::table('school_audit_logs')->where('auditable_type', (new DormResident())->getMorphClass())
            ->whereIn('auditable_id', DormResident::forSchool($x->id)->pluck('id'))->where('source', 'web')->exists();
        $this->cek($k1 === 200 && ! str_contains($h1, 'Tambah kegiatan') && $k2 === 403 && $k3 === 200 && ! str_contains($h3, 'Tempatkan') && $k4 === 403
            && $k5 === 200 && ! str_contains($h5, 'Simpan kehadiran') && str_contains($h5, 'Andi Santri W7b')
            && $k6 === 302 && str_ends_with(rtrim($l6, '/'), '/sekolah') && $k7 === 402 && ! array_diff(['Kegiatan', 'Asrama'], $label) && $audit,
            '3.1 Kepsek hanya melihat (tambah kegiatan / catat keluar-masuk 403); guru dialihkan; langganan habis 402; menu Kegiatan & Asrama; audit "web"',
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
        $f = tempnam(sys_get_temp_dir(), 'w7buji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'kegiatan_w7buji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w7b-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W7b',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w7b-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w7b'),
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
