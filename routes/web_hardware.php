<?php

use App\Http\Controllers\Web\SuperAdmin\Hardware\SuperAdminHardwareController as Hw;
use Illuminate\Support\Facades\Route;

/*
| Web superadmin Hardware (tahap H1)  ->  /superadmin/hardware/...
| Dimuat oleh App\Providers\HardwareServiceProvider (middleware: web, auth, active, context:system,superadmin).
*/

Route::name('superadmin.hardware.')->group(function () {
    Route::get('/', [Hw::class, 'index'])->name('index');
    Route::get('devices/create', [Hw::class, 'create'])->name('create');
    Route::post('devices', [Hw::class, 'store'])->name('store');
    Route::get('devices/{id}', [Hw::class, 'show'])->whereNumber('id')->name('show');
    Route::get('devices/{id}/edit', [Hw::class, 'edit'])->whereNumber('id')->name('edit');
    Route::put('devices/{id}', [Hw::class, 'update'])->whereNumber('id')->name('update');
    Route::post('devices/{id}/assign', [Hw::class, 'assign'])->whereNumber('id')->name('assign');
    Route::post('devices/{id}/activate', [Hw::class, 'activate'])->whereNumber('id')->name('activate');
    Route::post('devices/{id}/request-return', [Hw::class, 'requestReturn'])->whereNumber('id')->name('request-return');
    Route::post('devices/{id}/cancel-return', [Hw::class, 'cancelReturn'])->whereNumber('id')->name('cancel-return');
    Route::post('devices/{id}/receive-return', [Hw::class, 'receiveReturn'])->whereNumber('id')->name('receive-return');
    Route::post('devices/{id}/status', [Hw::class, 'setStatus'])->whereNumber('id')->name('status');
    Route::get('withdrawals', [Hw::class, 'withdrawals'])->name('withdrawals');
    Route::get('prices', [Hw::class, 'prices'])->name('prices');
    Route::put('prices', [Hw::class, 'updatePrices'])->name('prices.update');
    Route::put('plans/{id}/solution', [Hw::class, 'planSolution'])->whereNumber('id')->name('plans.solution');
    Route::post('types', [Hw::class, 'storeType'])->name('types.store');
    Route::get('customers', [Hw::class, 'customers'])->name('customers');
    Route::put('customers/{id}/solution', [Hw::class, 'customerSolution'])->whereNumber('id')->name('customers.solution');
});
