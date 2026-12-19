<?php

/*
|--------------------------------------------------------------------------
| API SEKOLAH (tahap S4a-1 s.d. S4a-3) - admin & kepala sekolah
|--------------------------------------------------------------------------
| Dimuat oleh App\Providers\SchoolServiceProvider dengan:
|   prefix     : api/school/v1
|   middleware : api, auth:sanctum, school.api:admin,kepsek
| Kepsek hanya bisa melihat; semua perubahan khusus admin (dicek di controller).
*/

use App\Http\Controllers\Api\School\SchoolActivityController;
use App\Http\Controllers\Api\School\SchoolAnnouncementController;
use App\Http\Controllers\Api\School\SchoolAcademicController;
use App\Http\Controllers\Api\School\SchoolAttendanceController;
use App\Http\Controllers\Api\School\SchoolDeviceController;
use App\Http\Controllers\Api\School\SchoolDormController;
use App\Http\Controllers\Api\School\SchoolGuardianController;
use App\Http\Controllers\Api\School\SchoolHolidayController;
use App\Http\Controllers\Api\School\SchoolLeaveController;
use App\Http\Controllers\Api\School\SchoolLessonController;
use App\Http\Controllers\Api\School\SchoolMeController;
use App\Http\Controllers\Api\School\SchoolPointController;
use App\Http\Controllers\Api\School\SchoolReportController;
use App\Http\Controllers\Api\School\SchoolRfidController;
use App\Http\Controllers\Api\School\SchoolStaffController;
use App\Http\Controllers\Api\School\SchoolStudentController;
use App\Http\Controllers\Api\School\SchoolUnitController;
use App\Http\Controllers\Api\School\SchoolWorkScheduleController;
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

    // ===== S4a-2 =====
    // Mata pelajaran & jadwal pelajaran
    Route::get('subjects', [SchoolLessonController::class, 'subjects'])->name('subjects.index');
    Route::post('subjects', [SchoolLessonController::class, 'storeSubject'])->name('subjects.store');
    Route::put('subjects/{id}', [SchoolLessonController::class, 'updateSubject'])->whereNumber('id')->name('subjects.update');
    Route::get('schedules/import-template', [SchoolLessonController::class, 'template'])->name('schedules.template');
    Route::post('schedules/import', [SchoolLessonController::class, 'import'])->middleware('throttle:10,1')->name('schedules.import');
    Route::get('schedules', [SchoolLessonController::class, 'schedules'])->name('schedules.index');
    Route::post('schedules', [SchoolLessonController::class, 'storeSchedule'])->name('schedules.store');
    Route::put('schedules/{id}', [SchoolLessonController::class, 'updateSchedule'])->whereNumber('id')->name('schedules.update');
    Route::delete('schedules/{id}', [SchoolLessonController::class, 'destroySchedule'])->whereNumber('id')->name('schedules.destroy');

    // Jadwal kerja pegawai
    Route::get('staff/{userId}/work-schedule', [SchoolWorkScheduleController::class, 'show'])->whereNumber('userId')->name('work-schedule.show');
    Route::put('staff/{userId}/work-schedule', [SchoolWorkScheduleController::class, 'update'])->whereNumber('userId')->name('work-schedule.update');

    // Kegiatan / ekskul
    Route::get('activities', [SchoolActivityController::class, 'index'])->name('activities.index');
    Route::post('activities', [SchoolActivityController::class, 'store'])->name('activities.store');
    Route::get('activities/{id}', [SchoolActivityController::class, 'show'])->whereNumber('id')->name('activities.show');
    Route::put('activities/{id}', [SchoolActivityController::class, 'update'])->whereNumber('id')->name('activities.update');
    Route::post('activities/{id}/schedules', [SchoolActivityController::class, 'storeSchedule'])->whereNumber('id')->name('activities.schedules.store');
    Route::put('activity-schedules/{scheduleId}', [SchoolActivityController::class, 'updateSchedule'])->whereNumber('scheduleId')->name('activities.schedules.update');
    Route::delete('activity-schedules/{scheduleId}', [SchoolActivityController::class, 'destroySchedule'])->whereNumber('scheduleId')->name('activities.schedules.destroy');
    Route::get('activities/{id}/members', [SchoolActivityController::class, 'members'])->whereNumber('id')->name('activities.members.index');
    Route::post('activities/{id}/members', [SchoolActivityController::class, 'addMembers'])->whereNumber('id')->name('activities.members.store');
    Route::delete('activities/{id}/members/{studentId}', [SchoolActivityController::class, 'removeMember'])->whereNumber('id')->whereNumber('studentId')->name('activities.members.destroy');
    Route::post('activities/{id}/classes', [SchoolActivityController::class, 'attachClass'])->whereNumber('id')->name('activities.classes.store');
    Route::delete('activities/{id}/classes/{classId}', [SchoolActivityController::class, 'detachClass'])->whereNumber('id')->whereNumber('classId')->name('activities.classes.destroy');
    Route::post('activities/{id}/devices', [SchoolActivityController::class, 'attachDevice'])->whereNumber('id')->name('activities.devices.store');
    Route::delete('activities/{id}/devices/{deviceId}', [SchoolActivityController::class, 'detachDevice'])->whereNumber('id')->whereNumber('deviceId')->name('activities.devices.destroy');

    // Asrama
    Route::get('dormitories', [SchoolDormController::class, 'index'])->name('dorms.index');
    Route::post('dormitories', [SchoolDormController::class, 'store'])->name('dorms.store');
    Route::put('dormitories/{id}', [SchoolDormController::class, 'update'])->whereNumber('id')->name('dorms.update');
    Route::post('dormitories/{id}/rooms', [SchoolDormController::class, 'storeRoom'])->whereNumber('id')->name('dorms.rooms.store');
    Route::put('dorm-rooms/{roomId}', [SchoolDormController::class, 'updateRoom'])->whereNumber('roomId')->name('dorms.rooms.update');
    Route::get('dormitories/{id}/residents', [SchoolDormController::class, 'residents'])->whereNumber('id')->name('dorms.residents');
    Route::post('students/{studentId}/dorm', [SchoolDormController::class, 'assign'])->whereNumber('studentId')->name('dorms.assign');
    Route::post('students/{studentId}/dorm/release', [SchoolDormController::class, 'release'])->whereNumber('studentId')->name('dorms.release');

    // Perangkat RFID (ESP32)
    Route::get('devices', [SchoolDeviceController::class, 'index'])->name('devices.index');
    Route::post('devices', [SchoolDeviceController::class, 'store'])->middleware('throttle:10,1')->name('devices.store');
    Route::get('devices/{id}', [SchoolDeviceController::class, 'show'])->whereNumber('id')->name('devices.show');
    Route::put('devices/{id}', [SchoolDeviceController::class, 'update'])->whereNumber('id')->name('devices.update');
    Route::post('devices/{id}/rotate-key', [SchoolDeviceController::class, 'rotateKey'])->whereNumber('id')->middleware('throttle:10,1')->name('devices.rotate-key');

    // ===== S4a-3 =====
    // Poin pelanggaran & prestasi
    Route::get('violation-types', [SchoolPointController::class, 'types'])->name('violation-types.index');
    Route::post('violation-types', [SchoolPointController::class, 'storeType'])->name('violation-types.store');
    Route::put('violation-types/{id}', [SchoolPointController::class, 'updateType'])->whereNumber('id')->name('violation-types.update');
    Route::get('point-thresholds', [SchoolPointController::class, 'thresholds'])->name('point-thresholds.index');
    Route::post('point-thresholds', [SchoolPointController::class, 'storeThreshold'])->name('point-thresholds.store');
    Route::put('point-thresholds/{id}', [SchoolPointController::class, 'updateThreshold'])->whereNumber('id')->name('point-thresholds.update');
    Route::delete('point-thresholds/{id}', [SchoolPointController::class, 'destroyThreshold'])->whereNumber('id')->name('point-thresholds.destroy');
    Route::get('students/{id}/points', [SchoolPointController::class, 'studentPoints'])->whereNumber('id')->name('points.student');
    Route::post('students/{id}/points', [SchoolPointController::class, 'record'])->whereNumber('id')->name('points.record');
    Route::post('points/{pointId}/void', [SchoolPointController::class, 'void'])->whereNumber('pointId')->name('points.void');
    Route::get('classes/{id}/points', [SchoolPointController::class, 'classPoints'])->whereNumber('id')->name('points.class');
    Route::get('point-alerts', [SchoolPointController::class, 'alerts'])->name('point-alerts.index');
    Route::post('point-alerts/{id}/handle', [SchoolPointController::class, 'handleAlert'])->whereNumber('id')->name('point-alerts.handle');
    Route::post('points/sync', [SchoolPointController::class, 'sync'])->middleware('throttle:6,1')->name('points.sync');

    // Pengumuman
    Route::get('announcements', [SchoolAnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('announcements', [SchoolAnnouncementController::class, 'store'])->name('announcements.store');
    Route::get('announcements/{id}', [SchoolAnnouncementController::class, 'show'])->whereNumber('id')->name('announcements.show');
    Route::post('announcements/{id}/publish', [SchoolAnnouncementController::class, 'publish'])->whereNumber('id')->name('announcements.publish');
    Route::post('announcements/{id}/cancel', [SchoolAnnouncementController::class, 'cancel'])->whereNumber('id')->name('announcements.cancel');

    // Persetujuan izin
    Route::get('leaves/students', [SchoolLeaveController::class, 'students'])->name('leaves.students.index');
    Route::post('leaves/students/{id}/decide', [SchoolLeaveController::class, 'decideStudent'])->whereNumber('id')->name('leaves.students.decide');
    Route::post('leaves/students/{id}/cancel', [SchoolLeaveController::class, 'cancelStudent'])->whereNumber('id')->name('leaves.students.cancel');
    Route::post('students/{studentId}/leaves', [SchoolLeaveController::class, 'recordStudent'])->whereNumber('studentId')->name('leaves.students.record');
    Route::get('leaves/staff', [SchoolLeaveController::class, 'staff'])->name('leaves.staff.index');
    Route::post('leaves/staff/{id}/decide', [SchoolLeaveController::class, 'decideStaff'])->whereNumber('id')->name('leaves.staff.decide');
    Route::post('leaves/staff/{id}/cancel', [SchoolLeaveController::class, 'cancelStaff'])->whereNumber('id')->name('leaves.staff.cancel');
    Route::get('leaves/boarding', [SchoolLeaveController::class, 'boarding'])->name('leaves.boarding.index');
    Route::post('leaves/boarding/{id}/decide', [SchoolLeaveController::class, 'decideBoarding'])->whereNumber('id')->name('leaves.boarding.decide');
    Route::post('leaves/boarding/{id}/cancel', [SchoolLeaveController::class, 'cancelBoarding'])->whereNumber('id')->name('leaves.boarding.cancel');

    // Absensi manual
    Route::get('attendance/daily', [SchoolAttendanceController::class, 'daily'])->name('attendance.daily');
    Route::put('students/{studentId}/attendance', [SchoolAttendanceController::class, 'setStudent'])->whereNumber('studentId')->name('attendance.student');
    Route::get('attendance/staff', [SchoolAttendanceController::class, 'staff'])->name('attendance.staff');
    Route::put('staff/{userId}/attendance', [SchoolAttendanceController::class, 'setStaff'])->whereNumber('userId')->name('attendance.staff.set');

    // Laporan & riwayat perubahan
    Route::get('reports/students', [SchoolReportController::class, 'students'])->middleware('throttle:30,1')->name('reports.students');
    Route::get('reports/classes', [SchoolReportController::class, 'classes'])->middleware('throttle:30,1')->name('reports.classes');
    Route::get('reports/staff', [SchoolReportController::class, 'staff'])->middleware('throttle:30,1')->name('reports.staff');
    Route::get('reports/activities', [SchoolReportController::class, 'activities'])->middleware('throttle:30,1')->name('reports.activities');
    Route::get('reports/dormitories', [SchoolReportController::class, 'dormitories'])->middleware('throttle:30,1')->name('reports.dormitories');
    Route::get('students/{id}/history', [SchoolReportController::class, 'studentHistory'])->whereNumber('id')->name('history.student');
    Route::get('staff/{userId}/history', [SchoolReportController::class, 'staffHistory'])->whereNumber('userId')->name('history.staff');
});
