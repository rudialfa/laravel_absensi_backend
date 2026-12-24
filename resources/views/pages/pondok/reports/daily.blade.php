@extends('layouts.tenant')
@section('title', 'Laporan & Nilai Santri')
{{-- C2: rentang tanggal (dari - sampai), saring santri & status; PDF mengikuti rentang --}}
@section('header-action')
    <a href="{{ route('pondok.web.reports.pdf', array_filter(['jenis' => 'harian', 'dari' => $rg['dari']->toDateString(), 'sampai' => $rg['sampai']->toDateString(), 'santri' => $pilih ?: null])) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF {{ \App\Support\Web\LaporanHarianRentang::label($rg['dari'], $rg['sampai']) }}</a>
@endsection
@section('main')
    @include('pages.pondok.reports._tabs', ['aktif' => 'harian'])
    @include('pages.partials.laporan-harian-rentang', ['routeIndex' => 'pondok.web.reports.index', 'routeShow' => 'pondok.web.reports.daily.show', 'orangParam' => 'santri', 'orangLabel' => 'Santri'])
    @if ($mode === 'hari')
    <div class="card">
        <div class="card-body py-2">
            <small class="text-muted">{{ $tgl->translatedFormat('l, d F Y') }} &middot; {{ $ringkas['pagi'] }} dari {{ $ringkas['total'] }} santri mengisi target pagi &middot;
                {{ $ringkas['sore'] }} mengisi capaian sore &middot; {{ $ringkas['tercapai'] }} tercapai. Laporan diisi santri di aplikasi HP.</small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Santri</th><th>Target pagi</th><th>Capaian sore</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $x)
                        <tr>
                            <td>{{ $x['user']->name }}<div class="small text-muted">{{ $x['user']->department }}</div></td>
                            <td class="wrap">@if ($x['r'])<a href="{{ route('pondok.web.reports.daily.show', $x['r']->id) }}">{{ \Illuminate\Support\Str::limit($x['r']->target, 120) }}</a>@else<span class="text-muted small">belum mengisi</span>@endif</td>
                            <td class="wrap small">{{ $x['r']?->achievement }}</td>
                            <td>@if (! $x['r'])<span class="badge badge-light">belum</span>
                                @elseif ($x['r']->achievement === null)<span class="badge badge-warning">belum diisi sore</span>
                                @elseif ($x['r']->is_achieved)<span class="badge badge-success">tercapai</span>
                                @else<span class="badge badge-danger">tidak tercapai</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada santri.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
@endsection
