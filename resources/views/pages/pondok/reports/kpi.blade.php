@extends('layouts.tenant')
@section('title', 'Laporan & Nilai Santri')
@section('header-action')
    <a href="{{ route('pondok.web.reports.pdf', ['jenis' => 'nilai', 'bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    @include('pages.pondok.reports._tabs', ['aktif' => 'nilai'])
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-inline mb-2" method="GET"><label class="mr-2">Bulan</label>
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-primary mr-2">Tampilkan</button></form>
            <form method="POST" action="{{ route('pondok.web.reports.kpi.generate') }}" class="d-inline">@csrf<input type="hidden" name="bulan" value="{{ $bulan }}">
                <button class="btn btn-outline-success btn-sm">Hitung ulang nilai {{ $periode }}</button></form>
            <small class="text-muted d-block mt-1">Nilai = persen target harian yang tercapai (hanya hari yang capaian sorenya sudah diisi).</small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <table class="table table-striped table-sm mb-0">
                <thead><tr><th>#</th><th>Santri</th><th>Kelas</th><th>Target harian</th><th>Tercapai</th><th>Nilai</th></tr></thead>
                @forelse ($rows as $s)
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $s->user?->name }}</td><td>{{ $s->user?->department }}</td><td>{{ (int) $s->total_targets }}</td>
                        <td>{{ (int) $s->targets_achieved }}</td><td class="font-weight-bold">{{ number_format((float) $s->final_score, 1) }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum dihitung untuk bulan ini.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
@endsection
