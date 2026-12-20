@extends('layouts.tenant')
@section('title', 'KPI ' . $periode)
@section('header-action')<a href="{{ route('hr.reports.kpi.export', ['bulan' => $bulan]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>@endsection
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
            <form class="form-inline mb-2" method="GET">
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}">
                <button class="btn btn-primary">Tampilkan</button>
            </form>
            <form method="POST" action="{{ route('hr.reports.kpi.generate') }}" class="mb-2">@csrf
                <input type="hidden" name="bulan" value="{{ $bulan }}">
                <button class="btn btn-outline-primary"><i class="fas fa-calculator"></i> Hitung / perbarui KPI {{ $periode }}</button>
            </form>
        </div>
        <div class="card-body pt-0 small text-muted">Skor KPI = persentase target harian yang tercapai dalam bulan itu (hanya laporan yang capaian sorenya sudah diisi). Nilai laporan bulanan dari HR ditampilkan sebagai pembanding.</div>
    </div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>#</th><th>Nama</th><th class="text-center">Target harian</th><th class="text-center">Tercapai</th><th>Skor KPI</th><th class="text-center">Nilai laporan bulanan</th></tr></thead>
            <tbody>
            @forelse ($rows as $s)
                @php $skor = (float) $s->final_score; @endphp
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="font-weight-bold">{{ $s->user?->name }}<div class="small text-muted font-weight-normal">{{ $s->user?->department }}</div></td>
                    <td class="text-center">{{ (int) $s->total_targets }}</td>
                    <td class="text-center">{{ (int) $s->targets_achieved }}</td>
                    <td style="min-width:180px"><div class="d-flex align-items-center"><div class="progress flex-grow-1 mr-2" style="height:8px"><div class="progress-bar {{ $skor >= 80 ? 'bg-success' : ($skor >= 50 ? 'bg-warning' : 'bg-danger') }}" style="width: {{ min(100, $skor) }}%"></div></div><b>{{ $skor }}</b></div></td>
                    <td class="text-center">{{ isset($nilaiBulanan[$s->user_id]) ? (float) $nilaiBulanan[$s->user_id] : '–' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Belum ada KPI bulan ini. Tekan "Hitung KPI" setelah karyawan mengisi laporan harian.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div></div>
@endsection
