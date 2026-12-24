<?php

use App\Http\Controllers\Web\Faktur\FakturController;
use Illuminate\Support\Facades\Route;

// C13: faktur pembelian PDF (tagihan lunas) + kop faktur (superadmin)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('langganan/faktur/{id}', [FakturController::class, 'lembaga'])->whereNumber('id')->middleware('throttle:30,1')->name('langganan.faktur');
});

Route::prefix('superadmin')->middleware(['auth', 'active', 'context:system,superadmin'])->group(function () {
    Route::get('invoices/{id}/faktur', [FakturController::class, 'superadmin'])->whereNumber('id')->name('superadmin.faktur.unduh');
    Route::get('kop-faktur', [FakturController::class, 'kop'])->name('superadmin.faktur.kop');
    Route::put('kop-faktur', [FakturController::class, 'kopSimpan'])->name('superadmin.faktur.kop.update');
});
