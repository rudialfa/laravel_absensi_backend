<?php

use App\Http\Controllers\Web\Akun\AkunBantuanController;
use App\Http\Controllers\Web\Akun\AkunChatController;
use App\Http\Controllers\Web\Akun\AkunNotifikasiController;
use App\Http\Controllers\Web\Akun\AkunProfilController;
use App\Http\Middleware\AkunWeb;
use Illuminate\Support\Facades\Route;

// C6: akun, notifikasi, chat, bantuan — semua peran lembaga (sama dengan aplikasi HP)
Route::middleware(['auth', 'active', AkunWeb::class])->name('akun.')->group(function () {
    Route::get('/akun/profil', [AkunProfilController::class, 'show'])->name('profile');
    Route::put('/akun/profil', [AkunProfilController::class, 'update'])->middleware('throttle:20,1')->name('profile.update');
    Route::post('/akun/password', [AkunProfilController::class, 'password'])->middleware('throttle:10,1')->name('password');

    Route::get('/notifikasi', [AkunNotifikasiController::class, 'index'])->name('notifications');
    Route::post('/notifikasi/baca-semua', [AkunNotifikasiController::class, 'readAll'])->name('notifications.readAll');
    Route::post('/notifikasi/{id}/buka', [AkunNotifikasiController::class, 'open'])->whereNumber('id')->name('notifications.open');
    Route::delete('/notifikasi/{id}', [AkunNotifikasiController::class, 'destroy'])->whereNumber('id')->name('notifications.destroy');

    Route::get('/chat', [AkunChatController::class, 'index'])->name('chat');
    Route::get('/chat/baru', [AkunChatController::class, 'baru'])->name('chat.new');
    Route::post('/chat/baru', [AkunChatController::class, 'buka'])->middleware('throttle:30,1')->name('chat.open');
    Route::get('/chat/{id}', [AkunChatController::class, 'room'])->whereNumber('id')->name('chat.room');
    Route::get('/chat/{id}/pesan', [AkunChatController::class, 'poll'])->whereNumber('id')->middleware('throttle:120,1')->name('chat.poll');
    Route::post('/chat/{id}', [AkunChatController::class, 'send'])->whereNumber('id')->middleware('throttle:60,1')->name('chat.send');
    Route::put('/chat/pesan/{id}', [AkunChatController::class, 'edit'])->whereNumber('id')->middleware('throttle:30,1')->name('chat.edit');
    Route::delete('/chat/pesan/{id}', [AkunChatController::class, 'hapus'])->whereNumber('id')->middleware('throttle:30,1')->name('chat.delete');

    Route::get('/bantuan', [AkunBantuanController::class, 'index'])->name('help');
    Route::get('/bantuan/artikel/{id}', [AkunBantuanController::class, 'article'])->whereNumber('id')->name('help.article');
    Route::get('/bantuan/kebijakan/{type}', [AkunBantuanController::class, 'policy'])->where('type', '[a-z_]+')->name('help.policy');
    Route::get('/bantuan/tiket', [AkunBantuanController::class, 'tickets'])->name('tickets');
    Route::get('/bantuan/tiket/baru', [AkunBantuanController::class, 'ticketCreate'])->name('tickets.create');
    Route::post('/bantuan/tiket', [AkunBantuanController::class, 'ticketStore'])->middleware('throttle:10,1')->name('tickets.store');
    Route::get('/bantuan/tiket/{id}', [AkunBantuanController::class, 'ticketShow'])->whereNumber('id')->name('tickets.show');
    Route::post('/bantuan/tiket/{id}/balas', [AkunBantuanController::class, 'ticketReply'])->whereNumber('id')->middleware('throttle:20,1')->name('tickets.reply');
});
