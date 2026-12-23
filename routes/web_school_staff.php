<?php

/*
| W8a: web admin sekolah - data guru & staf (akun, biodata, peran), kartu RFID pegawai, jadwal kerja.
| Dimuat dari routes/web_tenant.php di dalam grup /sekolah (nama school.web.*, middleware tenant.web:school,admin,kepsek + SchoolWeb).
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\StaffController;
use Illuminate\Support\Facades\Route;

Route::get('guru-staf', [StaffController::class, 'index'])->name('staff.index');
Route::get('guru-staf/unduh', [StaffController::class, 'export'])->middleware('throttle:30,1')->name('staff.export');
Route::get('guru-staf/tambah', [StaffController::class, 'create'])->name('staff.create');
Route::post('guru-staf', [StaffController::class, 'store'])->middleware('throttle:30,1')->name('staff.store');
Route::get('guru-staf/{id}', [StaffController::class, 'show'])->whereNumber('id')->name('staff.show');
Route::get('guru-staf/{id}/ubah', [StaffController::class, 'edit'])->whereNumber('id')->name('staff.edit');
Route::put('guru-staf/{id}', [StaffController::class, 'update'])->whereNumber('id')->name('staff.update');
Route::post('guru-staf/{id}/nonaktifkan', [StaffController::class, 'deactivate'])->whereNumber('id')->name('staff.deactivate');
Route::post('guru-staf/{id}/aktifkan', [StaffController::class, 'activate'])->whereNumber('id')->name('staff.activate');
Route::post('guru-staf/{id}/reset-password', [StaffController::class, 'resetPassword'])->whereNumber('id')->middleware('throttle:10,1')->name('staff.reset-password');
Route::post('guru-staf/{id}/kartu', [StaffController::class, 'card'])->whereNumber('id')->middleware('throttle:60,1')->name('staff.card');
Route::put('guru-staf/{id}/jadwal-kerja', [StaffController::class, 'schedule'])->whereNumber('id')->name('staff.schedule');
