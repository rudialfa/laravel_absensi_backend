<?php

use App\Http\Controllers\Api\School\Wali\WaliAnnouncementController;
use App\Http\Controllers\Api\School\Wali\WaliAuthController;
use App\Http\Controllers\Api\School\Wali\WaliChildController;
use Illuminate\Support\Facades\Route;

/*
| API wali murid (tahap S4c)  ->  /api/wali/v1/...
| Dimuat oleh App\Providers\SchoolServiceProvider. Middleware grup: api.
| Login wali memakai nomor HP + password; satu akun wali bisa punya anak di beberapa sekolah.
| Kotak masuk notifikasi memakai endpoint umum yang sudah ada: GET /api/notifications, dst.
*/

Route::middleware('throttle:wali-auth')->group(function () {
    Route::post('activate', [WaliAuthController::class, 'activate'])->name('wali.activate');
    Route::post('login', [WaliAuthController::class, 'login'])->name('wali.login');
});

Route::middleware(['auth:sanctum', 'school.wali'])->group(function () {
    Route::post('logout', [WaliAuthController::class, 'logout'])->name('wali.logout');
    Route::get('me', [WaliAuthController::class, 'me'])->name('wali.me');
    Route::post('password', [WaliAuthController::class, 'password'])->name('wali.password');
    Route::post('devices', [WaliAuthController::class, 'registerDevice'])->name('wali.devices.store');
    Route::delete('devices', [WaliAuthController::class, 'unregisterDevice'])->name('wali.devices.destroy');

    Route::get('children', [WaliChildController::class, 'index'])->name('wali.children');
    Route::prefix('children/{studentId}')->whereNumber('studentId')->group(function () {
        Route::get('attendance/today', [WaliChildController::class, 'today'])->name('wali.child.today');
        Route::get('attendance', [WaliChildController::class, 'attendance'])->name('wali.child.attendance');
        Route::get('points', [WaliChildController::class, 'points'])->name('wali.child.points');
        Route::get('leaves', [WaliChildController::class, 'leaves'])->name('wali.child.leaves');
        Route::post('leaves', [WaliChildController::class, 'submitLeave'])->name('wali.child.leaves.store');
        Route::post('leaves/{id}/cancel', [WaliChildController::class, 'cancelLeave'])->whereNumber('id')->name('wali.child.leaves.cancel');
        Route::get('boarding-leaves', [WaliChildController::class, 'boardingLeaves'])->name('wali.child.boarding');
        Route::post('boarding-leaves', [WaliChildController::class, 'submitBoardingLeave'])->name('wali.child.boarding.store');
        Route::post('boarding-leaves/{id}/cancel', [WaliChildController::class, 'cancelBoardingLeave'])->whereNumber('id')->name('wali.child.boarding.cancel');
    });

    Route::get('announcements', [WaliAnnouncementController::class, 'index'])->name('wali.announcements');
    Route::post('announcements/{id}/read', [WaliAnnouncementController::class, 'read'])->whereNumber('id')->name('wali.announcements.read');
});
