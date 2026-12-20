<?php

namespace App\Support\Web;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * W1: halaman web memanggil method controller API yang SAMA dengan aplikasi HP (aturan, notifikasi,
 * hitung ulang telat tetap satu sumber). Jawaban JSON / abort(json) diubah menjadi array untuk view.
 * ValidationException dibiarkan lewat: di web otomatis kembali ke form dengan pesan error.
 */
class ApiBridge
{
    /** @return array{ok: bool, code: int, body: array} */
    public static function json(callable $panggil): array
    {
        try {
            $res = $panggil();
        } catch (HttpResponseException $e) {
            $res = $e->getResponse();
        }

        if ($res instanceof JsonResponse) {
            $body = $res->getData(true);

            return ['ok' => $res->getStatusCode() < 300 && ($body['status'] ?? $body['success'] ?? true) !== false,
                'code' => $res->getStatusCode(), 'body' => is_array($body) ? $body : []];
        }

        return ['ok' => false, 'code' => $res instanceof Response ? $res->getStatusCode() : 500, 'body' => []];
    }

    /** Untuk unduhan (PDF): kembalikan respons apa adanya; error JSON diubah jadi pesan. */
    public static function unduh(callable $panggil): Response|array
    {
        try {
            $res = $panggil();
        } catch (HttpResponseException $e) {
            $res = $e->getResponse();
        }
        if ($res instanceof JsonResponse) {
            return ['ok' => false, 'code' => $res->getStatusCode(), 'body' => (array) $res->getData(true)];
        }

        return $res;
    }

    public static function pesan(array $hasil, string $bawaan = 'Permintaan tidak bisa diproses.'): string
    {
        return (string) ($hasil['body']['message'] ?? $bawaan);
    }
}
