<?php

namespace App\Modules\NameCard\Support;

use Illuminate\Support\Facades\Storage;

class CardStorage
{
    /**
     * URL file di disk modul. Untuk disk lokal, domain dibuang supaya gambar
     * tetap tampil walaupun APP_URL, port, atau domain berubah.
     */
    public static function url(string $path): string
    {
        $disk = config('namecard.disk');
        $url = Storage::disk($disk)->url($path);

        return config("filesystems.disks.{$disk}.driver") === 'local'
            ? preg_replace('#^https?://[^/]+#i', '', $url)
            : $url;
    }
}