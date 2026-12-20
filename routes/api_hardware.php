<?php

use App\Http\Controllers\Api\System\Hardware\HardwareController;
use Illuminate\Support\Facades\Route;

/*
| API superadmin inventaris & sewa hardware (tahap H1)  ->  /api/system/hardware/...
| Dimuat oleh App\Providers\HardwareServiceProvider (middleware: api, auth:sanctum, context:system,superadmin).
*/

Route::name('system.hardware.')->group(function () {
    Route::get('summary', [HardwareController::class, 'summary'])->name('summary');
    Route::get('types', [HardwareController::class, 'types'])->name('types');
    Route::post('types', [HardwareController::class, 'storeType'])->name('types.store');
    Route::put('types/{id}', [HardwareController::class, 'updateType'])->whereNumber('id')->name('types.update');

    Route::get('devices', [HardwareController::class, 'devices'])->name('devices');
    Route::post('devices', [HardwareController::class, 'storeDevice'])->name('devices.store');
    Route::get('devices/{id}', [HardwareController::class, 'showDevice'])->whereNumber('id')->name('devices.show');
    Route::put('devices/{id}', [HardwareController::class, 'updateDevice'])->whereNumber('id')->name('devices.update');
    Route::post('devices/{id}/assign', [HardwareController::class, 'assign'])->whereNumber('id')->name('devices.assign');
    Route::post('devices/{id}/activate', [HardwareController::class, 'activate'])->whereNumber('id')->name('devices.activate');
    Route::post('devices/{id}/request-return', [HardwareController::class, 'requestReturn'])->whereNumber('id')->name('devices.request-return');
    Route::post('devices/{id}/cancel-return', [HardwareController::class, 'cancelReturn'])->whereNumber('id')->name('devices.cancel-return');
    Route::post('devices/{id}/receive-return', [HardwareController::class, 'receiveReturn'])->whereNumber('id')->name('devices.receive-return');
    Route::post('devices/{id}/status', [HardwareController::class, 'setStatus'])->whereNumber('id')->name('devices.status');

    Route::get('withdrawals', [HardwareController::class, 'withdrawals'])->name('withdrawals');
    Route::get('prices', [HardwareController::class, 'prices'])->name('prices');
    Route::put('prices', [HardwareController::class, 'updatePrices'])->name('prices.update');
    Route::put('plans/{id}/solution', [HardwareController::class, 'planSolution'])->whereNumber('id')->name('plans.solution');
    Route::get('customers', [HardwareController::class, 'customers'])->name('customers');
    Route::put('customers/{id}/solution', [HardwareController::class, 'customerSolution'])->whereNumber('id')->name('customers.solution');
});
