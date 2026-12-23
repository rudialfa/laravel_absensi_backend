<?php

/*
| W7a: web admin sekolah - jadwal pelajaran & mata pelajaran, impor jadwal, jurnal mengajar, kenaikan kelas.
| Dimuat dari routes/web_tenant.php di dalam grup /sekolah (nama school.web.*, middleware tenant.web:school,admin,kepsek + SchoolWeb).
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\PromotionController;
use App\Http\Controllers\Web\School\ScheduleController;
use Illuminate\Support\Facades\Route;

// Jadwal pelajaran
Route::get('jadwal', [ScheduleController::class, 'index'])->name('schedules.index');
Route::post('jadwal', [ScheduleController::class, 'store'])->middleware('throttle:60,1')->name('schedules.store');
Route::get('jadwal/unduh', [ScheduleController::class, 'export'])->middleware('throttle:30,1')->name('schedules.export');
Route::get('jadwal/impor', [ScheduleController::class, 'importForm'])->name('schedules.import');
Route::post('jadwal/impor', [ScheduleController::class, 'import'])->middleware('throttle:10,1')->name('schedules.import.run');
Route::get('jadwal/impor/template', [ScheduleController::class, 'template'])->name('schedules.template');
Route::get('jadwal/mapel', [ScheduleController::class, 'subjects'])->name('schedules.subjects');
Route::post('jadwal/mapel', [ScheduleController::class, 'storeSubject'])->name('schedules.subjects.store');
Route::put('jadwal/mapel/{id}', [ScheduleController::class, 'updateSubject'])->whereNumber('id')->name('schedules.subjects.update');
Route::get('jadwal/jurnal', [ScheduleController::class, 'journal'])->name('schedules.journal');
Route::get('jadwal/jurnal/unduh', [ScheduleController::class, 'journalExport'])->middleware('throttle:30,1')->name('schedules.journal.export');
Route::get('jadwal/{id}/ubah', [ScheduleController::class, 'edit'])->whereNumber('id')->name('schedules.edit');
Route::put('jadwal/{id}', [ScheduleController::class, 'update'])->whereNumber('id')->name('schedules.update');
Route::delete('jadwal/{id}', [ScheduleController::class, 'destroy'])->whereNumber('id')->name('schedules.destroy');

// Kenaikan kelas
Route::get('kelas/kenaikan', [PromotionController::class, 'index'])->name('classes.promotion');
Route::post('kelas/kenaikan', [PromotionController::class, 'run'])->middleware('throttle:20,1')->name('classes.promotion.run');
