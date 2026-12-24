<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** C12a: tandai absen dengan wajah yang dicocokkan di server (santri oleh ustadz, karyawan oleh HR). */
class FaceMatchC12aServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->prefix('api')->group(base_path('routes/api_face_c12a.php'));
        }
    }
}
