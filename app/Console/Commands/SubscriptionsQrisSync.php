<?php

namespace App\Console\Commands;

use App\Services\QrisPaymentService;
use Illuminate\Console\Command;

/**
 * S8b: QRIS langganan yang masih pending padahal masa berlakunya sudah lewat dicek ke Midtrans.
 * Cadangan bila callback Midtrans tidak sampai. Dijalankan scheduler setiap 5 menit.
 *
 *   php artisan subscriptions:qris-sync
 */
class SubscriptionsQrisSync extends Command
{
    protected $signature = 'subscriptions:qris-sync {--batas=100 : Maksimal transaksi yang dicek sekali jalan}';

    protected $description = 'Cek ke Midtrans QRIS langganan yang pending melewati masa berlaku (lunas -> diproses, selain itu -> kedaluwarsa)';

    public function handle(QrisPaymentService $qris): int
    {
        $hasil = $qris->sinkronKedaluwarsa(max(1, (int) $this->option('batas')));

        $this->line('[' . now()->format('Y-m-d H:i') . "] QRIS dicek: {$hasil['dicek']}, lunas: {$hasil['lunas']}, kedaluwarsa: {$hasil['kedaluwarsa']}");

        return self::SUCCESS;
    }
}
