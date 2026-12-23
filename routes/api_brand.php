<?php

use App\Http\Controllers\Api\PublicBrandingController;
use Illuminate\Support\Facades\Route;

// B1: identitas aplikasi untuk aplikasi HP & website (tanpa login)
Route::get('/branding', [PublicBrandingController::class, 'show'])->name('branding');
