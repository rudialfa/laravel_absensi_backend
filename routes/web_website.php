<?php

use App\Http\Controllers\Web\Site\BlogController;
use App\Http\Controllers\Web\Site\SiteController;
use Illuminate\Support\Facades\Route;

// B3: website publik (tanpa login). Isi diatur dari superadmin > Website.
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('produk/{slug}', [SiteController::class, 'product'])->where('slug', 'perusahaan|sekolah|pesantren|perangkat')->name('product');
Route::get('harga', [SiteController::class, 'pricing'])->name('pricing');
Route::get('tentang', [SiteController::class, 'about'])->name('about');
Route::get('faq', [SiteController::class, 'faq'])->name('faq');
Route::get('kontak', [SiteController::class, 'contact'])->name('contact');
Route::post('kontak', [SiteController::class, 'sendContact'])->middleware('throttle:5,10')->name('contact.send');
Route::get('kebijakan/{jenis}', [SiteController::class, 'policy'])->where('jenis', 'privasi|syarat')->name('policy');
Route::get('unduh', [SiteController::class, 'download'])->name('download');
Route::get('sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');

Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('blog/kategori/{slug}', [BlogController::class, 'category'])->where('slug', '[a-z0-9\-]+')->name('blog.category');
Route::get('blog/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9\-]+')->name('blog.show');
