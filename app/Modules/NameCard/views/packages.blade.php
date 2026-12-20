<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Paket kartu nama</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_nav')
@php($packs = config('namecard.packages'))
@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
<div class="nc-wrap">
  <h1>Paket kartu nama</h1>
  <p class="nc-note">Paket Anda sekarang: <strong>{{ $packs[$package]['name'] }}</strong>
    @if ($owned && $owned->purchased_at) (aktif sejak {{ $owned->purchased_at->format('d M Y') }})@endif.
    Paket dibeli <strong>sekali bayar</strong> dan berlaku <strong>selamanya</strong>, tetap berlaku walau langganan aplikasi berhenti.
    Jumlah kartu yang dicetak tidak dibatasi.</p>

  @if ($pending)
    <p class="nc-note">Tagihan <strong>{{ $pending->invoice_number }}</strong> ({{ $rp($pending->total_amount) }}) menunggu pembayaran sampai {{ $pending->due_at->format('d M Y H:i') }}.
      <a href="{{ route('namecard.invoice', $pending->id) }}">Bayar sekarang</a></p>
  @endif

  <div class="nc-plans">
    @foreach ($packs as $key => $p)
      <div class="nc-plan{{ $package === $key ? ' on' : '' }}">
        <h2>{{ $p['name'] }}</h2>
        <p class="nc-price">{{ $key === 'free' ? 'Gratis' : $rp($prices[$key]) }}</p>
        <p><strong>{{ $key === 'premium' ? 'Semua template (' . $p['templates'] . ')' : $p['templates'] . ' template' . ($key === 'basic' ? ' Basic + 2 Gratis' : '') }}</strong></p>
        <p class="hint">{{ $p['rights'] }}</p>
        @if ($package === $key)
          <p><span class="nc-badge">Paket Anda</span></p>
        @elseif ($key !== 'free' && $pay[$key] !== null)
          <form method="post" action="{{ route('namecard.buy', $key) }}" onsubmit="return confirm('Beli paket {{ $p['name'] }} seharga {{ $rp($pay[$key]) }}? Sekali bayar, berlaku selamanya.')">
            @csrf <button class="main">Beli {{ $rp($pay[$key]) }}</button>
          </form>
          @if ($package === 'basic' && $key === 'premium')<p class="hint">Naik dari Basic: cukup bayar selisihnya.</p>@endif
        @endif
      </div>
    @endforeach
  </div>

  <h2>Riwayat tagihan kartu nama</h2>
  @if ($history->isEmpty())
    <p class="hint">Belum ada tagihan.</p>
  @else
    <table class="nc-table">
      <thead><tr><th>Nomor</th><th>Tanggal</th><th>Total</th><th>Status</th><th></th></tr></thead>
      <tbody>
      @foreach ($history as $h)
        <tr>
          <td>{{ $h->invoice_number }}</td>
          <td>{{ optional($h->issued_at)->format('d M Y H:i') }}</td>
          <td>{{ $rp($h->total_amount) }}</td>
          <td>{{ ['pending' => 'Menunggu bayar', 'paid' => 'Lunas', 'expired' => 'Kedaluwarsa', 'cancelled' => 'Dibatalkan'][$h->status] ?? $h->status }}</td>
          <td><a href="{{ route('namecard.invoice', $h->id) }}">Detail</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
  @endif
</div>
</body>
</html>
