<?php

namespace App\Services\School;

use App\Services\FcmService;

/**
 * S4c: jembatan ke FcmService milik modul company (kredensial Firebase, channel & suara SAMA).
 * Dipisah supaya test bisa menggantinya dengan pengirim palsu tanpa mengirim push sungguhan.
 */
class GuardianPushSender
{
    public function __construct(private FcmService $fcm) {}

    public function siap(): bool
    {
        return $this->fcm->isConfigured();
    }

    /** @return array{ok: bool, invalid_token: bool, error: ?string} */
    public function kirim(string $token, string $judul, string $isi, array $data): array
    {
        return $this->fcm->sendToToken($token, $judul, $isi, $data);
    }
}
