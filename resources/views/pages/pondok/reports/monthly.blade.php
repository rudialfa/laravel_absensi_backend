@extends('layouts.tenant')
@section('title', 'Laporan & Nilai Santri')
@section('header-action')
    <a href="{{ route('pondok.web.reports.pdf', ['jenis' => 'bulanan', 'bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    @include('pages.pondok.reports._tabs', ['aktif' => 'bulanan'])
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-inline mb-2" method="GET"><label class="mr-2">Bulan</label>
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-primary">Tampilkan</button></form>
            <small class="text-muted">{{ $periode }} &middot; {{ $rows->count() }} laporan dikirim &middot; {{ $belum->count() }} santri belum mengirim.</small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Santri</th><th>Target</th><th>Capaian</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td>{{ $r->user?->name }}<div class="small text-muted">{{ $r->user?->department }}</div></td>
                            <td class="wrap small">{{ \Illuminate\Support\Str::limit($r->target, 80) }}</td><td class="wrap small">{{ \Illuminate\Support\Str::limit($r->achievement, 80) }}</td>
                            <td><span class="badge badge-{{ ['submitted' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$r->status] ?? 'light' }}">{{ $r->status_label }}</span></td>
                            <td>{{ $r->status === 'approved' ? number_format((float) $r->score, 1) : '–' }}</td>
                            <td class="text-right"><a href="{{ route('pondok.web.reports.monthly.show', $r->id) }}" class="btn btn-sm btn-outline-primary">{{ $r->status === 'submitted' ? 'Nilai' : 'Buka' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada laporan bulanan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @if ($belum->isNotEmpty())
        <p class="small text-muted">Belum mengirim: {{ $belum->pluck('name')->implode(', ') }}</p>
    @endif
@endsection
