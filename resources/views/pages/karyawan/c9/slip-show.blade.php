{{-- C9: slip gaji karyawan siap cetak (data dari API payroll karyawan) --}}
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $mulai = \Illuminate\Support\Carbon::parse($p['period_start'] ?? now());
    $akhir = \Illuminate\Support\Carbon::parse($p['period_end'] ?? now());
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Slip gaji {{ $u->name }} — {{ $mulai->translatedFormat('F Y') }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #222; margin: 0; background: #f4f6f9; }
        .slip { max-width: 760px; margin: 24px auto; background: #fff; padding: 32px; border: 1px solid #ddd; }
        h1 { font-size: 20px; margin: 0; } h2 { font-size: 14px; margin: 18px 0 6px; text-transform: uppercase; color: #555; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; } td { padding: 4px 0; } .r { text-align: right; }
        .garis td { border-top: 1px solid #333; font-weight: bold; padding-top: 8px; } .kecil { font-size: 12px; color: #666; }
        .kepala { display: flex; justify-content: space-between; border-bottom: 2px solid #333; padding-bottom: 12px; margin-bottom: 12px; }
        .tombol { text-align: center; margin: 16px; } .draft { background: #fff3cd; padding: 8px; font-size: 13px; margin-bottom: 12px; }
        @media print { body { background: #fff; } .slip { border: 0; margin: 0; } .tombol { display: none; } }
    </style>
</head>
<body>
    <div class="tombol"><a href="{{ route('karyawan.slip') }}">&laquo; Kembali</a> &nbsp; <button onclick="window.print()">Cetak / simpan PDF</button></div>
    <div class="slip">
        @if (($p['status'] ?? '') === 'draft')<div class="draft">Draft: angka masih bisa diubah HR.</div>@endif
        <div class="kepala">
            <div><h1>{{ $company?->name }}</h1><div class="kecil">{{ $company?->address }}</div></div>
            <div class="r"><b>SLIP GAJI</b><div class="kecil">{{ $mulai->format('d/m/Y') }} – {{ $akhir->format('d/m/Y') }}</div></div>
        </div>
        <table>
            <tr><td>Nama</td><td>: <b>{{ $u->name }}</b></td><td>Jabatan</td><td>: {{ $u->position ?: '–' }}</td></tr>
            <tr><td>Departemen</td><td>: {{ $u->department ?: '–' }}</td><td>Periode</td><td>: {{ $mulai->translatedFormat('F Y') }}</td></tr>
        </table>
        <h2>Pendapatan</h2>
        <table>
            <tr><td>Gaji pokok</td><td class="r">{{ $rp($p['base_salary'] ?? 0) }}</td></tr>
            @if ((float) ($p['overtime_pay'] ?? 0))<tr><td>Upah lembur</td><td class="r">{{ $rp($p['overtime_pay']) }}</td></tr>@endif
            @if ((float) ($p['bonus'] ?? 0))<tr><td>Bonus</td><td class="r">{{ $rp($p['bonus']) }}</td></tr>@endif
            @foreach ($tambahan as $c)<tr><td>{{ $c->name }}</td><td class="r">{{ $rp($c->amount) }}</td></tr>@endforeach
        </table>
        <h2>Potongan</h2>
        <table>
            @forelse ($potongan as $c)<tr><td>{{ $c->name }}</td><td class="r">– {{ $rp($c->amount) }}</td></tr>
            @empty<tr><td class="kecil">Tidak ada potongan</td><td></td></tr>@endforelse
            <tr class="garis"><td>GAJI BERSIH</td><td class="r">{{ $rp($p['net_pay'] ?? 0) }}</td></tr>
        </table>
        <p class="kecil" style="margin-top:28px">Status: {{ \App\Http\Controllers\Web\Karyawan\KaryawanGajiController::STATUS_GAJI[$p['status'] ?? ''] ?? ($p['status'] ?? '') }} · Dicetak {{ now()->format('d/m/Y H:i') }}</p>
    </div>
</body>
</html>
