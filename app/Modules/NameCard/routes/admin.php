<?php

use App\Modules\NameCard\Http\Controllers\TemplateAdminController;
use Illuminate\Support\Facades\Route;

Route::get('/', [TemplateAdminController::class, 'index'])->name('index');
Route::post('/', [TemplateAdminController::class, 'store'])->name('store');
Route::post('/unggah', [TemplateAdminController::class, 'upload'])->middleware('throttle:30,1')->name('upload');
Route::get('/{template}/edit', [TemplateAdminController::class, 'edit'])->whereNumber('template')->name('edit');
Route::put('/{template}/desain', [TemplateAdminController::class, 'design'])->whereNumber('template')->name('design');
Route::put('/{template}', [TemplateAdminController::class, 'update'])->whereNumber('template')->name('update');
Route::delete('/{template}', [TemplateAdminController::class, 'destroy'])->whereNumber('template')->name('destroy');
