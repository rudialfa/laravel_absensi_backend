<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolDevice;
use App\Models\School\SchoolHoliday;
use App\Models\School\SchoolHourRule;
use App\Models\School\SchoolShift;
use App\Models\School\SchoolUnit;
use App\Models\School\StaffAttendance;
use App\Models\School\Student;
use App\Models\School\StudentAttendance;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\DeviceService;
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
 * Tahap W5: uji web sekolah absensi - jam sekolah (unit, aturan jam khusus, shift, hari libur, cek jam berlaku), absensi siswa harian
 * (isi / koreksi, per siswa per bulan, rekap + Excel), absensi guru & staf (harian, rekap + Excel), alat RFID (daftar, kunci sekali tampil,
 * kunci baru, ubah), dashboard sekolah, akses kepala sekolah / guru, pemisahan data antar sekolah.
 *
 *   php artisan company:test-w5        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW5 extends Command
{
    protected $signature = 'company:test-w5';

    protected $description = 'Tahap W5: uji web sekolah absensi siswa & guru, jam sekolah, hari libur, alat RFID, dashboard (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'school_classes',
        'students', 'student_class_histories', 'student_attendances', 'staff_attendances', 'school_hour_rules', 'school_holidays', 'school_shifts',
        'school_devices', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W5: web sekolah absensi siswa & guru, jam sekolah, alat RFID, dashboard ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.attendance.index', 'school.web.attendance.save', 'school.web.attendance.recap', 'school.web.attendance.export', 'school.web.attendance.student',
            'school.web.staff-attendance.index', 'school.web.staff-attendance.save', 'school.web.staff-attendance.recap', 'school.web.staff-attendance.export',
            'school.web.settings.index', 'school.web.settings.unit.update', 'school.web.settings.rules.store', 'school.web.settings.rules.toggle',
            'school.web.settings.rules.destroy', 'school.web.settings.shifts.store', 'school.web.settings.shifts.destroy', 'school.web.settings.holidays.store',
            'school.web.settings.holidays.destroy', 'school.web.devices.index', 'school.web.devices.store', 'school.web.devices.show', 'school.web.devices.update',
            'school.web.devices.rotate'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W5 terdaftar (absensi siswa & guru, jam sekolah & libur, alat RFID)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.attendance.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman absensi memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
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
            'name' => 'UJI W5 Sekolah', 'slug' => 'uji-w5-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W5', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W5 SMP Absen', 'school');
        $y = $this->lembaga('UJI W5 SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Absen W5');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek Absen W5');
        $guru = $this->buatUser($x->id, 'guru', 'Pak Guru Hadir W5');
        $guruY = $this->buatUser($y->id, 'guru', 'Guru Sekolah Lain W5');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        [$k7a, $k7b, $s1, $s2, $s3] = SchoolContext::run($x->id, function () use ($unitX, $guru) {
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $a = new SchoolClass();
            $a->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'homeroom_user_id' => $guru->id, 'is_active' => true])->save();
            $b = new SchoolClass();
            $b->forceFill(['school_unit_id' => $unitX->id, 'academic_year_id' => $t->id, 'name' => '7B', 'grade_level' => 7, 'is_active' => true])->save();
            $siswa = [];
            foreach ([['W5-001', 'Andi Rajin W5', $a], ['W5-002', 'Bunga Sakit W5', $a], ['W5-003', 'Citra Kelas B W5', $b]] as [$nis, $nama, $k]) {
                $s = new Student();
                $s->forceFill(['school_unit_id' => $unitX->id, 'nis' => $nis, 'name' => $nama, 'gender' => 'L', 'status' => 'aktif'])->save();
                $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
                $siswa[] = $s->fresh();
            }
            $hadir = new StudentAttendance();
            $hadir->forceFill(['school_unit_id' => $unitX->id, 'student_id' => $siswa[0]->id, 'school_class_id' => $a->id, 'date' => '2026-12-21',
                'status' => 'hadir', 'late_minutes' => 0, 'source' => 'rfid', 'check_in_at' => Carbon::parse('2026-12-21 06:50', 'Asia/Jakarta')->setTimezone(config('app.timezone'))])->save();

            return [$a, $b, $siswa[0], $siswa[1], $siswa[2]];
        });
        [$sY, $alatY] = SchoolContext::run($y->id, function () use ($y) {
            $unit = SchoolUnit::forSchool($y->id)->first();
            $t = new AcademicYear();
            $t->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unit->id, 'academic_year_id' => $t->id, 'name' => '7A', 'grade_level' => 7, 'is_active' => true])->save();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'W5Y-001', 'name' => 'Siswa Sekolah Lain W5', 'gender' => 'P', 'status' => 'aktif'])->save();
            $s->assignToClass($k, 'masuk', Carbon::parse('2026-12-01'));
            [$alat] = app(DeviceService::class)->create(['name' => 'Alat Sekolah Lain W5', 'mode' => 'gerbang', 'school_unit_id' => $unit->id]);

            return [$s, $alat];
        });

        // ---------- 1. Jam sekolah & hari libur ----------
        $this->line('<comment>-- 1. Jam sekolah & hari libur --</comment>');
        $jam = ['name' => $unitX->name, 'jenjang' => 'smp', 'timezone' => 'Asia/Jakarta', 'hari_sekolah' => [1, 2, 3, 4, 5, 6],
            'gate_open_at' => '06:00', 'check_in_time' => '07:00', 'late_after' => '07:10', 'check_out_earliest' => '13:00', 'check_out_time' => '14:00',
            'auto_absent_at' => '09:00', 'staff_check_in_time' => '07:00', 'staff_late_after' => '07:15', 'staff_check_out_earliest' => '',
            'staff_check_out_time' => '15:00', 'staff_auto_absent_at' => '10:00', 'tap_cooldown_seconds' => 60, 'notify_guardian_check_in' => 1, 'notify_guardian_late' => 1];
        [$k0, $h0] = $this->web($adm, 'GET', '/sekolah/jam-sekolah');
        $this->web($adm, 'PUT', '/sekolah/jam-sekolah/unit/' . $unitX->id, $jam);
        $u = $unitX->fresh();
        $this->web($adm, 'PUT', '/sekolah/jam-sekolah/unit/' . $unitX->id, ['late_after' => '06:50'] + $jam);
        $errJam = (string) $this->flash('error');
        $this->web($adm, 'PUT', '/sekolah/jam-sekolah/unit/' . $unitX->id, ['hari_sekolah' => []] + $jam);
        $errHari = (string) $this->flash('error');
        [$k1] = $this->web($adm, 'PUT', '/sekolah/jam-sekolah/unit/' . SchoolUnit::forSchool($y->id)->value('id'), $jam);
        $this->cek($k0 === 200 && str_contains($h0, 'Cek jam yang berlaku') && $u->school_days === '1,2,3,4,5,6' && substr((string) $u->late_after, 0, 5) === '07:10'
            && $u->jenjang === 'smp' && (int) $u->tap_cooldown_seconds === 60 && $u->notify_guardian_check_in && ! $u->notify_guardian_absent
            && str_contains($errJam, 'Batas terlambat') && str_contains($errHari, 'minimal satu hari') && substr((string) $unitX->fresh()->late_after, 0, 5) === '07:10' && $k1 === 404,
            '1.1 Jam bawaan unit (siswa, pegawai, hari sekolah, notifikasi wali) disimpan; urutan jam salah & tanpa hari sekolah ditolak; unit sekolah lain 404',
            "{$k0}/{$k1} | {$errJam} | {$errHari}");

        $this->web($adm, 'POST', '/sekolah/jam-sekolah/aturan', ['school_unit_id' => $unitX->id, 'name' => 'Jumat pulang awal W5', 'applies_to' => 'siswa', 'target' => 'unit',
            'day_of_week' => 5, 'check_out_earliest' => '10:30', 'check_out_time' => '11:00', 'is_school_day' => '']);
        $aturan = SchoolHourRule::forSchool($x->id)->where('name', 'Jumat pulang awal W5')->first();
        [, $h1] = $this->web($adm, 'GET', '/sekolah/jam-sekolah?cek_tanggal=2026-12-25');
        [, $h2] = $this->web($adm, 'GET', '/sekolah/jam-sekolah?cek_tanggal=2026-12-22');
        $this->web($adm, 'POST', '/sekolah/jam-sekolah/aturan', ['school_unit_id' => $unitX->id, 'name' => 'Kelas tanpa kelas', 'applies_to' => 'siswa', 'target' => 'kelas', 'check_in_time' => '08:00']);
        $errKelas = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/jam-sekolah/aturan/' . $aturan?->id . '/aktif');
        $mati = $aturan?->fresh()->is_active === false;
        $this->web($adm, 'DELETE', '/sekolah/jam-sekolah/aturan/' . $aturan?->id);
        $this->cek($aturan && $aturan->day_of_week === 5 && str_contains($h1, '10:30 / 11:00') && str_contains($h2, '13:00 / 14:00') && str_contains($errKelas, 'Pilih kelas')
            && $mati && ! SchoolHourRule::forSchool($x->id)->whereKey($aturan->id)->exists(),
            '1.2 Aturan jam khusus Jumat (cek jam: Jumat pulang 11:00, Selasa 14:00); target kelas tanpa kelas ditolak; dimatikan; dihapus', $errKelas);

        $this->web($adm, 'POST', '/sekolah/jam-sekolah/libur', ['unit_halaman' => $unitX->id, 'name' => 'Libur Uji W5', 'start_date' => '2026-12-18', 'end_date' => '', 'school_unit_id' => '']);
        $libur = SchoolHoliday::forSchool($x->id)->where('name', 'Libur Uji W5')->first();
        [, $h1] = $this->web($adm, 'GET', '/sekolah/absensi?tanggal=2026-12-18&kelas=' . $k7a->id);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/jam-sekolah?tahun=2026');
        $this->web($adm, 'POST', '/sekolah/jam-sekolah/shift', ['school_unit_id' => $unitX->id, 'name' => 'Siang W5']);
        $shift = SchoolShift::forSchool($x->id)->where('name', 'Siang W5')->first();
        $this->web($adm, 'DELETE', '/sekolah/jam-sekolah/shift/' . $shift?->id);
        $this->web($adm, 'DELETE', '/sekolah/jam-sekolah/libur/' . $libur?->id);
        $this->cek($libur && $libur->end_date->toDateString() === '2026-12-18' && $libur->school_unit_id === null && str_contains($h1, 'badge-secondary">Libur')
            && ! str_contains($h1, 'Belum tercatat</span>') && str_contains($h2, 'Libur Uji W5') && $shift && ! SchoolShift::forSchool($x->id)->whereKey($shift->id)->exists()
            && ! SchoolHoliday::forSchool($x->id)->whereKey($libur->id)->exists(),
            '1.3 Hari libur (tanggal selesai = tanggal mulai): absensi hari itu tampil Libur; shift ditambah & dihapus; libur dihapus');

        // ---------- 2. Absensi siswa ----------
        $this->newLine();
        $this->line('<comment>-- 2. Absensi siswa --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/absensi');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/absensi?kelas=' . $k7a->id);
        [$k3] = $this->web($adm, 'GET', '/sekolah/absensi?kelas=' . SchoolClass::forSchool($y->id)->value('id'));
        $this->cek($k1 === 200 && str_contains($h1, '7A') && str_contains($h1, '7B') && ! str_contains($h1, 'Sekolah Lain') && $k2 === 200 && str_contains($h2, 'Andi Rajin W5')
            && str_contains($h2, '06:50') && str_contains($h2, 'Bunga Sakit W5') && str_contains($h2, 'Belum tercatat') && ! str_contains($h2, 'Citra Kelas B') && $k3 === 404,
            '2.1 Absensi hari ini: ringkasan per kelas; kelas 7A (jam tap 06:50, belum tercatat); kelas sekolah lain 404', "{$k1}/{$k2}/{$k3}");

        $this->web($adm, 'POST', '/sekolah/absensi', ['tanggal' => '2026-12-21', 'kelas' => $k7a->id,
            'status' => [$s1->id => 'hadir', $s2->id => 'sakit', $sY->id => 'alpa', $s3->id => 'alpa'], 'catatan' => [$s2->id => 'Demam']]);
        $ok = (string) $this->flash('success');
        $a1 = StudentAttendance::forSchool($x->id)->where('student_id', $s1->id)->where('date', '2026-12-21')->first();
        $a2 = StudentAttendance::forSchool($x->id)->where('student_id', $s2->id)->where('date', '2026-12-21')->first();
        $audit = $a2 ? DB::table('school_audit_logs')->where('auditable_type', $a2->getMorphClass())->where('auditable_id', $a2->id)->first() : null;
        $this->cek(str_contains($ok, '1 absensi siswa disimpan') && $a1 && $a1->source === 'rfid' && $a1->recorded_by === null && $a2 && $a2->status === 'sakit'
            && $a2->notes === 'Demam' && $a2->source === 'manual' && (int) $a2->recorded_by === $adm->id && ! DB::table('student_attendances')->whereIn('student_id', [$sY->id, $s3->id])->exists()
            && $audit && $audit->source === 'web',
            '2.2 Simpan absensi kelas: hanya yang berubah (Bunga = sakit + catatan, tercatat admin, audit "web"); siswa kelas lain / sekolah lain diabaikan', $ok);

        $this->web($adm, 'POST', '/sekolah/absensi', ['tanggal' => '2026-12-21', 'kelas' => $k7a->id, 'status' => [$s1->id => 'izin'], 'catatan' => [$s1->id => 'Pulang awal, acara keluarga']]);
        $a1 = $a1->fresh();
        $this->web($adm, 'POST', '/sekolah/absensi', ['tanggal' => '2026-12-22', 'kelas' => $k7a->id, 'status' => [$s2->id => 'izin']]);
        $errDepan = (string) $this->flash('error');
        $this->cek($a1->status === 'izin' && $a1->source === 'rfid' && $a1->check_in_at !== null && $a1->notes === 'Pulang awal, acara keluarga'
            && str_contains($errDepan, 'tanggal yang akan datang') && ! DB::table('student_attendances')->where('date', '2026-12-22')->where('student_id', $s2->id)->exists(),
            '2.3 Koreksi status siswa yang sudah tap (jam tap tetap tersimpan); tanggal yang akan datang ditolak', $errDepan);

        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/absensi/siswa/' . $s2->id . '?bulan=2026-12');
        [$k2] = $this->web($adm, 'GET', '/sekolah/absensi/siswa/' . $sY->id);
        $this->cek($k1 === 200 && str_contains($h1, 'Demam') && str_contains($h1, 'badge-primary">Sakit') && str_contains($h1, 'badge-secondary">Libur') && $k2 === 404,
            '2.4 Absensi satu siswa per bulan (sakit, libur akhir pekan); siswa sekolah lain 404', "{$k1}/{$k2}");

        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/absensi/rekap?dari=2026-12-01&sampai=2026-12-21');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/absensi/rekap?dari=2026-12-01&sampai=2026-12-21&kelas=' . $k7a->id);
        $res = $this->webRaw($adm, 'GET', '/sekolah/absensi/rekap/unduh?dari=2026-12-01&sampai=2026-12-21&kelas=' . $k7a->id);
        $isi = $this->isiUnduhan($res);
        $res2 = $this->webRaw($adm, 'GET', '/sekolah/absensi/rekap/unduh?dari=2026-12-01&sampai=2026-12-21');
        $isi2 = $this->isiUnduhan($res2);
        $this->cek($k1 === 200 && str_contains($h1, 'Pak Guru Hadir W5') && str_contains($h1, '7B') && $k2 === 200 && str_contains($h2, 'Bunga Sakit W5')
            && ! str_contains($h2, 'Citra Kelas B') && $res->getStatusCode() === 200 && str_contains($isi, 'Andi Rajin W5') && str_contains($isi, 'Persen hadir')
            && $res2->getStatusCode() === 200 && str_contains($isi2, '7A') && ! str_contains($isi2, 'Sekolah Lain'),
            '2.5 Rekap per kelas & per siswa + Excel', "{$k1}/{$k2}");

        // ---------- 3. Guru & staf ----------
        $this->newLine();
        $this->line('<comment>-- 3. Absensi guru & staf --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/absensi-pegawai');
        $this->web($adm, 'POST', '/sekolah/absensi-pegawai', ['tanggal' => '2026-12-21', 'status' => [$guru->id => 'dinas', $guruY->id => 'alpa'], 'catatan' => [$guru->id => 'Workshop kurikulum']]);
        $sg = StaffAttendance::forSchool($x->id)->where('user_id', $guru->id)->where('date', '2026-12-21')->first();
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/absensi-pegawai/rekap?dari=2026-12-01&sampai=2026-12-21');
        $res = $this->webRaw($adm, 'GET', '/sekolah/absensi-pegawai/rekap/unduh?dari=2026-12-01&sampai=2026-12-21');
        $isi = $this->isiUnduhan($res);
        $this->cek($k1 === 200 && str_contains($h1, 'Pak Guru Hadir W5') && str_contains($h1, 'Kepsek Absen W5') && ! str_contains($h1, 'Guru Sekolah Lain')
            && $sg && $sg->status === 'dinas' && $sg->notes === 'Workshop kurikulum' && ! DB::table('staff_attendances')->where('user_id', $guruY->id)->exists()
            && $k2 === 200 && str_contains($h2, 'Pak Guru Hadir W5') && $res->getStatusCode() === 200 && str_contains($isi, 'Pak Guru Hadir W5') && ! str_contains($isi, 'Guru Sekolah Lain'),
            '3.1 Absensi guru & staf: harian, isi dinas + catatan, rekap & Excel; pegawai sekolah lain tidak tersentuh', "{$k1}/{$k2}");

        // ---------- 4. Alat RFID ----------
        $this->newLine();
        $this->line('<comment>-- 4. Alat RFID --</comment>');
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/alat', ['name' => 'Gerbang Depan W5', 'mode' => 'gerbang', 'location' => 'Pos satpam', 'school_unit_id' => $unitX->id]);
        $alat = SchoolDevice::forSchool($x->id)->where('name', 'Gerbang Depan W5')->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/alat/' . $alat?->id);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/alat/' . $alat?->id);
        preg_match('/id="kunciAlat">([^<]+)</', $h1, $m);
        $kunci1 = $m[1] ?? '';
        $hash1 = (string) DB::table('school_devices')->where('id', $alat?->id)->value('api_key_hash');
        $this->web($adm, 'POST', '/sekolah/alat/' . $alat?->id . '/kunci-baru');
        [, $h3] = $this->web($adm, 'GET', '/sekolah/alat/' . $alat?->id);
        preg_match('/id="kunciAlat">([^<]+)</', $h3, $m);
        $kunci2 = $m[1] ?? '';
        $hash2 = (string) DB::table('school_devices')->where('id', $alat?->id)->value('api_key_hash');
        $this->web($adm, 'PUT', '/sekolah/alat/' . $alat?->id, ['name' => 'Gerbang Utama W5', 'mode' => 'gerbang', 'location' => 'Pos satpam', 'is_active' => 0]);
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/alat/' . $alat?->id . '/kunci-baru');
        [$k5] = $this->web($adm, 'GET', '/sekolah/alat/' . $alatY->id);
        [$k6, $h6] = $this->web($adm, 'GET', '/sekolah/alat');
        $this->cek($alat && str_ends_with($l1, '/sekolah/alat/' . $alat->id) && $k1 === 200 && $kunci1 !== '' && hash('sha256', $kunci1) === $hash1 && ! str_contains($h2, $kunci1)
            && $kunci2 !== '' && $kunci2 !== $kunci1 && hash('sha256', $kunci2) === $hash2 && ! $alat->fresh()->is_active && $alat->fresh()->name === 'Gerbang Utama W5'
            && $k4 === 403 && DB::table('school_devices')->where('id', $alat->id)->value('api_key_hash') === $hash2 && $k5 === 404
            && $k6 === 200 && str_contains($h6, 'Gerbang Utama W5') && ! str_contains($h6, 'Alat Sekolah Lain'),
            '4.1 Daftarkan alat (kunci tampil sekali, tersimpan hanya hash); kunci baru; ubah & nonaktifkan; kepsek tidak bisa; alat sekolah lain 404',
            "{$k1}/{$k4}/{$k5}/{$k6}");

        // ---------- 5. Dashboard ----------
        $this->newLine();
        $this->line('<comment>-- 5. Dashboard --</comment>');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah');
        [$k2, $h2] = $this->web($kepsek, 'GET', '/sekolah');
        [$k3, $h3] = $this->web($guru, 'GET', '/sekolah');
        $this->cek($k1 === 200 && str_contains($h1, 'Dashboard Sekolah') && str_contains($h1, 'Absensi per kelas hari ini') && str_contains($h1, '7A')
            && str_contains($h1, 'Guru & staf masuk') && ! str_contains($h1, 'Sekolah Lain') && $k2 === 200 && str_contains($h2, 'Absensi per kelas hari ini')
            && $k3 === 200 && ! str_contains($h3, 'Absensi per kelas hari ini'),
            '5.1 Dashboard admin & kepsek: absensi hari ini per kelas, guru & staf, alat; guru tetap halaman awal biasa', "{$k1}/{$k2}/{$k3}");

        // ---------- 6. Akses & menu ----------
        $this->newLine();
        $this->line('<comment>-- 6. Akses & menu --</comment>');
        [$k1, $h1] = $this->web($kepsek, 'GET', '/sekolah/absensi?kelas=' . $k7a->id);
        [$k2] = $this->web($kepsek, 'POST', '/sekolah/absensi', ['tanggal' => '2026-12-21', 'kelas' => $k7a->id, 'status' => [$s2->id => 'alpa']]);
        [$k3] = $this->web($kepsek, 'PUT', '/sekolah/jam-sekolah/unit/' . $unitX->id, $jam);
        [$k4, , $l4] = $this->web($guru, 'GET', '/sekolah/absensi');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k5] = $this->web($adm, 'GET', '/sekolah/absensi');
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $this->cek($k1 === 200 && ! str_contains($h1, 'Simpan absensi') && $k2 === 403 && $k3 === 403 && $a2->fresh()->status === 'sakit'
            && $k4 === 302 && str_ends_with(rtrim($l4, '/'), '/sekolah') && $k5 === 402
            && ! array_diff(['Absensi Siswa', 'Absensi Guru & Staf', 'Jam Sekolah & Libur', 'Alat RFID'], $label),
            '6.1 Kepsek hanya melihat (simpan 403); guru dialihkan; langganan habis 402; menu: Absensi Siswa, Guru & Staf, Jam Sekolah & Libur, Alat RFID',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}");
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w5uji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'siswa_w5uji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w5-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W5',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w5-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w5'),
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
