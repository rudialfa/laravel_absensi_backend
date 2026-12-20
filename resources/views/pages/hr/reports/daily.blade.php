@extends('layouts.tenant')
@section('title', 'Laporan Kerja Harian')
@section('header-action')<a href="{{ route('hr.reports.daily.export', ['bulan' => $tgl->format('Y-m')]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel {{ $tgl->translatedFormat('F Y') }}</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
            <form class="form-inline mb-2" method="GET">
                <input type="date" name="tanggal" class="form-control mr-2" value="{{ $tgl->toDateString() }}" max="{{ now()->toDateString() }}">
                <button class="btn btn-primary">Tampilkan</button>
            </form>
            <div class="mb-2">
                <span class="badge badge-light">{{ $ringkas['total'] }} karyawan</span>
                <span class="badge badge-primary">Isi target pagi {{ $ringkas['pagi'] }}</span>
                <span class="badge badge-info">Isi capaian sore {{ $ringkas['sore'] }}</span>
                <span class="badge badge-success">Tercapai {{ $ringkas['tercapai'] }}</span>
            </div>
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
@endsection
