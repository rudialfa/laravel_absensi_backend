{{-- C3: PDF tabel umum (unduhan web penanggung jawab) dengan kop lembaga. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judulLaporan }}</title>
    <style>
        @page { margin: 22px 24px 34px 24px; }
        body { font-family: sans-serif; color: #222; font-size: {{ $huruf }}px; }
        .judul { text-align: center; margin: 4px 0 2px 0; font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .sub { text-align: center; font-size: 9px; color: #555; margin-bottom: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #2b3a55; color: #fff; padding: 4px 5px; text-align: left; font-size: {{ $huruf }}px; border: 0.5px solid #2b3a55; }
        table.data td { padding: 3px 5px; border: 0.5px solid #c9ced6; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f3f5f8; }
        td.kanan, th.kanan { text-align: right; }
        .kosong { text-align: center; color: #777; padding: 14px; }
        .kaki { position: fixed; bottom: -22px; left: 0; right: 0; font-size: 8px; color: #777; }
    </style>
</head>
<body>
    @include('pdf._kop', ['kop' => $kop])
    <div class="judul">{{ $judulLaporan }}</div>
    <div class="sub">{{ $sub }} &nbsp;&middot;&nbsp; {{ count($baris) }} baris</div>
    <table class="data">
        <thead>
            <tr>
                <th style="width:18px;">No</th>
                @foreach ($kolom as $i => $k)<th class="{{ ! empty($kanan[$i]) ? 'kanan' : '' }}">{{ $k }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($baris as $n => $b)
                <tr>
                    <td>{{ $n + 1 }}</td>
                    @foreach ($kolom as $i => $k)<td class="{{ ! empty($kanan[$i]) ? 'kanan' : '' }}">{{ $b[$i] ?? '' }}</td>@endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($kolom) + 1 }}" class="kosong">Tidak ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="kaki">Dicetak {{ $dicetak }}@if ($oleh) oleh {{ $oleh }}@endif</div>
</body>
</html>
