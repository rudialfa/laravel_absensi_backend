<?php

use App\Modules\NameCard\Http\Controllers\NameCardController;
use App\Modules\NameCard\Http\Controllers\NameCardPurchaseController;
use Illuminate\Support\Facades\Route;

// HR perusahaan (company) dan superadmin. Hak akses diperiksa di controller.
Route::get('/', [NameCardController::class, 'index'])->name('index');
Route::get('/perusahaan', [NameCardController::class, 'companies'])->name('companies');
Route::post('/perusahaan', [NameCardController::class, 'selectCompany'])->name('company');
Route::post('/desain', [NameCardController::class, 'store'])->name('store');
Route::get('/desain/{design}/edit', [NameCardController::class, 'edit'])->whereNumber('design')->name('edit');
Route::put('/desain/{design}', [NameCardController::class, 'update'])->whereNumber('design')->name('update');
Route::post('/desain/{design}/aplikasi', [NameCardController::class, 'useInApp'])->whereNumber('design')->name('app');
Route::delete('/desain/{design}', [NameCardController::class, 'destroy'])->whereNumber('design')->name('destroy');
Route::get('/desain/{design}/cetak', [NameCardController::class, 'print'])->whereNumber('design')->name('print');
Route::post('/unggah', [NameCardController::class, 'upload'])->middleware('throttle:30,1')->name('upload');
Route::post('/karyawan/{employee}/ganti-qr', [NameCardController::class, 'replaceQr'])->whereNumber('employee')->name('replace-qr');

// Beli paket (khusus HR perusahaan)
Route::get('/paket', [NameCardPurchaseController::class, 'packages'])->name('packages');
Route::post('/paket/{paket}/beli', [NameCardPurchaseController::class, 'buy'])->whereIn('paket', ['basic', 'premium'])->name('buy');
Route::get('/tagihan/{invoice}', [NameCardPurchaseController::class, 'invoice'])->whereNumber('invoice')->name('invoice');
Route::post('/tagihan/{invoice}/qris', [NameCardPurchaseController::class, 'payQris'])->whereNumber('invoice')->middleware('throttle:10,1')->name('pay-qris');
Route::post('/tagihan/{invoice}/va', [NameCardPurchaseController::class, 'payVa'])->whereNumber('invoice')->middleware('throttle:10,1')->name('pay-va');
Route::post('/tagihan/{invoice}/cek', [NameCardPurchaseController::class, 'check'])->whereNumber('invoice')->middleware('throttle:20,1')->name('check');
Route::post('/tagihan/{invoice}/batal', [NameCardPurchaseController::class, 'cancel'])->whereNumber('invoice')->name('cancel');
