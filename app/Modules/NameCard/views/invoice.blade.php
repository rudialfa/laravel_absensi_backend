<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Tagihan {{ $invoice->invoice_number }}</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_nav')
@php($rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.'))
@php($bisaBayar = $invoice->isPending() && $invoice->due_at->isFuture())
<div class="nc-wrap">
  <div class="nc-top"><h1>Tagihan {{ $invoice->invoice_number }}</h1><a class="btn" href="{{ route('namecard.packages') }}">Kembali ke paket</a></div>
  <table class="nc-table" style="margin-top:16px">
    <tr><th>Pembelian</th><td>Kartu nama paket {{ config('namecard.packages.' . ($paket ?? 'free') . '.name') }} (sekali bayar, berlaku selamanya)</td></tr>
    <tr><th>Total</th><td><strong>{{ $rp($invoice->total_amount) }}</strong></td></tr>
    <tr><th>Status</th><td>{{ ['pending' => 'Menunggu pembayaran', 'paid' => 'Lunas', 'expired' => 'Kedaluwarsa', 'cancelled' => 'Dibatalkan'][$invoice->status] ?? $invoice->status }}
      @if ($invoice->paid_at) ({{ $invoice->paid_at->format('d M Y H:i') }})@endif</td></tr>
    @if ($invoice->isPending())<tr><th>Bayar sebelum</th><td>{{ $invoice->due_at->format('d M Y H:i') }}</td></tr>@endif
  </table>

  @if ($invoice->isPaid())
    <p class="nc-note">Pembayaran diterima. Paket kartu nama Anda sekarang: <strong>{{ config("namecard.packages.$package.name") }}</strong>. <a href="{{ route('namecard.index') }}">Buka kartu nama</a></p>
  @elseif ($bisaBayar)
    <div class="nc-plans">
      <div class="nc-plan">
        <h2>QRIS</h2>
        @if ($qris)
          <div class="nc-qris" id="qris" data-url="{{ $qris['qr_url'] }}" data-string="{{ $qris['qr_string'] }}"></div>
          <p class="hint">Pindai dengan m-banking atau e-wallet (GoPay, OVO, DANA, ShopeePay, dll). Berlaku sampai {{ \Illuminate\Support\Carbon::parse($qris['expired_at'])->format('H:i') }}.</p>
        @else
          <p class="hint">Bayar dengan aplikasi bank atau e-wallet yang mendukung QRIS.</p>
        @endif
        <form method="post" action="{{ route('namecard.pay-qris', $invoice->id) }}">@csrf <button class="{{ $qris ? '' : 'main' }}">{{ $qris ? 'Buat kode QR baru' : 'Tampilkan kode QRIS' }}</button></form>
      </div>
      <div class="nc-plan">
        <h2>Virtual Account</h2>
        @if ($va && $va->status === 'pending')
          <p>Bank <strong>{{ strtoupper($va->bank) }}</strong></p>
          <p class="nc-price">{{ $va->va_number }}</p>
          <p class="hint">Transfer tepat {{ $rp($va->amount) }} ke nomor di atas{{ $va->bank === 'mandiri' && $va->payment_request_id ? ' (kode perusahaan ' . $va->payment_request_id . ')' : '' }}.</p>
        @elseif ($va)
          <p class="hint">Virtual Account {{ strtoupper($va->bank) }} sudah ditutup. Silakan bayar lewat QRIS.</p>
        @else
          <form method="post" action="{{ route('namecard.pay-va', $invoice->id) }}">
            @csrf
            <label class="f"><span>Pilih bank</span><select name="bank" required>
              @foreach ($banks as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach
            </select></label>
            <button class="main">Buat nomor Virtual Account</button>
          </form>
        @endif
      </div>
    </div>
    <div class="nc-row" style="margin-top:16px">
      <form method="post" action="{{ route('namecard.check', $invoice->id) }}">@csrf <button class="main">Saya sudah bayar, cek status</button></form>
      <form method="post" action="{{ route('namecard.cancel', $invoice->id) }}" onsubmit="return confirm('Batalkan tagihan ini?')">@csrf <button class="danger">Batalkan tagihan</button></form>
    </div>
    <p class="hint" style="margin-top:12px">Paket aktif otomatis beberapa saat setelah pembayaran diterima. Transfer manual: hubungi admin Absen Pintar dengan nomor tagihan di atas.</p>
  @else
    <p class="nc-note">Tagihan ini sudah tidak bisa dibayar. <a href="{{ route('namecard.packages') }}">Buat pembelian baru</a></p>
  @endif
</div>
<script src="{{ asset('vendor/namecard/qrcode.js') }}"></script>
<script>
  (function () {
    const box = document.getElementById('qris');
    if (!box) return;
    const img = new Image();
    img.alt = 'Kode QRIS'; img.width = 240; img.height = 240;
    if (box.dataset.string) { const q = window.qrcode(0, 'M'); q.addData(box.dataset.string); q.make(); img.src = q.createDataURL(6, 8); }
    else if (box.dataset.url) { img.src = box.dataset.url; }
    box.append(img);
  })();
</script>
</body>
</html>
