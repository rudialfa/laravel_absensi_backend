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
