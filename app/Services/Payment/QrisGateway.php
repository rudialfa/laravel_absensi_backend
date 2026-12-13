<?php

namespace App\Services\Payment;

/**
 * Pintu ke Midtrans untuk QRIS (tahap S8b). Dibuat sebagai interface supaya uji otomatis
 * bisa memakai gateway palsu tanpa memanggil Midtrans sungguhan.
 */
interface QrisGateway
{
    /** Buat transaksi (Core API charge). Mengembalikan respons Midtrans sebagai array. */
    public function charge(array $params): array;

    /** Status transaksi dari Midtrans (Status API). Melempar exception bila tidak ditemukan / gagal. */
    public function status(string $orderId): array;

    /** Tutup transaksi yang masih pending (VA maupun QRIS) supaya tidak bisa dibayar lagi. */
    public function expire(string $orderId): void;
}
