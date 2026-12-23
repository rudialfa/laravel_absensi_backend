<?php

/*
| W9a: web ustadz pondok (/pondok/...): data santri, absensi santri, izin santri, mutaba'ah.
| Dimuat dari routes/web_tenant.php: prefix /pondok, nama pondok.web.*, middleware active + tenant.web:pesantren,ustadz.
| Simpan / ubah memakai controller API ustadz yang sama dengan aplikasi HP.
*/

use App\Http\Controllers\Web\Pondok\PondokAttendanceController;
use App\Http\Controllers\Web\Pondok\PondokMutabaahController;
use App\Http\Controllers\Web\Pondok\PondokPermissionController;
use App\Http\Controllers\Web\Pondok\PondokSantriController;
use Illuminate\Support\Facades\Route;

// Data santri
Route::get('santri', [PondokSantriController::class, 'index'])->name('santri.index');
Route::get('santri/unduh', [PondokSantriController::class, 'export'])->name('santri.export');
Route::get('santri/tambah', [PondokSantriController::class, 'create'])->name('santri.create');
Route::post('santri', [PondokSantriController::class, 'store'])->middleware('throttle:30,1')->name('santri.store');
Route::get('santri/{id}', [PondokSantriController::class, 'show'])->whereNumber('id')->name('santri.show');
Route::get('santri/{id}/ubah', [PondokSantriController::class, 'edit'])->whereNumber('id')->name('santri.edit');
Route::put('santri/{id}', [PondokSantriController::class, 'update'])->whereNumber('id')->name('santri.update');
Route::post('santri/{id}/reset-password', [PondokSantriController::class, 'resetPassword'])->whereNumber('id')->middleware('throttle:20,1')->name('santri.reset-password');
Route::delete('santri/{id}', [PondokSantriController::class, 'destroy'])->whereNumber('id')->name('santri.destroy');
Route::get('santri/{id}/absensi', [PondokSantriController::class, 'attendance'])->whereNumber('id')->name('santri.attendance');
Route::get('santri/{id}/absensi/pdf', [PondokSantriController::class, 'attendancePdf'])->whereNumber('id')->name('santri.attendance.pdf');

// Absensi santri
Route::get('absensi', [PondokAttendanceController::class, 'index'])->name('attendance.index');
Route::get('absensi/unduh', [PondokAttendanceController::class, 'export'])->name('attendance.export');
Route::get('absensi/rekap', [PondokAttendanceController::class, 'recap'])->name('attendance.recap');
Route::get('absensi/rekap/unduh', [PondokAttendanceController::class, 'recapExport'])->name('attendance.recap.export');
Route::get('absensi/rekap/pdf', [PondokAttendanceController::class, 'recapPdf'])->name('attendance.recap.pdf');

// Izin santri
Route::get('izin', [PondokPermissionController::class, 'index'])->name('permissions.index');
Route::post('izin/{id}/putuskan', [PondokPermissionController::class, 'decide'])->whereNumber('id')->name('permissions.decide');
Route::get('izin/pdf', [PondokPermissionController::class, 'pdf'])->name('permissions.pdf');

// Mutaba'ah (kartu prestasi ngaji)
Route::get('mutabaah', [PondokMutabaahController::class, 'index'])->name('mutabaah.index');
Route::get('mutabaah/unduh', [PondokMutabaahController::class, 'export'])->name('mutabaah.export');
Route::get('mutabaah/catat', [PondokMutabaahController::class, 'create'])->name('mutabaah.create');
Route::post('mutabaah', [PondokMutabaahController::class, 'store'])->middleware('throttle:120,1')->name('mutabaah.store');
Route::get('mutabaah/{id}/ubah', [PondokMutabaahController::class, 'edit'])->whereNumber('id')->name('mutabaah.edit');
Route::put('mutabaah/{id}', [PondokMutabaahController::class, 'update'])->whereNumber('id')->name('mutabaah.update');
Route::delete('mutabaah/{id}', [PondokMutabaahController::class, 'destroy'])->whereNumber('id')->name('mutabaah.destroy');
Route::post('mutabaah/{id}/paraf', [PondokMutabaahController::class, 'sign'])->whereNumber('id')->name('mutabaah.sign');
Route::post('mutabaah/paraf-semua', [PondokMutabaahController::class, 'signAll'])->name('mutabaah.sign-all');
Route::get('mutabaah/santri/{santriId}', [PondokMutabaahController::class, 'card'])->whereNumber('santriId')->name('mutabaah.card');
Route::get('mutabaah/rekap', [PondokMutabaahController::class, 'rekap'])->name('mutabaah.rekap');
