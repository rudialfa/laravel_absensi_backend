{{-- C10b: jadwal sholat hari ini & sebulan (kota pondok) --}}
@extends('layouts.tenant')
@section('title', 'Jadwal Sholat')
@php $nama = ['fajr' => 'Subuh', 'dzuhur' => 'Dzuhur', 'ashar' => 'Ashar', 'maghrib' => 'Maghrib', 'isya' => 'Isya']; $w = (array) ($d['waktu'] ?? []); @endphp
@section('header-action')
    <form method="GET" class="form-inline"><input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}"><button class="btn btn-sm btn-primary">Tampilkan</button></form>
@endsection
@section('main')
    <p class="small text-muted">Kota: <b>{{ $kota ?: '(belum diisi di Pengaturan)' }}</b></p>
    <div class="row">
        <div class="col-lg-4">
            @if (! $ok)
                <div class="alert alert-light">{{ $pesan }}</div>
            @else
                <div class="card"><div class="card-header"><h4>Hari ini</h4></div><div class="card-body p-0"><table class="table mb-0">
                    @foreach ($nama as $k => $v)<tr class="{{ ($d['berikutnya'] ?? '') === $k ? 'table-primary font-weight-bold' : '' }}"><td>{{ $v }}</td><td class="text-right">{{ $w[$k] ?? '–' }}</td></tr>@endforeach
                </table></div></div>
            @endif
        </div>
        <div class="col-lg-8">
            <div class="card"><div class="card-header"><h4>{{ $bulan->translatedFormat('F Y') }}</h4></div><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th>@foreach ($nama as $v)<th class="text-right">{{ $v }}</th>@endforeach</tr></thead>
                    @forelse ($bulanan as $p)
                        <tr class="{{ ($p['date'] ?? '') === now()->toDateString() ? 'table-info' : '' }}"><td>{{ \Illuminate\Support\Carbon::parse($p['date'])->format('d/m') }}</td>@foreach ($nama as $k => $v)<td class="text-right">{{ $p['waktu'][$k] ?? '–' }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Jadwal sebulan belum bisa diambil. Coba lagi nanti.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
        </div>
    </div>
@endsection
