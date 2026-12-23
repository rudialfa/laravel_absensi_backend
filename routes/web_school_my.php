<?php

/*
| W8b: menu web guru, staf, musyrif ("Tugas Saya"): mengajar, wali kelas, absen saya.
| Dimuat dari routes/web_tenant.php: prefix /sekolah/saya, nama school.web.my.*,
| middleware tenant.web:school,guru,staf,musyrif + SchoolWeb. Hak per data (wali kelas, pengampu) diperiksa API yang sama dengan aplikasi HP.
*/

use App\Http\Controllers\Web\School\MyController;
use Illuminate\Support\Facades\Route;

// Mengajar
Route::get('mengajar', [MyController::class, 'teaching'])->name('teaching');
Route::post('mengajar/buka', [MyController::class, 'open'])->middleware('throttle:60,1')->name('teaching.open');
Route::post('mengajar/kosong', [MyController::class, 'markEmpty'])->middleware('throttle:30,1')->name('teaching.empty');
Route::get('mengajar/{id}', [MyController::class, 'session'])->whereNumber('id')->name('teaching.show');
Route::put('mengajar/{id}/hadir', [MyController::class, 'saveAttendance'])->whereNumber('id')->name('teaching.attendance');
Route::put('mengajar/{id}/jurnal', [MyController::class, 'journal'])->whereNumber('id')->name('teaching.journal');

// Wali kelas & siswa
Route::get('wali-kelas', [MyController::class, 'homeroom'])->name('homeroom');
Route::get('wali-kelas/izin', [MyController::class, 'leaves'])->name('homeroom.leaves');
Route::post('wali-kelas/izin/{id}/putuskan', [MyController::class, 'decideLeave'])->whereNumber('id')->name('homeroom.leaves.decide');
Route::get('siswa/{id}', [MyController::class, 'student'])->whereNumber('id')->name('students.show');
Route::post('siswa/{id}/izin', [MyController::class, 'recordLeave'])->whereNumber('id')->middleware('throttle:30,1')->name('students.leave');
Route::post('siswa/{id}/poin', [MyController::class, 'recordPoint'])->whereNumber('id')->middleware('throttle:60,1')->name('students.point');

// Absen saya
Route::get('absen', [MyController::class, 'attendance'])->name('attendance');
Route::post('absen/izin', [MyController::class, 'submitLeave'])->middleware('throttle:20,1')->name('attendance.leave');
Route::post('absen/izin/{id}/batal', [MyController::class, 'cancelLeave'])->whereNumber('id')->name('attendance.leave.cancel');
