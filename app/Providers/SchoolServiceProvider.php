<?php

namespace App\Providers;

use App\Models\Company;
use App\Models\School\Student;
use App\Services\School\SchoolQuota;
use App\Services\School\SchoolTenantService;
use App\Support\SchoolContext;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Pendaftaran modul sekolah (tahap S8a). Satu tempat untuk semua sambungan modul sekolah
 * ke bagian aplikasi lain, supaya file milik modul perusahaan tidak perlu banyak diubah.
 * Tahap S4 akan menambahkan route API sekolah di sini.
 */
class SchoolServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // S4d: API guru & pegawai sekolah di /api/school/v1/my + notifikasi pegawai (lewat kotak keluar, dikirim school:push)
        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api/school/v1/my')
                ->middleware(['api', 'auth:sanctum', 'school.api:admin,kepsek,guru,staf,musyrif'])
                ->group(base_path('routes/api_school_my.php'));
        }
        $stafnotif = \App\Listeners\School\StaffNotifyListener::class;
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\LeaveRequestSubmitted::class, [$stafnotif, 'izinBaru']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\LeaveRequestDecided::class, [$stafnotif, 'izinPegawaiDiputuskan']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\BoardingLeaveSubmitted::class, [$stafnotif, 'izinAsramaBaru']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\BoardingLeaveOverdue::class, [$stafnotif, 'asramaTerlambat']);

        // S4c: API wali murid di /api/wali/v1 + notifikasi push wali (kotak keluar school_push_outbox, dikirim school:push tiap menit)
        $this->app['router']->aliasMiddleware('school.wali', \App\Http\Middleware\SchoolWaliApi::class);
        \Illuminate\Support\Facades\RateLimiter::for('wali-auth', fn (\Illuminate\Http\Request $r) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('wali-auth:' . $r->ip() . '|' . preg_replace('/\D+/', '', (string) $r->input('phone'))),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('wali-auth-ip:' . $r->ip()),
        ]);
        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api/wali/v1')
                ->middleware('api')
                ->group(base_path('routes/api_wali.php'));
        }
        $walinotif = \App\Listeners\School\GuardianNotifyListener::class;
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\AttendanceRecorded::class, [$walinotif, 'absen']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\LeaveRequestDecided::class, [$walinotif, 'izin']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\BoardingLeaveDecided::class, [$walinotif, 'izinAsrama']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\School\BoardingLeaveOverdue::class, [$walinotif, 'asramaTerlambat']);
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($jadwal) {
            $jadwal->command('school:push')->everyMinute()->withoutOverlapping(5)
                ->appendOutputTo(storage_path('logs/school-push.log'));
            $jadwal->command('school:push --prune')->dailyAt('02:41')->withoutOverlapping(30)
                ->appendOutputTo(storage_path('logs/school-push.log'));
        });

        // S4a: API sekolah untuk admin & kepsek di /api/school/v1

        // (middleware school.api: konteks sekolah, peran, gerbang langganan, audit sumber "api")
        $this->app['router']->aliasMiddleware('school.api', \App\Http\Middleware\SchoolApi::class);
        if (! $this->app->routesAreCached()) {
            \Illuminate\Support\Facades\Route::prefix('api/school/v1')
                ->middleware(['api', 'auth:sanctum', 'school.api:admin,kepsek'])
                ->group(base_path('routes/api_school.php'));
        }

        // Penanggung jawab billing sekolah = admin sekolah (kalau config/subscription.php belum mengaturnya).
        if (config('subscription.billing_roles.school') === null) {
            config(['subscription.billing_roles.school' => 'admin']);
        }

        // Lembaga sekolah baru (atau yang diubah menjadi sekolah) langsung disiapkan unit pertamanya.
        Company::created(fn (Company $c) => $this->siapkanSekolah($c));
        Company::updated(function (Company $c) {
            if ($c->wasChanged('type') && $c->type === 'school') {
                $this->siapkanSekolah($c);
            }
        });

        // Kuota siswa aktif sesuai paket langganan.
        Student::creating(function (Student $s) {
            $status = $s->getAttributes()['status'] ?? null;
            if ($status === null || $status === '' || $status === 'aktif') {
                $this->cekKuota($s);
            }
        });
        Student::updating(function (Student $s) {
            if ($s->isDirty('status') && $s->status === 'aktif' && $s->getOriginal('status') !== 'aktif') {
                $this->cekKuota($s);
            }
        });
    }

    private function siapkanSekolah(Company $c): void
    {
        if ($c->type !== 'school') {
            return;
        }
        try {
            app(SchoolTenantService::class)->siapkan($c);
        } catch (Throwable $e) {
            // Pendaftaran lembaga tidak boleh gagal karena ini; bisa diulang dengan: php artisan school:setup-tenant
            report($e);
        }
    }

    private function cekKuota(Student $s): void
    {
        $lembaga = (int) ($s->company_id ?: (SchoolContext::has() ? SchoolContext::id() : 0));
        if ($lembaga) {
            app(SchoolQuota::class)->pastikanCukup($lembaga, 1);
        }
    }
}
