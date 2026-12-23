<?php

use App\Http\Controllers\Web\SuperAdmin\Website\BlogCategoryController;
use App\Http\Controllers\Web\SuperAdmin\Website\BlogPostController;
use App\Http\Controllers\Web\SuperAdmin\Website\ContactMessageController;
use App\Http\Controllers\Web\SuperAdmin\Website\SiteContentController;
use Illuminate\Support\Facades\Route;

// B2: menu superadmin Website (prefix superadmin/website, nama superadmin.website.)
Route::get('/', [SiteContentController::class, 'index'])->name('index');
Route::get('konten/{bagian}', [SiteContentController::class, 'edit'])->name('content.edit');
Route::put('konten/{bagian}', [SiteContentController::class, 'update'])->name('content.update');
Route::post('konten/{bagian}/reset', [SiteContentController::class, 'reset'])->name('content.reset');

Route::get('blog', [BlogPostController::class, 'index'])->name('posts.index');
Route::get('blog/buat', [BlogPostController::class, 'create'])->name('posts.create');
Route::post('blog', [BlogPostController::class, 'store'])->name('posts.store');
Route::get('blog/{post}/ubah', [BlogPostController::class, 'edit'])->whereNumber('post')->name('posts.edit');
Route::put('blog/{post}', [BlogPostController::class, 'update'])->whereNumber('post')->name('posts.update');
Route::post('blog/{post}/status', [BlogPostController::class, 'status'])->whereNumber('post')->name('posts.status');
Route::delete('blog/{post}', [BlogPostController::class, 'destroy'])->whereNumber('post')->name('posts.destroy');

Route::get('kategori', [BlogCategoryController::class, 'index'])->name('categories.index');
Route::post('kategori', [BlogCategoryController::class, 'store'])->name('categories.store');
Route::put('kategori/{category}', [BlogCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
Route::delete('kategori/{category}', [BlogCategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

Route::get('pesan', [ContactMessageController::class, 'index'])->name('messages.index');
Route::get('pesan/{message}', [ContactMessageController::class, 'show'])->whereNumber('message')->name('messages.show');
Route::put('pesan/{message}', [ContactMessageController::class, 'update'])->whereNumber('message')->name('messages.update');
Route::delete('pesan/{message}', [ContactMessageController::class, 'destroy'])->whereNumber('message')->name('messages.destroy');
