<?php

/*
| W4: web admin sekolah - data siswa, kelas & tahun ajaran, wali murid, kartu RFID.
| Dimuat dari routes/web_tenant.php di dalam grup:
|   prefix /sekolah, nama school.web.*, middleware web, auth, active, tenant.web:school,admin,kepsek, SchoolWeb
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\CardController;
use App\Http\Controllers\Web\School\ClassController;
use App\Http\Controllers\Web\School\GuardianController;
use App\Http\Controllers\Web\School\StudentController;
use Illuminate\Support\Facades\Route;

// Siswa
Route::get('siswa', [StudentController::class, 'index'])->name('students.index');
Route::get('siswa/unduh', [StudentController::class, 'export'])->middleware('throttle:30,1')->name('students.export');
Route::post('siswa/pindah-kelas', [StudentController::class, 'bulkMove'])->middleware('throttle:20,1')->name('students.bulk-move');
Route::get('siswa/tambah', [StudentController::class, 'create'])->name('students.create');
Route::post('siswa', [StudentController::class, 'store'])->name('students.store');
Route::get('siswa/impor', [StudentController::class, 'importForm'])->name('students.import');
Route::post('siswa/impor', [StudentController::class, 'import'])->middleware('throttle:10,1')->name('students.import.run');
Route::get('siswa/impor/template', [StudentController::class, 'template'])->name('students.template');
Route::get('siswa/{id}', [StudentController::class, 'show'])->whereNumber('id')->name('students.show');
Route::get('siswa/{id}/ubah', [StudentController::class, 'edit'])->whereNumber('id')->name('students.edit');
Route::put('siswa/{id}', [StudentController::class, 'update'])->whereNumber('id')->name('students.update');
Route::post('siswa/{id}/pindah-kelas', [StudentController::class, 'move'])->whereNumber('id')->name('students.move');
Route::post('siswa/{id}/keluar', [StudentController::class, 'leave'])->whereNumber('id')->name('students.leave');
Route::post('siswa/{id}/aktifkan', [StudentController::class, 'reactivate'])->whereNumber('id')->name('students.reactivate');
Route::post('siswa/{id}/wali', [StudentController::class, 'storeGuardian'])->whereNumber('id')->name('students.guardians.store');
Route::delete('siswa/{id}/wali/{guardianId}', [StudentController::class, 'detachGuardian'])->whereNumber('id')->whereNumber('guardianId')->name('students.guardians.detach');
Route::post('siswa/{id}/kartu', [StudentController::class, 'card'])->whereNumber('id')->name('students.card');

// Kelas, tahun ajaran & semester
Route::get('kelas', [ClassController::class, 'index'])->name('classes.index');
Route::get('kelas/tambah', [ClassController::class, 'create'])->name('classes.create');
Route::post('kelas', [ClassController::class, 'store'])->name('classes.store');
Route::get('kelas/tahun-ajaran', [ClassController::class, 'years'])->name('classes.years');
Route::post('kelas/tahun-ajaran', [ClassController::class, 'storeYear'])->name('classes.years.store');
Route::post('kelas/tahun-ajaran/{id}/aktifkan', [ClassController::class, 'activateYear'])->whereNumber('id')->name('classes.years.activate');
Route::post('kelas/semester', [ClassController::class, 'storeSemester'])->name('classes.semesters.store');
Route::post('kelas/semester/{id}/aktifkan', [ClassController::class, 'activateSemester'])->whereNumber('id')->name('classes.semesters.activate');
Route::get('kelas/{id}', [ClassController::class, 'show'])->whereNumber('id')->name('classes.show');
Route::get('kelas/{id}/ubah', [ClassController::class, 'edit'])->whereNumber('id')->name('classes.edit');
Route::put('kelas/{id}', [ClassController::class, 'update'])->whereNumber('id')->name('classes.update');
Route::get('kelas/{id}/unduh', [ClassController::class, 'export'])->whereNumber('id')->middleware('throttle:30,1')->name('classes.export');

// Wali murid
Route::get('wali', [GuardianController::class, 'index'])->name('guardians.index');
Route::get('wali/unduh', [GuardianController::class, 'export'])->middleware('throttle:30,1')->name('guardians.export');
Route::post('wali/kode-massal', [GuardianController::class, 'codes'])->middleware('throttle:5,1')->name('guardians.codes');
Route::get('wali/{id}', [GuardianController::class, 'show'])->whereNumber('id')->name('guardians.show');
Route::put('wali/{id}', [GuardianController::class, 'update'])->whereNumber('id')->name('guardians.update');
Route::post('wali/{id}/kode', [GuardianController::class, 'code'])->whereNumber('id')->middleware('throttle:20,1')->name('guardians.code');

// Kartu RFID
Route::get('kartu', [CardController::class, 'index'])->name('cards.index');
Route::get('kartu/unduh', [CardController::class, 'export'])->middleware('throttle:30,1')->name('cards.export');
Route::post('kartu/pasang', [CardController::class, 'assign'])->middleware('throttle:60,1')->name('cards.assign');
Route::post('kartu/{id}/nonaktifkan', [CardController::class, 'deactivate'])->whereNumber('id')->name('cards.deactivate');
