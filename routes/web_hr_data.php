<?php

use App\Http\Controllers\Web\Hr\HrEmployeeController;
use App\Http\Controllers\Web\Hr\HrHolidayController;
use App\Http\Controllers\Web\Hr\HrScheduleController;
use App\Http\Controllers\Web\Hr\HrShiftController;
use Illuminate\Support\Facades\Route;

// W2: data karyawan, shift & grup shift, jadwal, hari libur (di dalam grup /hr dari routes/web_hr.php)
Route::prefix('karyawan')->name('hr.employees.')->controller(HrEmployeeController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/unduh', 'export')->name('export');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
    Route::post('/{id}/shift-khusus', 'overrideStore')->whereNumber('id')->name('override.store');
    Route::post('/shift-khusus/{id}/batal', 'overrideCancel')->whereNumber('id')->name('override.cancel');
});

Route::prefix('shift')->name('hr.shifts.')->controller(HrShiftController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::post('/{id}/default', 'setDefault')->whereNumber('id')->name('default');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');

    Route::post('/grup', 'groupStore')->name('groups.store');
    Route::get('/grup/{id}', 'groupShow')->whereNumber('id')->name('groups.show');
    Route::put('/grup/{id}', 'groupUpdate')->whereNumber('id')->name('groups.update');
    Route::delete('/grup/{id}', 'groupDestroy')->whereNumber('id')->name('groups.destroy');
    Route::post('/grup/{id}/anggota', 'attach')->whereNumber('id')->name('groups.attach');
    Route::delete('/grup/{id}/anggota/{userId}', 'detach')->whereNumber('id')->whereNumber('userId')->name('groups.detach');
    Route::post('/grup/{id}/jadwal', 'assignmentStore')->whereNumber('id')->name('groups.assignments.store');
    Route::get('/jadwal-grup/{id}/ubah', 'assignmentEdit')->whereNumber('id')->name('groups.assignments.edit');
    Route::put('/jadwal-grup/{id}', 'assignmentUpdate')->whereNumber('id')->name('groups.assignments.update');
    Route::delete('/jadwal-grup/{id}', 'assignmentDestroy')->whereNumber('id')->name('groups.assignments.destroy');
});

Route::prefix('jadwal')->name('hr.schedules.')->controller(HrScheduleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/tambah', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::post('/{id}/status', 'status')->whereNumber('id')->name('status');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    Route::post('/{id}/peserta', 'participantStore')->whereNumber('id')->name('participants.store');
    Route::delete('/{id}/peserta/{userId}', 'participantDestroy')->whereNumber('id')->whereNumber('userId')->name('participants.destroy');
});

Route::prefix('libur')->name('hr.holidays.')->controller(HrHolidayController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}/ubah', 'edit')->whereNumber('id')->name('edit');
    Route::put('/{id}', 'update')->whereNumber('id')->name('update');
    Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    Route::post('/{id}/kirim', 'notify')->whereNumber('id')->name('notify');
});
