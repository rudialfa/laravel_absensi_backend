<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\School\AcademicYear;
use App\Models\School\Guardian;
use App\Models\School\RfidCard;
use App\Models\School\SchoolClass;
use App\Models\School\SchoolUnit;
use App\Models\School\Semester;
use App\Models\School\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\School\RfidCardService;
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
 * Tahap W4: uji web admin sekolah - tahun ajaran & kelas, siswa (tambah, ubah, pindah kelas satu / banyak, keluar, aktif lagi, kuota),
 * wali murid (tambah, lepas, ubah, kode aktivasi satu & massal), kartu RFID (pasang, ganti, pasang cepat, nonaktifkan), impor Excel,
 * akses kepala sekolah / guru, pemisahan data antar sekolah, audit sumber "web".
 *
 *   php artisan company:test-w4        (target: "Gagal: 0")
 *
 * Semua data uji dibuat di dalam SATU transaksi lalu DIBATALKAN. File sementara dihapus lagi.
 */
class CompanyTestW4 extends Command
{
    protected $signature = 'company:test-w4';

    protected $description = 'Tahap W4: uji web sekolah siswa, kelas, wali, kartu RFID, impor (data uji dibatalkan)';

    private const HITUNG = ['companies', 'users', 'subscription_plans', 'company_subscriptions', 'school_units', 'academic_years', 'semesters',
        'school_classes', 'students', 'student_class_histories', 'guardians', 'guardian_student', 'rfid_cards', 'school_audit_logs', 'audit_logs'];

    private int $lulus = 0;
    private int $gagal = 0;

    /** @var array<int, string> */
    private array $sementara = [];

    public function handle(): int
    {
        $this->info('=== Uji tahap W4: web sekolah siswa, kelas, wali, kartu RFID, impor Excel ===');
        $this->line('Semua data uji dibuat di dalam transaksi dan DIBATALKAN di akhir.');
        $this->newLine();

        $this->line('<comment>-- Struktur --</comment>');
        $nama = ['school.web.students.index', 'school.web.students.store', 'school.web.students.show', 'school.web.students.update', 'school.web.students.bulk-move',
            'school.web.students.move', 'school.web.students.leave', 'school.web.students.reactivate', 'school.web.students.guardians.store',
            'school.web.students.guardians.detach', 'school.web.students.card', 'school.web.students.import', 'school.web.students.import.run',
            'school.web.students.template', 'school.web.students.export', 'school.web.classes.index', 'school.web.classes.store', 'school.web.classes.show',
            'school.web.classes.update', 'school.web.classes.export', 'school.web.classes.years', 'school.web.classes.years.store', 'school.web.classes.semesters.store',
            'school.web.guardians.index', 'school.web.guardians.show', 'school.web.guardians.update', 'school.web.guardians.code', 'school.web.guardians.codes',
            'school.web.guardians.export', 'school.web.cards.index', 'school.web.cards.assign', 'school.web.cards.deactivate', 'school.web.cards.export'];
        $hilang = array_values(array_filter($nama, fn ($n) => ! Route::has($n)));
        $this->cek(! $hilang, 'Route web W4 terdaftar (siswa, kelas & tahun ajaran, wali, kartu RFID, impor)', implode(', ', $hilang));
        $mw = Route::getRoutes()->getByName('school.web.students.index')?->gatherMiddleware() ?? [];
        $this->cek(in_array(\App\Http\Middleware\SchoolWeb::class, $mw, true) && in_array('tenant.web:school,admin,kepsek', $mw, true),
            'Halaman sekolah memakai penjaga tenant.web:school,admin,kepsek + konteks sekolah (SchoolWeb)', implode(', ', $mw));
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
        Carbon::setTestNow(Carbon::parse('2026-12-21 09:00', $tz));

        $plan = SubscriptionPlan::create([
            'name' => 'UJI W4 Sekolah', 'slug' => 'uji-w4-' . Str::lower(Str::random(8)), 'description' => 'Paket uji W4', 'duration_days' => 30,
            'price' => 50000, 'is_free' => false, 'company_type' => null, 'is_popular' => false, 'is_active' => true, 'sort_order' => 255,
        ]);
        $x = $this->lembaga('UJI W4 SMP Contoh', 'school');
        $y = $this->lembaga('UJI W4 SMP Lain', 'school');
        $subX = $this->langganan($x, $plan);
        $this->langganan($y, $plan);
        $adm = $this->buatUser($x->id, 'admin', 'Admin Sekolah W4');
        $kepsek = $this->buatUser($x->id, 'kepsek', 'Kepsek W4');
        $guru = $this->buatUser($x->id, 'guru', 'Bu Guru Wali W4');
        $admY = $this->buatUser($y->id, 'admin', 'Admin Lain W4');
        $guruY = $this->buatUser($y->id, 'guru', 'Guru Lain W4');
        $unitX = SchoolUnit::forSchool($x->id)->first();

        // data sekolah lain (Y)
        [$kelasY, $siswaY, $waliY, $kartuY] = SchoolContext::run($y->id, function () use ($y) {
            $tahun = new AcademicYear();
            $tahun->forceFill(['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'is_active' => true])->save();
            $unit = SchoolUnit::forSchool($y->id)->first();
            $k = new SchoolClass();
            $k->forceFill(['school_unit_id' => $unit->id, 'academic_year_id' => $tahun->id, 'name' => '7A', 'grade_level' => 7, 'is_active' => true])->save();
            $s = new Student();
            $s->forceFill(['school_unit_id' => $unit->id, 'nis' => 'W4Y-001', 'name' => 'Siswa Sekolah Lain W4', 'gender' => 'L', 'status' => 'aktif'])->save();
            $s->assignToClass($k, 'masuk');
            $g = Guardian::create(['name' => 'Wali Sekolah Lain W4', 'phone' => '081277770001']);
            $g->linkStudent($s, 'ayah', true);
            $kartu = app(RfidCardService::class)->assign($s, 'FFEE0001');

            return [$k, $s, $g, $kartu];
        });

        // ---------- 1. Tahun ajaran & kelas ----------
        $this->line('<comment>-- 1. Tahun ajaran & kelas --</comment>');
        [$k0, $h0] = $this->web($adm, 'GET', '/sekolah/kelas');
        $this->web($adm, 'POST', '/sekolah/kelas/tahun-ajaran', ['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'aktifkan' => 1]);
        $tahun = AcademicYear::forSchool($x->id)->where('name', '2026/2027')->first();
        $this->web($adm, 'POST', '/sekolah/kelas/tahun-ajaran', ['name' => '2026/2027', 'start_date' => '2026-07-01', 'end_date' => '2027-06-30']);
        $galatKembar = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kelas/semester', ['academic_year_id' => $tahun?->id, 'number' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-06-30', 'aktifkan' => 1]);
        $sem = Semester::forSchool($x->id)->where('academic_year_id', $tahun?->id)->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kelas/tahun-ajaran');
        $this->cek($k0 === 200 && str_contains($h0, 'Belum ada tahun ajaran') && $tahun && $tahun->is_active && AcademicYear::forSchool($x->id)->count() === 1
            && str_contains($galatKembar, 'sudah ada') && $sem && $sem->is_active && $sem->name === 'Genap' && $k1 === 200 && str_contains($h1, 'Semester 2 (Genap)'),
            '1.1 Tahun ajaran dibuat & langsung aktif; nama kembar ditolak; semester 2 (Genap) dibuat & aktif', "{$k0}/{$k1}/{$galatKembar}");

        $this->web($adm, 'POST', '/sekolah/kelas', ['name' => '7A', 'grade_level' => 7, 'academic_year_id' => $tahun->id, 'school_unit_id' => $unitX->id,
            'homeroom_user_id' => $guru->id, 'capacity' => 32, 'is_active' => 1]);
        $this->web($adm, 'POST', '/sekolah/kelas', ['name' => '7B', 'grade_level' => 7, 'academic_year_id' => $tahun->id, 'school_unit_id' => $unitX->id, 'is_active' => 1]);
        $k7a = SchoolClass::forSchool($x->id)->where('name', '7A')->first();
        $k7b = SchoolClass::forSchool($x->id)->where('name', '7B')->first();
        $this->web($adm, 'POST', '/sekolah/kelas', ['name' => '7A', 'grade_level' => 7, 'academic_year_id' => $tahun->id, 'school_unit_id' => $unitX->id]);
        $e1 = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kelas', ['name' => '7C', 'grade_level' => 7, 'academic_year_id' => $tahun->id, 'school_unit_id' => $unitX->id, 'homeroom_user_id' => $guruY->id]);
        $e2 = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kelas', ['name' => '7D', 'grade_level' => 7, 'academic_year_id' => $kelasY->academic_year_id, 'school_unit_id' => $unitX->id]);
        $jumlahKelas = SchoolClass::forSchool($x->id)->count();
        $this->cek($k7a && $k7b && (int) $k7a->homeroom_user_id === $guru->id && (int) $k7a->capacity === 32 && str_contains($e1, 'sudah ada')
            && str_contains($e2, 'Wali kelas harus pegawai aktif sekolah ini') && $jumlahKelas === 2,
            '1.2 Kelas 7A (wali kelas, kapasitas) & 7B dibuat; kelas kembar, wali kelas & tahun ajaran sekolah lain ditolak', "{$jumlahKelas} | {$e1} | {$e2}");

        $this->web($adm, 'PUT', '/sekolah/kelas/' . $k7b->id, ['name' => '7B', 'grade_level' => 7, 'academic_year_id' => $tahun->id, 'school_unit_id' => $unitX->id,
            'homeroom_user_id' => $guru->id, 'capacity' => 30, 'is_active' => 1]);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kelas');
        [$k2] = $this->web($adm, 'GET', '/sekolah/kelas/' . $kelasY->id);
        [$k3] = $this->web($admY, 'GET', '/sekolah/kelas/' . $k7a->id);
        [$k4] = $this->web($adm, 'PUT', '/sekolah/kelas/' . $kelasY->id, ['name' => 'Dibajak', 'grade_level' => 7]);
        $this->cek((int) $k7b->fresh()->capacity === 30 && $k1 === 200 && str_contains($h1, 'Bu Guru Wali W4') && str_contains($h1, '7B') && $k2 === 404 && $k3 === 404
            && $k4 === 404 && $kelasY->fresh()->name === '7A',
            '1.3 Ubah kelas; daftar kelas tahun ajaran aktif; kelas sekolah lain 404 (lihat & ubah)', "{$k1}/{$k2}/{$k3}/{$k4}");

        // ---------- 2. Siswa ----------
        $this->newLine();
        $this->line('<comment>-- 2. Siswa --</comment>');
        [, , $l1] = $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-001', 'name' => 'Andi Pratama W4', 'gender' => 'L', 'school_unit_id' => $unitX->id,
            'class_id' => $k7a->id, 'nik' => '3319010305140001', 'kk_number' => '3319010101100005', 'religion' => 'islam', 'citizenship' => 'WNI',
            'birth_date' => '2014-05-03', 'is_boarding' => 0]);
        $s1 = Student::forSchool($x->id)->where('nis', 'W4-001')->first();
        $audit = $s1 ? DB::table('school_audit_logs')->where('auditable_type', $s1->getMorphClass())->where('auditable_id', $s1->id)->where('event', 'created')->first() : null;
        $this->cek($s1 && (int) $s1->current_class_id === $k7a->id && $s1->status === 'aktif' && $s1->nik === '3319010305140001'
            && str_ends_with($l1, '/sekolah/siswa/' . $s1->id) && DB::table('student_class_histories')->where('student_id', $s1->id)->count() === 1
            && $audit && $audit->source === 'web' && (int) $audit->user_id === $adm->id && ! str_contains((string) $audit->new_values, '3319010305140001'),
            '2.1 Siswa ditambahkan langsung ke kelas 7A; audit tercatat sumber "web" + admin, NIK tersamar di audit', $l1 . ' | ' . ($audit->source ?? '-'));

        $n = Student::forSchool($x->id)->count();
        [$ka] = $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-001', 'name' => 'Kembar', 'gender' => 'P', 'school_unit_id' => $unitX->id]);
        $errNis = $this->flash('errors')?->first('nis');
        [$kb] = $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-009', 'name' => 'NIK Salah', 'gender' => 'P', 'school_unit_id' => $unitX->id, 'nik' => '123456789012345']);
        $errNik = (string) $this->flash('error');
        [$kc] = $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-010', 'name' => 'Kelas Lain', 'gender' => 'P', 'school_unit_id' => $unitX->id, 'class_id' => $kelasY->id]);
        $this->cek($ka === 302 && $errNis && $kb === 302 && str_contains($errNik, '16 digit') && $kc === 404 && Student::forSchool($x->id)->count() === $n,
            '2.2 NIS kembar, NIK bukan 16 digit, kelas sekolah lain ditolak (tidak ada siswa tersimpan)', "{$ka}/{$kb}/{$kc} | {$errNik}");

        $this->web($adm, 'PUT', '/sekolah/siswa/' . $s1->id, ['nis' => 'W4-001', 'name' => 'Andi Pratama Putra W4', 'gender' => 'L', 'nik' => '', 'kk_number' => '',
            'religion' => 'islam', 'citizenship' => 'WNI', 'is_boarding' => 1, 'rt' => '5', 'father_name' => 'Budi Ayah W4']);
        $s1f = $s1->fresh();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa/' . $s1->id);
        [$k2] = $this->web($adm, 'GET', '/sekolah/siswa/' . $siswaY->id);
        [$k3] = $this->web($admY, 'GET', '/sekolah/siswa/' . $s1->id);
        [$k4] = $this->web($adm, 'PUT', '/sekolah/siswa/' . $siswaY->id, ['name' => 'Dibajak']);
        $this->cek($s1f->name === 'Andi Pratama Putra W4' && $s1f->nik === '3319010305140001' && $s1f->kk_number === '3319010101100005' && $s1f->is_boarding && $s1f->rt === '005'
            && $k1 === 200 && str_contains($h1, '3319********0001') && ! str_contains($h1, '3319010305140001') && str_contains($h1, 'Budi Ayah W4')
            && $k2 === 404 && $k3 === 404 && $k4 === 404 && $siswaY->fresh()->name === 'Siswa Sekolah Lain W4',
            '2.3 Ubah biodata (NIK/KK kosong = tetap, RT dirapikan); detail menampilkan NIK tersamar; siswa sekolah lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-002', 'name' => 'Bunga Lestari W4', 'gender' => 'P', 'school_unit_id' => $unitX->id]);
        $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-003', 'name' => 'Cahyo Nugroho W4', 'gender' => 'L', 'school_unit_id' => $unitX->id]);
        $s2 = Student::forSchool($x->id)->where('nis', 'W4-002')->first();
        $s3 = Student::forSchool($x->id)->where('nis', 'W4-003')->first();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa?kelas=tanpa');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/siswa?q=Bunga');
        $this->cek($s2 && $s3 && $k1 === 200 && str_contains($h1, 'Bunga Lestari W4') && str_contains($h1, 'Cahyo Nugroho W4') && ! str_contains($h1, 'Andi Pratama')
            && ! str_contains($h1, 'Siswa Sekolah Lain') && $k2 === 200 && str_contains($h2, 'Bunga Lestari W4') && ! str_contains($h2, 'Cahyo Nugroho W4'),
            '2.4 Daftar siswa: filter belum punya kelas & cari nama; siswa sekolah lain tidak tampil', "{$k1}/{$k2}");

        $this->web($adm, 'POST', '/sekolah/siswa/pindah-kelas', ['ids' => [$s2->id, $s3->id, $siswaY->id], 'class_id' => $k7b->id, 'reason' => 'masuk']);
        $err = (string) $this->flash('error');
        [$kx] = $this->web($adm, 'POST', '/sekolah/siswa/pindah-kelas', ['ids' => [$s1->id], 'class_id' => $kelasY->id, 'reason' => 'masuk']);
        $this->cek((int) $s2->fresh()->current_class_id === $k7b->id && (int) $s3->fresh()->current_class_id === $k7b->id && str_contains($err, '2 siswa sekarang di kelas 7B')
            && str_contains($err, 'tidak ditemukan') && (int) $siswaY->fresh()->current_class_id === $kelasY->id && $kx === 404 && (int) $s1->fresh()->current_class_id === $k7a->id,
            '2.5 Pindah banyak siswa sekaligus ke 7B; siswa & kelas sekolah lain tidak tersentuh', $err);

        $this->web($adm, 'POST', '/sekolah/siswa/' . $s1->id . '/pindah-kelas', ['class_id' => $k7b->id, 'reason' => 'pindah_kelas', 'date' => '2026-12-21']);
        $hist = DB::table('student_class_histories')->where('student_id', $s1->id)->orderBy('id')->get();
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s3->id . '/keluar', ['status' => 'pindah', 'date' => '2026-12-21']);
        $s3k = $s3->fresh();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa?status=pindah');
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s3->id . '/aktifkan');
        $this->cek((int) $s1->fresh()->current_class_id === $k7b->id && $hist->count() === 2 && $hist[0]->ended_at !== null && $hist[1]->ended_at === null
            && $s3k->status === 'pindah' && $s3k->current_class_id === null && $k1 === 200 && str_contains($h1, 'Cahyo Nugroho W4') && $s3->fresh()->status === 'aktif',
            '2.6 Pindah kelas satu siswa (riwayat lama ditutup); status pindah (kelas ditutup); aktifkan kembali', "{$hist->count()}/{$s3k->status}");

        // ---------- 3. Wali murid ----------
        $this->newLine();
        $this->line('<comment>-- 3. Wali murid --</comment>');
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s1->id . '/wali', ['name' => 'Budi Ayah W4', 'phone' => '0812-5555-0001', 'relationship' => 'ayah', 'is_primary' => 1, 'receive_notifications' => 1]);
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s2->id . '/wali', ['name' => 'Nama Diabaikan', 'phone' => '6281255550001', 'relationship' => 'wali', 'receive_notifications' => 1]);
        $g1 = Guardian::forSchool($x->id)->where('phone', '6281255550001')->first();
        $dobel = Guardian::forSchool($x->id)->where('phone', '6281255550001')->count();
        $link2 = DB::table('guardian_student')->where('guardian_id', $g1?->id)->where('student_id', $s2->id)->exists();
        $this->web($adm, 'DELETE', '/sekolah/siswa/' . $s2->id . '/wali/' . $g1?->id);
        $lepas = ! DB::table('guardian_student')->where('guardian_id', $g1?->id)->where('student_id', $s2->id)->exists();
        [$kd] = $this->web($adm, 'POST', '/sekolah/siswa/' . $siswaY->id . '/wali', ['name' => 'X', 'phone' => '081200000009']);
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s2->id . '/wali', ['name' => 'Salah Nomor', 'phone' => '12345', 'relationship' => 'ibu']);
        $errHp = (string) $this->flash('error');
        $p1 = DB::table('guardian_student')->where('guardian_id', $g1?->id)->where('student_id', $s1->id)->first();
        $this->cek($g1 && $g1->name === 'Budi Ayah W4' && $dobel === 1 && $link2 && $lepas && $p1 && $p1->is_primary && $p1->relationship === 'ayah'
            && $kd === 404 && str_contains($errHp, 'tidak valid') && Guardian::forSchool($x->id)->count() === 1,
            '3.1 Wali ditambahkan (HP dirapikan 62...); nomor yang sama dipakai ulang; lepas wali; HP salah & siswa sekolah lain ditolak', "{$kd} | {$errHp}");

        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/wali?q=0812-5555');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/wali/' . $g1->id);
        [$k3] = $this->web($adm, 'GET', '/sekolah/wali/' . $waliY->id);
        $this->web($adm, 'PUT', '/sekolah/wali/' . $g1->id, ['name' => 'Budi Santoso W4', 'phone' => '081255550001', 'occupation' => 'Petani']);
        $this->web($adm, 'PUT', '/sekolah/wali/' . $g1->id, ['name' => 'Budi Santoso W4', 'phone' => '081277770001']);
        $errDobelY = (string) $this->flash('error');
        [$k4] = $this->web($adm, 'PUT', '/sekolah/wali/' . $waliY->id, ['name' => 'Dibajak']);
        $this->cek($k1 === 200 && str_contains($h1, 'Budi Ayah W4') && str_contains($h1, 'Andi Pratama Putra W4') && ! str_contains($h1, 'Wali Sekolah Lain')
            && $k2 === 200 && $k3 === 404 && $g1->fresh()->name === 'Budi Santoso W4' && $g1->fresh()->occupation === 'Petani' && $g1->fresh()->phone === '6281277770001'
            && $errDobelY === '' && $k4 === 404 && $waliY->fresh()->name === 'Wali Sekolah Lain W4',
            '3.2 Daftar & cari wali (nomor HP / nama anak); ubah data wali; nomor yang dipakai sekolah lain tidak bentrok; wali sekolah lain 404', "{$k1}/{$k2}/{$k3}/{$k4}");

        $this->web($adm, 'POST', '/sekolah/wali/' . $g1->id . '/kode');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/wali/' . $g1->id);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/wali/' . $g1->id);
        preg_match('/letter-spacing:\.25rem;font-family:monospace">([A-Z0-9]{8})</', $h1, $m);
        $kode1 = $m[1] ?? '';
        $g1f = $g1->fresh();
        [$k3] = $this->web($kepsek, 'POST', '/sekolah/wali/' . $g1->id . '/kode');
        $this->cek($k1 === 200 && $k3 === 403 && $kode1 !== '' && $g1f->activation_code_hash && Hash::check($kode1, $g1f->activation_code_hash) && ! str_contains($h2, $kode1)
            && str_contains($h2, 'Kode sudah dibuat') && $g1->fresh()->activation_code_hash === $g1f->activation_code_hash,
            '3.3 Kode aktivasi satu wali: tampil sekali (halaman berikutnya tidak lagi), cocok dengan hash; kepala sekolah tidak bisa membuat kode', "{$k1}/{$k3}");

        $this->web($adm, 'POST', '/sekolah/siswa/' . $s3->id . '/wali', ['name' => 'Sari Ibu W4', 'phone' => '081255550003', 'relationship' => 'ibu', 'is_primary' => 1, 'receive_notifications' => 1]);
        $g3 = Guardian::forSchool($x->id)->where('phone', '6281255550003')->first();
        $res = $this->webRaw($adm, 'POST', '/sekolah/wali/kode-massal', []);
        $isi = $this->isiUnduhan($res);
        preg_match_all('/<t xml:space="preserve">([A-HJ-KMNP-Z2-9]{8})<\/t>/', $isi, $mm);
        $kodeMassal = $mm[1] ?? [];
        $ok3 = $g3 && count($kodeMassal) === 1 && Hash::check($kodeMassal[0], (string) $g3->fresh()->activation_code_hash) && str_contains($isi, 'Sari Ibu W4')
            && ! str_contains($isi, 'Budi Santoso W4') && Hash::check($kode1, (string) $g1->fresh()->activation_code_hash);
        $res2 = $this->webRaw($adm, 'POST', '/sekolah/wali/kode-massal', ['kelas' => $k7b->id, 'ulang' => 1]); // anak Sari (Cahyo) belum punya kelas
        $isi2 = $this->isiUnduhan($res2);
        preg_match_all('/<t xml:space="preserve">([A-HJ-KMNP-Z2-9]{8})<\/t>/', $isi2, $mm2);
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/wali/kode-massal', []);
        $this->cek($res->getStatusCode() === 200 && $ok3 && $res2->getStatusCode() === 200 && count($mm2[1] ?? []) === 1 && str_contains($isi2, 'Budi Santoso W4') && ! str_contains($isi2, 'Sari Ibu W4')
            && ! Hash::check($kode1, (string) $g1->fresh()->activation_code_hash) && ! str_contains($isi2, 'Wali Sekolah Lain') && $k4 === 403,
            '3.4 Kode aktivasi massal ke Excel: wali yang kodenya masih berlaku dilewati; "buat ulang" per kelas mengganti kode lama; kepsek ditolak',
            $res->getStatusCode() . '/' . count($kodeMassal) . '/' . count($mm2[1] ?? []) . "/{$k4}");

        $res = $this->webRaw($adm, 'GET', '/sekolah/wali/unduh');
        $isi = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains($isi, 'Budi Santoso W4') && str_contains($isi, 'Andi Pratama Putra W4 (7B)') && ! str_contains($isi, 'Wali Sekolah Lain')
            && ! preg_match('/<t xml:space="preserve">[A-HJ-KMNP-Z2-9]{8}<\/t>/', $isi),
            '3.5 Unduh daftar wali (Excel) tanpa kode aktivasi; wali sekolah lain tidak ikut');

        // ---------- 4. Kartu RFID ----------
        $this->newLine();
        $this->line('<comment>-- 4. Kartu RFID --</comment>');
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s1->id . '/kartu', ['uid' => '04:a1:b2:c3']);
        $c1 = RfidCard::forSchool($x->id)->where('active_uid', '04A1B2C3')->first();
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s2->id . '/kartu', ['uid' => '04A1B2C3']);
        $errPakai = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/kartu/pasang', ['nis' => 'W4-002', 'uid' => 'FFEE0001']);
        $c2 = RfidCard::forSchool($x->id)->where('active_uid', 'FFEE0001')->first();
        $this->web($adm, 'POST', '/sekolah/kartu/pasang', ['nis' => 'W4Y-001', 'uid' => 'AABB0001']);
        $errNisLain = (string) $this->flash('error');
        $this->web($adm, 'POST', '/sekolah/siswa/' . $s1->id . '/kartu', ['uid' => 'ZZ-11']);
        $errUid = (string) $this->flash('error');
        $this->cek($c1 && (int) $c1->cardable_id === $s1->id && (int) $c1->created_by === $adm->id && str_contains($errPakai, 'masih aktif dipakai oleh Andi Pratama Putra W4')
            && $c2 && (int) $c2->cardable_id === $s2->id && $kartuY->fresh()->active_uid === 'FFEE0001' && str_contains($errNisLain, 'tidak ditemukan')
            && str_contains($errUid, 'tidak valid') && RfidCard::forSchool($x->id)->count() === 2,
            '4.1 Kartu dipasang (UID dirapikan); kartu yang dipakai siswa lain ditolak; pasang cepat via NIS (UID sama di sekolah lain boleh); NIS sekolah lain & UID salah ditolak',
            "{$errPakai} | {$errNisLain} | {$errUid}");

        $this->web($adm, 'POST', '/sekolah/siswa/' . $s1->id . '/kartu', ['uid' => '04A1B2C4']);
        $lama = $c1->fresh();
        $baru = RfidCard::forSchool($x->id)->where('active_uid', '04A1B2C4')->first();
        $this->web($adm, 'POST', '/sekolah/kartu/' . $c2->id . '/nonaktifkan', ['status' => 'hilang', 'reason' => 'Jatuh di bus']);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/kartu');
        [$k2, $h2] = $this->web($adm, 'GET', '/sekolah/kartu?status=semua&q=04A1');
        [$k3] = $this->web($adm, 'POST', '/sekolah/kartu/' . $kartuY->id . '/nonaktifkan', ['status' => 'hilang']);
        $res = $this->webRaw($adm, 'GET', '/sekolah/kartu/unduh?status=semua');
        $isi = $this->isiUnduhan($res);
        $this->cek($lama->status === 'nonaktif' && $lama->deactivated_reason === 'diganti' && $baru && $c2->fresh()->status === 'hilang' && $c2->fresh()->deactivated_reason === 'Jatuh di bus'
            && $k1 === 200 && str_contains($h1, '04A1B2C4') && ! str_contains($h1, '04A1B2C3') && ! str_contains($h1, 'Siswa Sekolah Lain')
            && $k2 === 200 && str_contains($h2, '04A1B2C3') && $k3 === 404 && $kartuY->fresh()->status === 'aktif'
            && $res->getStatusCode() === 200 && str_contains($isi, 'Jatuh di bus') && str_contains($isi, '04A1B2C4') && ! str_contains($isi, 'Siswa Sekolah Lain'),
            '4.2 Ganti kartu (lama nonaktif "diganti"); kartu hilang; daftar & cari kartu; Excel; kartu sekolah lain 404', "{$k1}/{$k2}/{$k3}");

        // ---------- 5. Impor Excel ----------
        $this->newLine();
        $this->line('<comment>-- 5. Impor Excel --</comment>');
        $res = $this->webRaw($adm, 'GET', '/sekolah/siswa/impor/template');
        $isi = $this->isiUnduhan($res);
        $this->cek($res->getStatusCode() === 200 && str_contains((string) $res->headers->get('Content-Disposition'), 'template_impor_siswa.xlsx') && str_contains($isi, 'hp_wali'),
            '5.1 Template impor siswa (xlsx) bisa diunduh');

        $csvSalah = "nis;nama;jk;kelas\nW4-201;Eko Salah W4;X;7A\nW4-202;Fani Salah W4;P;9Z\n";
        $this->webFile($adm, 'POST', '/sekolah/siswa/impor', ['simpan' => 1], ['file' => $this->berkasCsv($csvSalah)]);
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa/impor');
        $this->cek($k1 === 200 && str_contains($h1, 'jk &quot;X&quot; tidak dikenal') && str_contains($h1, 'kelas &quot;9Z&quot; tidak ada') && str_contains($h1, '2 kesalahan')
            && ! Student::forSchool($x->id)->where('nis', 'W4-202')->exists(),
            '5.2 File berisi kesalahan: daftar kesalahan per baris tampil, tidak ada yang disimpan', (string) $k1);

        $csv = "NIS;Nama;JK;Kelas;UID Kartu;Nama Wali;HP Wali;Hubungan Wali;Agama\n"
            . "W4-101;Citra Impor W4;P;7A;0A0B0C0D;Dedi Impor W4;081299990001;ayah;Islam\n"
            . "W4-002;;;;;;;;Kristen\n";
        $this->webFile($adm, 'POST', '/sekolah/siswa/impor', ['simpan' => 0], ['file' => $this->berkasCsv($csv)]);
        [, $h1] = $this->web($adm, 'GET', '/sekolah/siswa/impor');
        $belum = ! Student::forSchool($x->id)->where('nis', 'W4-101')->exists();
        $this->webFile($adm, 'POST', '/sekolah/siswa/impor', ['simpan' => 1], ['file' => $this->berkasCsv($csv)]);
        [, $h2] = $this->web($adm, 'GET', '/sekolah/siswa/impor');
        $s101 = Student::forSchool($x->id)->where('nis', 'W4-101')->first();
        $gImpor = Guardian::forSchool($x->id)->where('phone', '6281299990001')->first();
        $this->cek($belum && str_contains($h1, 'Belum disimpan') && $s101 && (int) $s101->current_class_id === $k7a->id && $s101->activeCard()->value('active_uid') === '0A0B0C0D'
            && $gImpor && $gImpor->name === 'Dedi Impor W4' && $s2->fresh()->religion === 'kristen' && $s2->fresh()->name === 'Bunga Lestari W4'
            && str_contains($h2, 'Tersimpan.') && str_contains($h2, 'Kartu dipasang'),
            '5.3 Uji coba tidak menyimpan; impor menyimpan siswa baru (kelas, kartu, wali) & memperbarui siswa lama (kolom kosong tidak mengubah)');

        $res = $this->webRaw($adm, 'GET', '/sekolah/siswa/unduh');
        $isi = $this->isiUnduhan($res);
        $res2 = $this->webRaw($adm, 'GET', '/sekolah/kelas/' . $k7a->id . '/unduh');
        $isi2 = $this->isiUnduhan($res2);
        $this->cek($res->getStatusCode() === 200 && str_contains($isi, 'Citra Impor W4') && str_contains($isi, 'UID Kartu') && str_contains($isi, '04A1B2C4')
            && ! str_contains($isi, '3319010305140001') && ! str_contains($isi, 'Siswa Sekolah Lain') && $res2->getStatusCode() === 200 && str_contains($isi2, 'Citra Impor W4')
            && str_contains($isi2, 'Dedi Impor W4') && ! str_contains($isi2, 'Bunga Lestari'),
            '5.4 Unduh siswa (kolom = kolom impor, tanpa NIK/KK) & unduh daftar kelas 7A');

        // ---------- 6. Akses, menu, langganan, kuota ----------
        $this->newLine();
        $this->line('<comment>-- 6. Akses, menu, langganan, kuota --</comment>');
        [$k1, $h1] = $this->web($kepsek, 'GET', '/sekolah/siswa');
        [$k2, $h2] = $this->web($kepsek, 'GET', '/sekolah/siswa/' . $s1->id);
        [$k3] = $this->web($kepsek, 'POST', '/sekolah/siswa', ['nis' => 'W4-K01', 'name' => 'Oleh Kepsek', 'gender' => 'L', 'school_unit_id' => $unitX->id]);
        [$k4] = $this->web($kepsek, 'POST', '/sekolah/siswa/pindah-kelas', ['ids' => [$s2->id], 'class_id' => $k7a->id, 'reason' => 'masuk']);
        [$k5] = $this->web($kepsek, 'POST', '/sekolah/kartu/' . $baru->id . '/nonaktifkan', ['status' => 'rusak']);
        [$k6, , $l6] = $this->web($guru, 'GET', '/sekolah/siswa');
        $label = collect(TenantMenu::untuk($adm))->flatten(1)->pluck('label')->all();
        $this->cek($k1 === 200 && str_contains($h1, 'Andi Pratama Putra W4') && ! str_contains($h1, 'Tambah siswa') && $k2 === 200 && ! str_contains($h2, 'Ubah data')
            && $k3 === 403 && $k4 === 403 && $k5 === 403 && $baru->fresh()->status === 'aktif' && (int) $s2->fresh()->current_class_id === $k7b->id
            && $k6 === 302 && str_ends_with(rtrim($l6, '/'), '/sekolah') && ! Student::forSchool($x->id)->where('nis', 'W4-K01')->exists()
            && ! array_diff(['Siswa', 'Kelas', 'Wali Murid', 'Kartu RFID'], $label),
            '6.1 Kepala sekolah hanya melihat (tombol ubah tersembunyi, simpan 403); guru dialihkan; menu admin: Siswa, Kelas, Wali Murid, Kartu RFID',
            "{$k1}/{$k2}/{$k3}/{$k4}/{$k5}/{$k6}");

        $subX->forceFill(['status' => 'expired', 'started_at' => now()->subDays(90), 'expires_at' => now()->subDays(45)])->save();
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa');
        [$k2] = $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-X01', 'name' => 'Saat Terkunci', 'gender' => 'L', 'school_unit_id' => $unitX->id]);
        $subX->forceFill(['status' => 'active', 'started_at' => now()->subDays(5), 'expires_at' => now()->addDays(60)])->save();
        $this->cek($k1 === 402 && str_contains($h1, 'Akses dikunci') && $k2 === 402 && ! Student::forSchool($x->id)->where('nis', 'W4-X01')->exists(),
            '6.2 Langganan sekolah habis: halaman & simpan terkunci (402)', "{$k1}/{$k2}");

        $aktif = Student::forSchool($x->id)->where('status', 'aktif')->count();
        $plan->forceFill(['max_students' => $aktif])->save();
        $this->web($adm, 'POST', '/sekolah/siswa', ['nis' => 'W4-Q01', 'name' => 'Lewat Kuota', 'gender' => 'L', 'school_unit_id' => $unitX->id]);
        $errKuota = (string) $this->flash('error');
        [$k1, $h1] = $this->web($adm, 'GET', '/sekolah/siswa');
        $plan->forceFill(['max_students' => null])->save();
        $this->cek(str_contains($errKuota, 'Kuota siswa paket') && ! Student::forSchool($x->id)->where('nis', 'W4-Q01')->exists() && $k1 === 200
            && str_contains($h1, "{$aktif}<small class=\"text-muted\" style=\"font-size:.9rem\"> / {$aktif}</small>"),
            '6.3 Kuota paket penuh: siswa baru ditolak dengan pesan jelas; jumlah / kuota tampil di daftar siswa', $errKuota);
    }

    // ---------------------------------------------------------------- pembantu

    /** @return array<int, string> */
    private function fileImpor(): array
    {
        return array_map('basename', glob(storage_path('app/tmp_import/*')) ?: []);
    }

    private function berkasCsv(string $isi): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'w4uji');
        file_put_contents($f, $isi);
        $this->sementara[] = $f;

        return new UploadedFile($f, 'siswa_w4uji.csv', 'text/csv', null, true);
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
            'name' => $nama, 'email' => 'uji-w4-' . Str::lower(Str::random(8)) . '@lembaga.test', 'address' => 'Alamat uji W4',
            'latitude' => '-7.0', 'longitude' => '110.0', 'radius_km' => '0.1', 'time_in' => '07:00', 'time_out' => '14:00',
            'work_days' => '[1,2,3,4,5]', 'timezone' => 'Asia/Jakarta', 'type' => $jenis, 'is_boarding' => false, 'is_active' => true,
        ])->save();

        return $c->fresh();
    }

    private function buatUser(?int $companyId, string $role, string $nama, array $lain = []): User
    {
        $u = new User();
        $u->forceFill($lain + [
            'name' => $nama, 'email' => 'uji-w4-' . Str::lower(Str::random(8)) . '@uji.test', 'role' => $role, 'company_id' => $companyId,
            'is_active' => true, 'password' => Hash::make('rahasia-uji-w4'),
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
