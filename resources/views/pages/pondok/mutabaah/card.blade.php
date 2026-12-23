@extends('layouts.tenant')
@section('title', 'Kartu Ngaji ' . $u->name)
@section('header-action')
    <a href="{{ route('pondok.web.santri.show', $u->id) }}" class="btn btn-outline-secondary">&laquo; {{ $u->name }}</a>
    <a href="{{ route('pondok.web.mutabaah.create', ['santri' => $u->id]) }}" class="btn btn-primary">Catat ngaji</a>
@endsection
@section('main')
    <div class="row">
        @foreach ($progress as $kitab => $p)
            <div class="col-md-6 mb-3"><div class="card mb-0 h-100"><div class="card-body">
                <div class="text-muted small">{{ ucfirst($kitab) }}</div>
                @if ($p)
                    <div class="font-weight-bold" style="font-size:1.15rem">{{ $p['r']->label_posisi }}</div>
                    <div class="small">@include('pages.pondok.mutabaah._nilai', ['m' => $p['r']]) &middot; {{ $p['r']->tanggal->format('d/m/Y') }} &middot; berikutnya hal. {{ $p['berikutnya'] }}</div>
                @else <div class="text-muted">Belum ada catatan.</div> @endif
            </div></div></div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-header"><h4>Ringkasan per jilid</h4></div>
        <div class="card-body p-0">
            <table class="table table-sm table-striped mb-0">
                <thead><tr><th>Kitab</th><th>Jilid</th><th>Sesi</th><th>Lanjut</th><th>Mulai</th><th>Terakhir</th></tr></thead>
                @forelse ($jilid as $j)
                    <tr><td>{{ ucfirst($j->kitab) }}</td><td>{{ $j->jilid }}</td><td>{{ $j->total_sesi }}</td><td>{{ (int) $j->total_lanjut }}</td>
                        <td>{{ \Carbon\Carbon::parse($j->mulai)->format('d/m/Y') }}</td><td>{{ \Carbon\Carbon::parse($j->akhir)->format('d/m/Y') }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-3">Belum ada catatan.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h4>Catatan bulan</h4>
            <div class="card-header-action"><form class="form-inline" method="GET"><input type="month" name="bulan" class="form-control form-control-sm mr-1" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-sm btn-primary">Tampilkan</button></form></div></div>
        <div class="card-body p-0">
            <table class="table table-sm table-striped mb-0">
                <thead><tr><th>Tanggal</th><th>Sesi</th><th>Posisi</th><th>Nilai</th><th>Catatan</th><th>Ustadz</th><th>Paraf</th></tr></thead>
                @forelse ($rows as $m)
                    <tr><td>{{ $m->tanggal->format('d/m/Y') }}</td><td>{{ $m->label_sesi }}</td><td>{{ $m->label_posisi }}</td><td>@include('pages.pondok.mutabaah._nilai', ['m' => $m])</td>
                        <td class="small wrap">{{ $m->catatan }}</td><td class="small">{{ $m->ustadz?->name }}</td><td class="small">{{ $m->penandatangan?->name ?? '–' }}</td></tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-3">Tidak ada catatan pada bulan ini.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
@endsection
