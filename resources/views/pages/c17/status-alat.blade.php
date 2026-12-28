{{-- C17: kondisi stasiun scan (online, baterai, firmware, antrean, sinyal, update). Dipakai di web HR & superadmin. --}}
@php($on = \App\Services\CompanyScan\StatusAlat::online($st))
<div style="font-size:12px;line-height:1.6;margin-top:4px">
    <span style="display:inline-block;padding:0 8px;border-radius:10px;color:#fff;background:{{ $on ? '#1e9e6a' : '#8f9a96' }}">{{ $on ? 'online' : 'offline' }}</span>
    @if ($st->kind === 'device')
        @if (! is_null($st->battery_pct))
            <span style="{{ $st->battery_pct < 20 && ! $st->charging ? 'color:#c0392b;font-weight:600' : '' }}">· baterai {{ $st->battery_pct }}%{{ $st->charging ? ' (mengisi)' : '' }}</span>
        @endif
        @if ($st->firmware_build)
            · firmware {{ $st->firmware_version ?: '-' }} (build {{ $st->firmware_build }})
        @endif
        @if (($st->lamp_mode ?? 'mati') !== 'mati')
            · lampu {{ $st->lamp_mode }}
        @endif
        @if ($st->pending_scans)
            · <span style="color:#b9770e">antre {{ $st->pending_scans }} scan</span>
        @endif
        @if (! is_null($st->rssi) && $st->rssi < 0)
            · sinyal {{ $st->rssi }} dBm
        @endif
        @if ($st->ota_status)
            <br>update: {{ ['started' => 'sedang dipasang', 'success' => 'berhasil', 'failed' => 'gagal', 'skipped' => 'dilewati'][$st->ota_status] ?? $st->ota_status }}{{ $st->ota_message ? ' · ' . $st->ota_message : '' }}{{ $st->ota_at ? ' · ' . $st->ota_at->diffForHumans() : '' }}
        @endif
    @endif
</div>
