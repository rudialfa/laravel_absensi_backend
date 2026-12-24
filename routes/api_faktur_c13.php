<?php

use App\Http\Controllers\Api\Payment\SubscriptionFakturController;
use Illuminate\Support\Facades\Route;

// C13: faktur pembelian PDF untuk aplikasi HP (penanggung jawab billing, tagihan lunas)
Route::get('v1/subscriptions/invoices/{id}/faktur', SubscriptionFakturController::class)
    ->whereNumber('id')->middleware(['auth:sanctum', 'throttle:30,1'])->name('c13.faktur.api');
