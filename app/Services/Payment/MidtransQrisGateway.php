<?php

namespace App\Services\Payment;

use App\Services\Midtrans\Midtrans;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Transaction;

/**
 * Implementasi QrisGateway memakai midtrans-php (konfigurasi dari config/midtrans.php lewat kelas Midtrans).
 */
class MidtransQrisGateway extends Midtrans implements QrisGateway
{
    public function charge(array $params): array
    {
        // URL notifikasi khusus (opsional) hanya dipasang selama charge QRIS ini, lalu dilepas lagi,
        // supaya charge VA yang lama tetap memakai URL di dashboard Midtrans seperti sebelumnya.
        $url = trim((string) config('qris.notification_url'));
        $bisa = $url !== '' && property_exists(Config::class, 'overrideNotifUrl');

        if ($url !== '' && !$bisa) {
            Log::warning('midtrans-php belum mendukung overrideNotifUrl; QRIS memakai URL notifikasi di dashboard Midtrans.');
        }

        if ($bisa) {
            Config::$overrideNotifUrl = $url;
        }

        try {
            $respons = CoreApi::charge($params);
        } finally {
            if ($bisa) {
                Config::$overrideNotifUrl = null;
            }
        }

        return self::keArray($respons);
    }

    public function status(string $orderId): array
    {
        return self::keArray(Transaction::status($orderId));
    }

    public function expire(string $orderId): void
    {
        Transaction::expire($orderId);
    }

    private static function keArray($data): array
    {
        return json_decode(json_encode($data), true) ?: [];
    }
}
