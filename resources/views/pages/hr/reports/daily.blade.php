@extends('layouts.tenant')
@section('title', 'Laporan Kerja Harian')
{{-- C2: rentang tanggal (dari - sampai), saring karyawan & status; unduhan mengikuti filter --}}
@section('header-action')<a href="{{ route('hr.reports.daily.export', array_filter(['dari' => $rg['dari']->toDateString(), 'sampai' => $rg['sampai']->toDateString(), 'karyawan' => $pilih ?: null, 'status' => $status ?: null])) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh {{ \App\Support\Web\LaporanHarianRentang::label($rg['dari'], $rg['sampai']) }}</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    @include('pages.partials.laporan-harian-rentang', ['routeIndex' => 'hr.reports.index', 'routeShow' => 'hr.reports.daily.show', 'orangParam' => 'karyawan', 'orangLabel' => 'Karyawan'])
    @if ($mode === 'hari')
    <div class="card">
        <div class="card-body py-2">
            <span class="badge badge-light">{{ $ringkas['total'] }} karyawan</span>
            <span class="badge badge-primary">Isi target pagi {{ $ringkas['pagi'] }}</span>
            <span class="badge badge-info">Isi capaian sore {{ $ringkas['sore'] }}</span>
            <span class="badge badge-success">Tercapai {{ $ringkas['tercapai'] }}</span>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Target pagi</th><th>Capaian sore</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $x)
                        @php $r = $x['r']; @endphp
                        <tr>
                            <td class="font-weight-bold">{{ $x['user']->name }}<div class="small text-muted font-weight-normal">{{ $x['user']->department }}</div></td>
                            <td class="wrap small">{{ $r ? \Illuminate\Support\Str::limit($r->target, 120) : '–' }}</td>
                            <td class="wrap small">{{ $r && $r->achievement !== null ? \Illuminate\Support\Str::limit($r->achievement, 120) : '–' }}</td>
                            <td>
                                @if (! $r)<span class="badge badge-light">Belum mengisi</span>
                                @elseif ($r->achievement === null)<span class="badge badge-warning">Menunggu sore</span>
                                @elseif ($r->is_achieved)<span class="badge badge-success">Tercapai</span>
                                @else<span class="badge badge-danger">Tidak tercapai</span>@endif
                                @if ($r)<a href="{{ route('hr.reports.daily.show', $r->id) }}" class="ml-1 small">detail</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada karyawan aktif.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
@endsection
