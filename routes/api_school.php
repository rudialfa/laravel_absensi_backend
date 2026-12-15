<?php

/*
|--------------------------------------------------------------------------
| API SEKOLAH (tahap S4a) - admin & kepala sekolah
|--------------------------------------------------------------------------
| Dimuat oleh App\Providers\SchoolServiceProvider dengan:
|   prefix     : api/school/v1
|   middleware : api, auth:sanctum, school.api:admin,kepsek
| Kepsek hanya bisa melihat; semua perubahan khusus admin (dicek di controller).
*/

use App\Http\Controllers\Api\School\SchoolAcademicController;
use App\Http\Controllers\Api\School\SchoolGuardianController;
use App\Http\Controllers\Api\School\SchoolHolidayController;
use App\Http\Controllers\Api\School\SchoolMeController;
use App\Http\Controllers\Api\School\SchoolRfidController;
use App\Http\Controllers\Api\School\SchoolStaffController;
use App\Http\Controllers\Api\School\SchoolStudentController;
use App\Http\Controllers\Api\School\SchoolUnitController;
use Illuminate\Support\Facades\Route;

Route::name('school.')->group(function () {
    Route::get('me', [SchoolMeController::class, 'show'])->name('me');

    // Unit & aturan jam
    Route::get('units', [SchoolUnitController::class, 'index'])->name('units.index');
    Route::get('units/{id}', [SchoolUnitController::class, 'show'])->whereNumber('id')->name('units.show');
    Route::put('units/{id}', [SchoolUnitController::class, 'update'])->whereNumber('id')->name('units.update');
    Route::get('units/{id}/hour-rules', [SchoolUnitController::class, 'hourRules'])->whereNumber('id')->name('hour-rules.index');
    Route::post('hour-rules', [SchoolUnitController::class, 'storeHourRule'])->name('hour-rules.store');
    Route::put('hour-rules/{id}', [SchoolUnitController::class, 'updateHourRule'])->whereNumber('id')->name('hour-rules.update');
    Route::delete('hour-rules/{id}', [SchoolUnitController::class, 'destroyHourRule'])->whereNumber('id')->name('hour-rules.destroy');

    // Tahun ajaran, semester, shift, kelas
    Route::get('academic-years', [SchoolAcademicController::class, 'years'])->name('years.index');
    Route::post('academic-years', [SchoolAcademicController::class, 'storeYear'])->name('years.store');
    Route::post('academic-years/{id}/activate', [SchoolAcademicController::class, 'activateYear'])->whereNumber('id')->name('years.activate');
    Route::post('semesters', [SchoolAcademicController::class, 'storeSemester'])->name('semesters.store');
    Route::post('semesters/{id}/activate', [SchoolAcademicController::class, 'activateSemester'])->whereNumber('id')->name('semesters.activate');
    Route::get('shifts', [SchoolAcademicController::class, 'shifts'])->name('shifts.index');
    Route::post('shifts', [SchoolAcademicController::class, 'storeShift'])->name('shifts.store');
    Route::put('shifts/{id}', [SchoolAcademicController::class, 'updateShift'])->whereNumber('id')->name('shifts.update');
    Route::delete('shifts/{id}', [SchoolAcademicController::class, 'destroyShift'])->whereNumber('id')->name('shifts.destroy');
    Route::get('classes', [SchoolAcademicController::class, 'classes'])->name('classes.index');
    Route::post('classes', [SchoolAcademicController::class, 'storeClass'])->name('classes.store');
    Route::get('classes/{id}', [SchoolAcademicController::class, 'showClass'])->whereNumber('id')->name('classes.show');
    Route::put('classes/{id}', [SchoolAcademicController::class, 'updateClass'])->whereNumber('id')->name('classes.update');

    // Siswa
    Route::get('students/import-template', [SchoolStudentController::class, 'template'])->name('students.template');
    Route::post('students/import', [SchoolStudentController::class, 'import'])->middleware('throttle:10,1')->name('students.import');
    Route::get('students', [SchoolStudentController::class, 'index'])->name('students.index');
    Route::post('students', [SchoolStudentController::class, 'store'])->name('students.store');
    Route::get('students/{id}', [SchoolStudentController::class, 'show'])->whereNumber('id')->name('students.show');
    Route::put('students/{id}', [SchoolStudentController::class, 'update'])->whereNumber('id')->name('students.update');
    Route::post('students/{id}/move-class', [SchoolStudentController::class, 'moveClass'])->whereNumber('id')->name('students.move-class');
    Route::post('students/{id}/leave', [SchoolStudentController::class, 'leave'])->whereNumber('id')->name('students.leave');
    Route::post('students/{id}/reactivate', [SchoolStudentController::class, 'reactivate'])->whereNumber('id')->name('students.reactivate');

    // Wali murid
    Route::get('students/{id}/guardians', [SchoolGuardianController::class, 'index'])->whereNumber('id')->name('guardians.index');
    Route::post('students/{id}/guardians', [SchoolGuardianController::class, 'store'])->whereNumber('id')->name('guardians.store');
    Route::delete('students/{id}/guardians/{guardianId}', [SchoolGuardianController::class, 'detach'])->whereNumber('id')->whereNumber('guardianId')->name('guardians.detach');
    Route::put('guardians/{id}', [SchoolGuardianController::class, 'update'])->whereNumber('id')->name('guardians.update');
    Route::post('guardians/{id}/activation-code', [SchoolGuardianController::class, 'activationCode'])->whereNumber('id')->middleware('throttle:20,1')->name('guardians.activation-code');

    // Pegawai
    Route::get('staff', [SchoolStaffController::class, 'index'])->name('staff.index');
    Route::post('staff', [SchoolStaffController::class, 'store'])->name('staff.store');
    Route::get('staff/{userId}', [SchoolStaffController::class, 'show'])->whereNumber('userId')->name('staff.show');
    Route::put('staff/{userId}', [SchoolStaffController::class, 'update'])->whereNumber('userId')->name('staff.update');
    Route::post('staff/{userId}/deactivate', [SchoolStaffController::class, 'deactivate'])->whereNumber('userId')->name('staff.deactivate');
    Route::post('staff/{userId}/activate', [SchoolStaffController::class, 'activate'])->whereNumber('userId')->name('staff.activate');
    Route::post('staff/{userId}/reset-password', [SchoolStaffController::class, 'resetPassword'])->whereNumber('userId')->middleware('throttle:10,1')->name('staff.reset-password');

    // Kartu RFID
    Route::get('cards', [SchoolRfidController::class, 'index'])->name('cards.index');
    Route::post('students/{id}/card', [SchoolRfidController::class, 'assignStudent'])->whereNumber('id')->name('cards.assign-student');
    Route::post('staff/{userId}/card', [SchoolRfidController::class, 'assignStaff'])->whereNumber('userId')->name('cards.assign-staff');
    Route::post('cards/{id}/deactivate', [SchoolRfidController::class, 'deactivate'])->whereNumber('id')->name('cards.deactivate');

    // Hari libur
    Route::get('holidays', [SchoolHolidayController::class, 'index'])->name('holidays.index');
    Route::post('holidays', [SchoolHolidayController::class, 'store'])->name('holidays.store');
    Route::put('holidays/{id}', [SchoolHolidayController::class, 'update'])->whereNumber('id')->name('holidays.update');
    Route::delete('holidays/{id}', [SchoolHolidayController::class, 'destroy'])->whereNumber('id')->name('holidays.destroy');
});
