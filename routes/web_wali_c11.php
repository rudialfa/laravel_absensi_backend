<?php

use App\Http\Controllers\Web\Wali\WaliMasukController as Masuk;
use App\Http\Controllers\Web\Wali\WaliWebController as Wali;
use App\Http\Middleware\WaliWeb;
use Illuminate\Support\Facades\Route;

// C11: web wali murid (akun wali global, masuk dengan nomor HP). Data & aturan lewat API wali yang sama dengan aplikasi HP.
Route::prefix('wali')->name('wali.web.')->group(function () {
    Route::get('/masuk', [Masuk::class, 'form'])->name('login.form');
    Route::post('/masuk', [Masuk::class, 'login'])->middleware('throttle:10,1')->name('login');
    Route::get('/aktivasi', [Masuk::class, 'aktivasiForm'])->name('activate.form');
    Route::post('/aktivasi', [Masuk::class, 'aktivasi'])->middleware('throttle:10,1')->name('activate');

    Route::middleware([WaliWeb::class])->group(function () {
        Route::get('/', [Wali::class, 'home'])->name('home');
        Route::get('/anak/{studentId}', [Wali::class, 'anak'])->whereNumber('studentId')->name('child');
        Route::get('/anak/{studentId}/poin', [Wali::class, 'poin'])->whereNumber('studentId')->name('child.points');
        Route::get('/anak/{studentId}/izin', [Wali::class, 'izin'])->whereNumber('studentId')->name('child.leaves');
        Route::post('/anak/{studentId}/izin', [Wali::class, 'izinStore'])->whereNumber('studentId')->middleware('throttle:20,1')->name('child.leaves.store');
        Route::post('/anak/{studentId}/izin/{id}/batal', [Wali::class, 'izinBatal'])->whereNumber(['studentId', 'id'])->name('child.leaves.cancel');
        Route::get('/anak/{studentId}/izin-asrama', [Wali::class, 'asrama'])->whereNumber('studentId')->name('child.boarding');
        Route::post('/anak/{studentId}/izin-asrama', [Wali::class, 'asramaStore'])->whereNumber('studentId')->middleware('throttle:20,1')->name('child.boarding.store');
        Route::post('/anak/{studentId}/izin-asrama/{id}/batal', [Wali::class, 'asramaBatal'])->whereNumber(['studentId', 'id'])->name('child.boarding.cancel');
        Route::get('/pengumuman', [Wali::class, 'pengumuman'])->name('announcements');
        Route::post('/pengumuman/{id}/baca', [Wali::class, 'pengumumanBaca'])->whereNumber('id')->name('announcements.read');
        Route::get('/akun', [Wali::class, 'akunSaya'])->name('account');
        Route::post('/akun/password', [Wali::class, 'password'])->middleware('throttle:10,1')->name('account.password');
        Route::post('/keluar', [Masuk::class, 'keluar'])->name('logout');
    });
});
