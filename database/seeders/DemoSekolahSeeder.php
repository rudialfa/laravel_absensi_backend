<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Data demo untuk uji coba lokal (sekolah: admin, kepsek, guru, staf, musyrif, wali, siswa; perusahaan: HR & karyawan).
 * Sama dengan: php artisan school:demo
 * TIDAK dipanggil dari DatabaseSeeder dan menolak berjalan bila APP_ENV=production.
 *
 *   php artisan db:seed --class=DemoSekolahSeeder
 */
class DemoSekolahSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('school:demo', [], $this->command?->getOutput());
    }
}
