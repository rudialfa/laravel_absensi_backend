@extends('layouts.tenant')
@section('title', 'Laporan Bulanan ' . $periode)
@php $warna = ['submitted' => 'badge-warning', 'approved' => 'badge-success', 'rejected' => 'badge-danger']; @endphp
@section('header-action')<a href="{{ route('hr.reports.monthly.export', ['bulan' => $bulan]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
            <form class="form-inline mb-2" method="GET">
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}">
                <select name="status" class="form-control mr-2"><option value="">Semua</option>@foreach (['submitted' => 'Menunggu dinilai', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'] as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach</select>
                <button class="btn btn-primary">Tampilkan</button>
            </form>
            <div class="mb-2">
                <span class="badge badge-warning">Menunggu {{ $jumlah['submitted'] ?? 0 }}</span>
                <span class="badge badge-success">Disetujui {{ $jumlah['approved'] ?? 0 }}</span>
                <span class="badge badge-danger">Ditolak {{ $jumlah['rejected'] ?? 0 }}</span>
                <span class="ml-2">Rata-rata nilai: <b>{{ $rata }}</b></span>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-lg-8">
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Capaian</th><th>Dikirim</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td class="font-weight-bold">{{ $r->user?->name }}<div class="small text-muted font-weight-normal">{{ $r->user?->department }}</div></td>
                            <td class="wrap small">{{ \Illuminate\Support\Str::limit($r->achievement, 100) }}</td>
                            <td class="small">{{ optional($r->submitted_at)->format('d/m/Y') }}</td>
                            <td><span class="badge {{ $warna[$r->status] ?? 'badge-light' }}">{{ $r->status_label }}</span></td>
                            <td>{{ $r->status === 'approved' ? (float) $r->score : '–' }}</td>
                            <td class="text-right"><a href="{{ route('hr.reports.monthly.show', $r->id) }}" class="btn btn-sm {{ $r->status === 'submitted' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $r->status === 'submitted' ? 'Nilai' : 'Detail' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada laporan bulanan yang dikirim.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div></div></div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Belum mengirim ({{ $belum->count() }})</h4></div>
                <div class="card-body">@forelse ($belum as $u)<span class="badge badge-light mb-1">{{ $u->name }}</span> @empty<span class="text-muted">Semua sudah mengirim.</span>@endforelse</div>
            </div>
        </div>
    </div>
@endsection
