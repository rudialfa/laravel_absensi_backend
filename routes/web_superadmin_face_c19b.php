<?php

use App\Http\Controllers\Web\SuperAdmin\SuperAdminKesiapanWajahController;
use Illuminate\Support\Facades\Route;

// C19b: kesiapan mematikan FACE_LEGACY_EMBEDDING (superadmin)
Route::get('/', [SuperAdminKesiapanWajahController::class, 'index'])->name('index');
