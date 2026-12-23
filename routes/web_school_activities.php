<?php

/*
| W7b: web admin sekolah - kegiatan (ekskul / ibadah / upacara / kajian / les) dan asrama.
| Dimuat dari routes/web_tenant.php di dalam grup /sekolah (nama school.web.*, middleware tenant.web:school,admin,kepsek + SchoolWeb).
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\ActivityController;
use App\Http\Controllers\Web\School\BoardingController;
use Illuminate\Support\Facades\Route;

// Kegiatan
Route::get('kegiatan', [ActivityController::class, 'index'])->name('activities.index');
Route::post('kegiatan', [ActivityController::class, 'store'])->name('activities.store');
Route::get('kegiatan/rekap', [ActivityController::class, 'recap'])->name('activities.recap');
Route::get('kegiatan/rekap/unduh', [ActivityController::class, 'recapExport'])->middleware('throttle:30,1')->name('activities.recap.export');
Route::delete('kegiatan/jadwal/{scheduleId}', [ActivityController::class, 'destroySchedule'])->whereNumber('scheduleId')->name('activities.schedules.destroy');
Route::get('kegiatan/{id}', [ActivityController::class, 'show'])->whereNumber('id')->name('activities.show');
Route::put('kegiatan/{id}', [ActivityController::class, 'update'])->whereNumber('id')->name('activities.update');
Route::post('kegiatan/{id}/jadwal', [ActivityController::class, 'storeSchedule'])->whereNumber('id')->name('activities.schedules.store');
Route::post('kegiatan/{id}/anggota', [ActivityController::class, 'storeMembers'])->whereNumber('id')->name('activities.members.store');
Route::delete('kegiatan/{id}/anggota/{studentId}', [ActivityController::class, 'destroyMember'])->whereNumber(['id', 'studentId'])->name('activities.members.destroy');
Route::post('kegiatan/{id}/kelas', [ActivityController::class, 'storeClass'])->whereNumber('id')->name('activities.classes.store');
Route::delete('kegiatan/{id}/kelas/{classId}', [ActivityController::class, 'destroyClass'])->whereNumber(['id', 'classId'])->name('activities.classes.destroy');
Route::post('kegiatan/{id}/alat', [ActivityController::class, 'storeDevice'])->whereNumber('id')->name('activities.devices.store');
Route::delete('kegiatan/{id}/alat/{deviceId}', [ActivityController::class, 'destroyDevice'])->whereNumber(['id', 'deviceId'])->name('activities.devices.destroy');
Route::get('kegiatan/{id}/kehadiran', [ActivityController::class, 'attendance'])->whereNumber('id')->name('activities.attendance');
Route::put('kegiatan/{id}/kehadiran', [ActivityController::class, 'saveAttendance'])->whereNumber('id')->name('activities.attendance.save');

// Asrama
Route::get('asrama', [BoardingController::class, 'index'])->name('boarding.index');
Route::post('asrama', [BoardingController::class, 'store'])->name('boarding.store');
Route::get('asrama/di-luar', [BoardingController::class, 'outside'])->name('boarding.outside');
Route::post('asrama/gerak', [BoardingController::class, 'storeMovement'])->middleware('throttle:60,1')->name('boarding.movements.store');
Route::get('asrama/rekap', [BoardingController::class, 'recap'])->name('boarding.recap');
Route::get('asrama/rekap/unduh', [BoardingController::class, 'recapExport'])->middleware('throttle:30,1')->name('boarding.recap.export');
Route::put('asrama/kamar/{roomId}', [BoardingController::class, 'updateRoom'])->whereNumber('roomId')->name('boarding.rooms.update');
Route::post('asrama/penghuni/{studentId}/keluar', [BoardingController::class, 'releaseResident'])->whereNumber('studentId')->name('boarding.residents.release');
Route::get('asrama/{id}', [BoardingController::class, 'show'])->whereNumber('id')->name('boarding.show');
Route::put('asrama/{id}', [BoardingController::class, 'update'])->whereNumber('id')->name('boarding.update');
Route::post('asrama/{id}/kamar', [BoardingController::class, 'storeRoom'])->whereNumber('id')->name('boarding.rooms.store');
Route::post('asrama/{id}/penghuni', [BoardingController::class, 'storeResident'])->whereNumber('id')->name('boarding.residents.store');
