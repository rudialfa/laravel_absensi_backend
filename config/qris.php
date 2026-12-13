<?php

// Pembayaran langganan lewat QRIS Midtrans (tahap S8b).
// Setelah mengubah .env jalankan: php artisan config:clear

return [
    // Matikan sementara tanpa mengubah kode: QRIS_ENABLED=false
    'enabled' => (bool) env('QRIS_ENABLED', true),

    // Masa berlaku kode QR (menit). Tidak pernah melewati batas bayar invoice (due_at).
    'expiry_minutes' => (int) env('QRIS_EXPIRY_MINUTES', 30),

    // Batas nominal per transaksi QRIS (rupiah). Di atas ini pelanggan diarahkan ke Virtual Account.
    'max_amount' => (int) env('QRIS_MAX_AMOUNT', 10000000),

    // Acquirer QRIS di Midtrans Core API
    'acquirer' => env('QRIS_ACQUIRER', 'gopay'),

    // Opsional. Isi bila akun Midtrans dipakai bersama aplikasi lain (mis. OSPay), supaya notifikasi
    // QRIS absensi dikirim ke server absensi, bukan ke URL di dashboard Midtrans.
    // Produksi: https://domain-absensi-anda/api/v1/midtrans/callback   (kosongkan di lokal)
    'notification_url' => env('MIDTRANS_NOTIFICATION_URL'),
];
