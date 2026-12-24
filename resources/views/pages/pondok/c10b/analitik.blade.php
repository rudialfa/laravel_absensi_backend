{{-- C10b: analitik bulanan pondok (sama dengan layar analitik aplikasi ustadz) --}}
@extends('layouts.tenant')
@section('title', 'Analitik')
@php $s = (array) ($d['summary'] ?? []); $m = (array) ($d['mutabaah'] ?? []); $maks = max(1, (int) ($s['total_santri'] ?? 1)); @endphp
@section('header-action')
    <form method="GET" class="form-inline"><input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-sm btn-primary">Tampilkan</button></form>
@endsection
@section('main')
    <div class="row">
        @foreach (['total_santri' => 'Santri', 'total_hadir' => 'Kehadiran', 'total_terlambat' => 'Terlambat', 'total_alpha' => 'Tidak hadir', 'total_izin' => 'Izin disetujui'] as $k => $v)
            <div class="col"><div class="card"><div class="card-body text-center"><div class="h4 mb-0">{{ $s[$k] ?? 0 }}</div><div class="small text-muted">{{ $v }}</div></div></div></div>
        @endforeach
    </div>
    <div class="card"><div class="card-header"><h4>Kehadiran per hari · {{ $d['period']['label'] ?? '' }}</h4></div><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm mb-0 tw-table">
            <thead><tr><th>Tanggal</th><th>Hari</th><th style="width:40%">Hadir</th><th class="text-right">Terlambat</th><th class="text-right">Tidak hadir</th><th class="text-right">Izin</th></tr></thead>
            @foreach ($d['per_hari'] ?? [] as $h)
                <tr>
                    <td class="small">{{ \Illuminate\Support\Carbon::parse($h['date'])->format('d/m') }}</td><td class="small">{{ $h['hari'] ?? '' }}</td>
                    <td><div class="d-flex align-items-center"><div class="progress flex-fill mr-2" style="height:8px"><div class="progress-bar" style="width:{{ min(100, round(((int) ($h['hadir'] ?? 0)) / $maks * 100)) }}%"></div></div><span class="small">{{ $h['hadir'] ?? 0 }}</span></div></td>
                    <td class="text-right small">{{ $h['terlambat'] ?? 0 }}</td><td class="text-right small">{{ $h['alpha'] ?? 0 }}</td><td class="text-right small">{{ $h['izin'] ?? 0 }}</td>
                </tr>
            @endforeach
        </table>
    </div></div></div>
    <div class="row">
        @foreach (['top_terlambat' => 'Paling sering terlambat', 'top_alpha' => 'Paling sering tidak hadir'] as $k => $judul)
            <div class="col-md-4"><div class="card"><div class="card-header"><h4>{{ $judul }}</h4></div><div class="card-body small">
                @forelse ($d[$k] ?? [] as $x)<div><a href="{{ route('pondok.web.analytics.santri', ['id' => $x['user_id'], 'bulan' => $bulan->format('Y-m')]) }}">{{ $x['name'] ?? '' }}</a> · {{ $x['count'] ?? 0 }}×</div>
                @empty<div class="text-muted">–</div>@endforelse
            </div></div></div>
        @endforeach
        <div class="col-md-4"><div class="card"><div class="card-header"><h4>Mutaba'ah</h4></div><div class="card-body small">
            {{ $m['total_sesi'] ?? 0 }} sesi · {{ $m['total_santri'] ?? 0 }} santri<br>lanjut {{ $m['total_lanjut'] ?? 0 }} · ulang {{ $m['total_ulang'] ?? 0 }} · paraf {{ $m['total_paraf'] ?? 0 }}
        </div></div></div>
    </div>
    <div class="card"><div class="card-header"><h4>Detail per santri</h4></div><div class="card-body">
        <form method="GET" action="" class="form-inline" onsubmit="this.action='{{ url('pondok/analitik/santri') }}/' + this.id_santri.value; return true;">
            <input type="hidden" name="bulan" value="{{ $bulan->format('Y-m') }}">
            <select name="id_santri" class="form-control mr-2">@foreach ($santri as $x)<option value="{{ $x->id }}">{{ $x->name }}{{ $x->department ? ' · ' . $x->department : '' }}</option>@endforeach</select>
            <button class="btn btn-primary">Lihat</button>
        </form>
    </div></div>
@endsection
