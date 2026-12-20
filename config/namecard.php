<?php

/*
 * H2: kartu nama karyawan company.
 * Harga paket TIDAK di sini: diatur superadmin (tabel card_package_prices).
 */
return [
    // Role pengguna company yang mendapat kartu (dicetak & tampil di aplikasi).
    'employee_roles' => ['employee', 'hr'],

    // Role yang boleh mengelola kartu nama perusahaannya di web.
    'manager_roles' => ['hr'],

    // Paket: nama tampilan, jumlah template yang dijanjikan, dan hak desain.
    'packages' => [
        'free' => ['name' => 'Gratis', 'templates' => 2, 'mode' => 'warna',
            'rights' => 'Ganti warna kartu. Data karyawan, logo perusahaan, dan QR terisi otomatis.'],
        'basic' => ['name' => 'Basic', 'templates' => 5, 'mode' => 'isi',
            'rights' => 'Ubah logo, foto, warna, dan teks kartu. Susunan komponen tetap.'],
        'premium' => ['name' => 'Premium', 'templates' => 20, 'mode' => 'bebas',
            'rights' => 'Editor penuh: geser, tambah, hapus komponen, unggah gambar, mulai dari kartu kosong.'],
    ],

    // Disk untuk gambar dari editor: public/image/name-card (tanpa storage:link). Didaftarkan oleh provider.
    'disk' => 'namecard',

    // Ukuran sisi QR terkecil (mm), supaya terbaca scanner barcode.
    'qr_min_mm' => 25,

    // Batas bayar tagihan kartu nama (jam).
    'due_hours' => 24,
];
