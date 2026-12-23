@extends('layouts.tenant')
@section('title', 'Laporan Harian ' . $r->user?->name)
@section('header-action')
    <a href="{{ route('pondok.web.reports.index', ['tanggal' => $r->date?->format('Y-m-d')]) }}" class="btn btn-outline-secondary">&laquo; Laporan harian</a>
@endsection
@section('main')
    <div class="card" style="max-width:820px">
        <div class="card-body">
            <p class="text-muted">{{ $r->date?->translatedFormat('l, d F Y') }} &middot; {{ $r->user?->department }}</p>
            <h6>Target pagi</h6><p class="wrap">{{ $r->target }}</p>
            <h6>Capaian sore</h6><p class="wrap">{{ $r->achievement ?? 'Belum diisi.' }}</p>
            @if ($r->achievement !== null && ! $r->is_achieved && $r->reason_not_achieved)<h6>Alasan tidak tercapai</h6><p class="wrap">{{ $r->reason_not_achieved }}</p>@endif
            @if ($r->attachment_url)<a href="{{ $r->attachment_url }}" target="_blank" rel="noopener">Lampiran</a>@endif
        </div>
    </div>
    <div class="card" style="max-width:820px">
        <div class="card-header"><h4>Laporan sebelumnya</h4></div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                @forelse ($riwayat as $x)
                    <tr><td><a href="{{ route('pondok.web.reports.daily.show', $x->id) }}">{{ $x->date?->format('d/m/Y') }}</a></td><td class="wrap small">{{ \Illuminate\Support\Str::limit($x->target, 80) }}</td>
                        <td>{{ $x->achievement === null ? 'belum diisi sore' : ($x->is_achieved ? 'tercapai' : 'tidak tercapai') }}</td></tr>
                @empty
                    <tr><td class="text-muted text-center py-3">Belum ada.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
@endsection
