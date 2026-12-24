{{-- C13: faktur pembelian (tagihan LUNAS). Kop Absen Pintar dari superadmin (Invoice > Kop Faktur), BUKAN kop lembaga: sengaja di luar folder views/pdf. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Faktur {{ $nomor }}</title>
<style>
    @page { margin: 28px 34px; }
    body { font-family: sans-serif; font-size: 11px; color: #222; }
    .kop { width: 100%; border-bottom: 2px solid #1E40AF; padding-bottom: 10px; }
    .kop td { vertical-align: middle; }
    .kop .logo { max-height: 56px; max-width: 170px; }
    .kop .nama { font-size: 17px; font-weight: bold; color: #1E40AF; }
    .kop .info { color: #555; font-size: 10px; line-height: 1.45; }
    .judul { margin-top: 16px; width: 100%; }
    .judul h1 { margin: 0; font-size: 19px; letter-spacing: 1px; }
    .muted { color: #6c757d; }
    .lunas { display: inline-block; border: 2px solid #1a7f37; color: #1a7f37; font-weight: bold; font-size: 15px; padding: 4px 14px; letter-spacing: 3px; border-radius: 4px; }
    .dua { width: 100%; margin-top: 14px; }
    .dua td { vertical-align: top; width: 50%; }
    .label { font-size: 9px; color: #6c757d; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 2px; }
    table.rinci { width: 100%; border-collapse: collapse; margin-top: 16px; }
    table.rinci th { background: #eef2fb; font-size: 9.5px; text-transform: uppercase; color: #333; padding: 7px 6px; text-align: left; border-bottom: 1px solid #c9d3ea; }
    table.rinci td { padding: 7px 6px; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
    .r { text-align: right; }
    table.rinci th.r { text-align: right; }
    table.rinci th.c { text-align: center; }
    .c { text-align: center; }
    .ket { font-size: 9.5px; color: #6c757d; }
    .ringkas { width: 46%; margin-left: 54%; border-collapse: collapse; margin-top: 8px; }
    .ringkas td { padding: 4px 6px; }
    .ringkas .total td { font-weight: bold; font-size: 13px; border-top: 1.5px solid #222; padding-top: 7px; }
    .catatan { margin-top: 22px; padding: 9px 11px; background: #f7f7f9; border-radius: 4px; font-size: 10px; }
    .kaki { margin-top: 22px; font-size: 9px; color: #6c757d; }
</style>
</head>
<body>
@php($rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'))

<table class="kop">
    <tr>
        @if ($kop['logo'])
            <td style="width: 180px"><img class="logo" src="{{ $kop['logo'] }}" alt=""></td>
        @endif
        <td>
            <div class="nama">{{ $kop['nama'] }}</div>
            <div class="info">
                @if ($kop['alamat']){!! nl2br(e($kop['alamat'])) !!}<br>@endif
                @php($kontak = array_filter([$kop['telepon'] ? 'WA/Telp ' . $kop['telepon'] : null, $kop['email'], $kop['situs']]))
                @if ($kontak){{ implode('  ·  ', $kontak) }}<br>@endif
                @if ($kop['npwp'])NPWP {{ $kop['npwp'] }}@endif
            </div>
        </td>
    </tr>
</table>

<table class="judul">
    <tr>
        <td>
            <h1>FAKTUR PEMBELIAN</h1>
            <div class="muted">No. {{ $nomor }} &nbsp;·&nbsp; {{ $jenis }}</div>
        </td>
        <td class="r"><span class="lunas">LUNAS</span></td>
    </tr>
</table>

<table class="dua">
    <tr>
        <td>
            <div class="label">Pembeli</div>
            <b>{{ $pembeli['nama'] }}</b><br>
            @if ($pembeli['alamat']){{ $pembeli['alamat'] }}<br>@endif
            @if ($pembeli['email']){{ $pembeli['email'] }}<br>@endif
            @if ($pembeli['telp']){{ $pembeli['telp'] }}@endif
        </td>
        <td class="r">
            <div class="label">Tanggal tagihan</div>{{ $terbit ?? '-' }}<br>
            <div class="label" style="margin-top: 6px">Tanggal lunas</div>{{ $lunas ?? '-' }}<br>
            <div class="label" style="margin-top: 6px">Metode bayar</div>{{ $metode }}
        </td>
    </tr>
</table>

<table class="rinci">
    <thead>
        <tr><th style="width: 26px" class="c">No</th><th>Uraian</th><th class="c" style="width: 40px">Qty</th><th class="r" style="width: 95px">Harga</th><th class="r" style="width: 105px">Jumlah</th></tr>
    </thead>
    <tbody>
        @foreach ($baris as $i => $b)
            <tr>
                <td class="c">{{ $i + 1 }}</td>
                <td>{{ $b['uraian'] }}@if ($b['ket'])<div class="ket">{{ $b['ket'] }}</div>@endif</td>
                <td class="c">{{ $b['qty'] }}</td>
                <td class="r">{{ $rp($b['harga']) }}</td>
                <td class="r">{{ $rp($b['jumlah']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="ringkas">
    <tr><td>Subtotal</td><td class="r">{{ $rp($subtotal) }}</td></tr>
    @if ($diskon > 0)
        <tr><td>Diskon{{ $kodeDiskon ? ' (' . $kodeDiskon . ')' : '' }}</td><td class="r">- {{ $rp($diskon) }}</td></tr>
    @endif
    <tr class="total"><td>Total dibayar</td><td class="r">{{ $rp($total) }}</td></tr>
</table>

@if ($kop['catatan'])
    <div class="catatan">{!! nl2br(e($kop['catatan'])) !!}</div>
@endif

<div class="kaki">
    Faktur ini dibuat secara elektronik dan sah tanpa tanda tangan. Dicetak {{ $dicetak }}.
</div>
</body>
</html>
