<?php

use App\Http\Controllers\Api\School\Staff\StaffSelfController;
use App\Http\Controllers\Api\School\Staff\StaffStudentController;
use App\Http\Controllers\Api\School\Staff\StaffSupervisorController;
use App\Http\Controllers\Api\School\Staff\StaffTeachingController;
use Illuminate\Support\Facades\Route;

/*
| API guru & pegawai sekolah (tahap S4d)  ->  /api/school/v1/my/...
| Dimuat oleh App\Providers\SchoolServiceProvider dengan middleware:
|   api, auth:sanctum, school.api:admin,kepsek,guru,staf,musyrif
| Login memakai /api/auth/login yang sudah ada; token FCM HP memakai /api/auth/update-fcm-token yang sudah ada.
| Kotak masuk notifikasi: GET /api/notifications (umum).
*/

Route::name('school.my.')->group(function () {
    // data diri
    Route::get('profile', [StaffSelfController::class, 'profile'])->name('profile');
    Route::get('attendance/today', [StaffSelfController::class, 'today'])->name('attendance.today');
    Route::get('attendance', [StaffSelfController::class, 'attendance'])->name('attendance');
    Route::get('leaves', [StaffSelfController::class, 'leaves'])->name('leaves');
    Route::post('leaves', [StaffSelfController::class, 'submitLeave'])->name('leaves.store');
    Route::post('leaves/{id}/cancel', [StaffSelfController::class, 'cancelLeave'])->whereNumber('id')->name('leaves.cancel');

    // mengajar
    Route::get('schedule', [StaffTeachingController::class, 'schedule'])->name('schedule');
    Route::post('lessons/open', [StaffTeachingController::class, 'open'])->name('lessons.open');
    Route::post('lessons/empty', [StaffTeachingController::class, 'markEmpty'])->name('lessons.empty');
    Route::get('lessons', [StaffTeachingController::class, 'index'])->name('lessons');
    Route::get('lessons/{id}', [StaffTeachingController::class, 'show'])->whereNumber('id')->name('lessons.show');
    Route::put('lessons/{id}/attendance', [StaffTeachingController::class, 'attendance'])->whereNumber('id')->name('lessons.attendance');
    Route::put('lessons/{id}/journal', [StaffTeachingController::class, 'journal'])->whereNumber('id')->name('lessons.journal');

    // wali kelas & siswa
    Route::get('homeroom', [StaffStudentController::class, 'homeroom'])->name('homeroom');
    Route::get('classes/{classId}/attendance', [StaffStudentController::class, 'classAttendance'])->whereNumber('classId')->name('classes.attendance');
    Route::get('students/{id}', [StaffStudentController::class, 'student'])->whereNumber('id')->name('students.show');
    Route::get('student-leaves', [StaffStudentController::class, 'leaves'])->name('student-leaves');
    Route::post('student-leaves/{id}/decide', [StaffStudentController::class, 'decideLeave'])->whereNumber('id')->name('student-leaves.decide');
    Route::post('students/{studentId}/leaves', [StaffStudentController::class, 'recordLeave'])->whereNumber('studentId')->name('students.leaves');
    Route::get('violation-types', [StaffStudentController::class, 'violationTypes'])->name('violation-types');
    Route::post('students/{studentId}/points', [StaffStudentController::class, 'recordPoint'])->whereNumber('studentId')->name('students.points');

    // pembina kegiatan & pengasuh asrama
    Route::get('activities', [StaffSupervisorController::class, 'activities'])->name('activities');
    Route::get('activities/{id}/attendance', [StaffSupervisorController::class, 'activityAttendance'])->whereNumber('id')->name('activities.attendance');
    Route::put('activities/{id}/attendance', [StaffSupervisorController::class, 'setActivityAttendance'])->whereNumber('id')->name('activities.attendance.set');
    Route::get('boarding-leaves', [StaffSupervisorController::class, 'boardingLeaves'])->name('boarding-leaves');
    Route::post('boarding-leaves/{id}/decide', [StaffSupervisorController::class, 'decideBoardingLeave'])->whereNumber('id')->name('boarding-leaves.decide');
    Route::get('dormitory/outside', [StaffSupervisorController::class, 'outside'])->name('dormitory.outside');
    Route::post('dormitory/movements', [StaffSupervisorController::class, 'movement'])->name('dormitory.movements');
});
