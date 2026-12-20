<?php

namespace App\Http\Middleware;

use App\Services\CompanyScan\StationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * H3: kunci stasiun scan (kios web / alat) lewat header "X-Station-Key".
 * Stasiun nonaktif tetap dikenali (supaya ping bisa memberi tahu alasannya); scan-nya ditolak oleh ScanService.
 */
class ScanStationAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $st = app(StationService::class)->cari($request->header('X-Station-Key'));
        if (! $st) {
            return response()->json(['ok' => false, 'code' => 'station_key_invalid', 'message' => 'Kunci stasiun tidak dikenal. Minta kunci baru ke HR.'], 401);
        }

        if (! $st->last_seen_at || $st->last_seen_at->lt(now()->subMinute()) || $st->last_ip !== $request->ip()) {
            $st->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->saveQuietly();
        }
        $request->attributes->set('scan_station', $st);

        return $next($request);
    }
}
