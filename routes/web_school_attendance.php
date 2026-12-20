<?php

/*
| W5: web admin sekolah - absensi siswa, absensi guru & staf, jam sekolah & hari libur, alat RFID.
| Dimuat dari routes/web_tenant.php di dalam grup /sekolah (nama school.web.*, middleware tenant.web:school,admin,kepsek + SchoolWeb).
| Kepala sekolah hanya melihat; perubahan khusus admin (dicek di controller & di API).
*/

use App\Http\Controllers\Web\School\AttendanceController;
use App\Http\Controllers\Web\School\DeviceController;
use App\Http\Controllers\Web\School\SettingsController;
use App\Http\Controllers\Web\School\StaffAttendanceController;
use Illuminate\Support\Facades\Route;

// Absensi siswa
Route::get('absensi', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('absensi', [AttendanceController::class, 'save'])->middleware('throttle:60,1')->name('attendance.save');
Route::get('absensi/rekap', [AttendanceController::class, 'recap'])->middleware('throttle:60,1')->name('attendance.recap');
Route::get('absensi/rekap/unduh', [AttendanceController::class, 'export'])->middleware('throttle:30,1')->name('attendance.export');
Route::get('absensi/siswa/{id}', [AttendanceController::class, 'student'])->whereNumber('id')->name('attendance.student');

// Absensi guru & staf
Route::get('absensi-pegawai', [StaffAttendanceController::class, 'index'])->name('staff-attendance.index');
Route::post('absensi-pegawai', [StaffAttendanceController::class, 'save'])->middleware('throttle:60,1')->name('staff-attendance.save');
Route::get('absensi-pegawai/rekap', [StaffAttendanceController::class, 'recap'])->middleware('throttle:60,1')->name('staff-attendance.recap');
Route::get('absensi-pegawai/rekap/unduh', [StaffAttendanceController::class, 'export'])->middleware('throttle:30,1')->name('staff-attendance.export');

// Jam sekolah, aturan jam, shift, hari libur
Route::get('jam-sekolah', [SettingsController::class, 'index'])->name('settings.index');
Route::put('jam-sekolah/unit/{id}', [SettingsController::class, 'updateUnit'])->whereNumber('id')->name('settings.unit.update');
Route::post('jam-sekolah/aturan', [SettingsController::class, 'storeRule'])->name('settings.rules.store');
Route::post('jam-sekolah/aturan/{id}/aktif', [SettingsController::class, 'toggleRule'])->whereNumber('id')->name('settings.rules.toggle');
Route::delete('jam-sekolah/aturan/{id}', [SettingsController::class, 'destroyRule'])->whereNumber('id')->name('settings.rules.destroy');
Route::post('jam-sekolah/shift', [SettingsController::class, 'storeShift'])->name('settings.shifts.store');
Route::delete('jam-sekolah/shift/{id}', [SettingsController::class, 'destroyShift'])->whereNumber('id')->name('settings.shifts.destroy');
Route::post('jam-sekolah/libur', [SettingsController::class, 'storeHoliday'])->name('settings.holidays.store');
Route::delete('jam-sekolah/libur/{id}', [SettingsController::class, 'destroyHoliday'])->whereNumber('id')->name('settings.holidays.destroy');

// Alat RFID
Route::get('alat', [DeviceController::class, 'index'])->name('devices.index');
Route::post('alat', [DeviceController::class, 'store'])->middleware('throttle:10,1')->name('devices.store');
Route::get('alat/{id}', [DeviceController::class, 'show'])->whereNumber('id')->name('devices.show');
Route::put('alat/{id}', [DeviceController::class, 'update'])->whereNumber('id')->name('devices.update');
Route::post('alat/{id}/kunci-baru', [DeviceController::class, 'rotate'])->whereNumber('id')->middleware('throttle:10,1')->name('devices.rotate');
