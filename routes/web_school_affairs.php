<?php

/*
| W6: web admin sekolah - izin (siswa, guru & staf, asrama), pengumuman ke wali, poin pelanggaran & prestasi.
| Dimuat dari routes/web_tenant.php di dalam grup /sekolah (nama school.web.*, middleware tenant.web:school,admin,kepsek + SchoolWeb).
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\AnnouncementController;
use App\Http\Controllers\Web\School\PermissionController;
use App\Http\Controllers\Web\School\PointController;
use Illuminate\Support\Facades\Route;

// Izin
Route::get('izin', [PermissionController::class, 'index'])->name('permissions.index');
Route::post('izin/siswa', [PermissionController::class, 'recordStudent'])->middleware('throttle:30,1')->name('permissions.students.record');
Route::post('izin/siswa/{id}/putuskan', [PermissionController::class, 'decideStudent'])->whereNumber('id')->name('permissions.students.decide');
Route::post('izin/siswa/{id}/batalkan', [PermissionController::class, 'cancelStudent'])->whereNumber('id')->name('permissions.students.cancel');
Route::post('izin/pegawai/{id}/putuskan', [PermissionController::class, 'decideStaff'])->whereNumber('id')->name('permissions.staff.decide');
Route::post('izin/pegawai/{id}/batalkan', [PermissionController::class, 'cancelStaff'])->whereNumber('id')->name('permissions.staff.cancel');
Route::post('izin/asrama/{id}/putuskan', [PermissionController::class, 'decideBoarding'])->whereNumber('id')->name('permissions.boarding.decide');
Route::post('izin/asrama/{id}/batalkan', [PermissionController::class, 'cancelBoarding'])->whereNumber('id')->name('permissions.boarding.cancel');

// Pengumuman
Route::get('pengumuman', [AnnouncementController::class, 'index'])->name('announcements.index');
Route::get('pengumuman/tambah', [AnnouncementController::class, 'create'])->name('announcements.create');
Route::post('pengumuman', [AnnouncementController::class, 'store'])->middleware('throttle:20,1')->name('announcements.store');
Route::get('pengumuman/{id}', [AnnouncementController::class, 'show'])->whereNumber('id')->name('announcements.show');
Route::post('pengumuman/{id}/terbitkan', [AnnouncementController::class, 'publish'])->whereNumber('id')->middleware('throttle:20,1')->name('announcements.publish');
Route::post('pengumuman/{id}/batalkan', [AnnouncementController::class, 'cancel'])->whereNumber('id')->name('announcements.cancel');

// Poin
Route::get('poin', [PointController::class, 'index'])->name('points.index');
Route::get('poin/unduh', [PointController::class, 'export'])->middleware('throttle:30,1')->name('points.export');
Route::post('poin/peringatan/{id}/tangani', [PointController::class, 'handleAlert'])->whereNumber('id')->name('points.alerts.handle');
Route::get('poin/siswa/{id}', [PointController::class, 'student'])->whereNumber('id')->name('points.student');
Route::post('poin/siswa/{id}', [PointController::class, 'record'])->whereNumber('id')->middleware('throttle:60,1')->name('points.record');
Route::post('poin/{pointId}/batal', [PointController::class, 'void'])->whereNumber('pointId')->name('points.void');
Route::get('poin/jenis', [PointController::class, 'types'])->name('points.types');
Route::post('poin/bawaan', [PointController::class, 'defaults'])->name('points.defaults');
Route::post('poin/jenis', [PointController::class, 'storeType'])->name('points.types.store');
Route::put('poin/jenis/{id}', [PointController::class, 'updateType'])->whereNumber('id')->name('points.types.update');
Route::post('poin/ambang', [PointController::class, 'storeThreshold'])->name('points.thresholds.store');
Route::put('poin/ambang/{id}', [PointController::class, 'updateThreshold'])->whereNumber('id')->name('points.thresholds.update');
Route::delete('poin/ambang/{id}', [PointController::class, 'destroyThreshold'])->whereNumber('id')->name('points.thresholds.destroy');
Route::post('poin/sinkron', [PointController::class, 'sync'])->middleware('throttle:6,1')->name('points.sync');
