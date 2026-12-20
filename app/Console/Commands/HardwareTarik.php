<?php

namespace App\Console\Commands;

use App\Services\Hardware\InventoryService;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;

/**
 * H1: alat milik pelanggan yang langganannya sudah berakhir (lewat masa toleransi, tidak diperpanjang)
 * ditandai "Harus ditarik". Data pelanggan & riwayat absensi tidak dihapus.
 * Bila pelanggan membayar lagi sebelum alat diambil, tanda ini dibatalkan otomatis.
 */
class HardwareTarik extends Command
{
    protected $signature = 'hardware:tarik';

    protected $description = 'Hardware: tandai alat pelanggan yang langganannya berakhir sebagai harus ditarik';

    public function handle(SubscriptionService $langganan, InventoryService $inventaris): int
    {
        $langganan->expireAll();
        $n = $inventaris->tandaiPenarikanLanggananBerakhir();
        $this->line(now()->format('Y-m-d H:i:s') . "  alat ditandai harus ditarik: {$n}");

        return self::SUCCESS;
    }
}
