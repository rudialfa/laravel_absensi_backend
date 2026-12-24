{{-- C8: laporan bulanan karyawan --}}
@extends('layouts.tenant')
@section('title', 'Laporan Bulanan')
@section('header-action')
    <form method="GET" class="form-inline">
        <select name="tahun" class="form-control form-control-sm mr-2">@for ($t = now()->year; $t >= 2024; $t--)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endfor</select>
        <button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('karyawan.bulanan.export', ['tahun' => $tahun]) }}" class="btn btn-sm btn-light mr-2"><i class="fas fa-file-pdf"></i> PDF</a>
        <a href="{{ route('karyawan.bulanan.create') }}" class="btn btn-sm btn-success"><i class="fas fa-plus"></i> Buat laporan</a>
    </form>
@endsection
@section('main')
    <div class="mb-3 small">
        <span class="badge badge-light mr-1">Total: <b>{{ $ringkas['total'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Disetujui: <b>{{ $ringkas['approved'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Menunggu HR: <b>{{ $ringkas['submitted'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Ditolak: <b>{{ $ringkas['rejected'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Draft: <b>{{ $ringkas['draft'] ?? 0 }}</b></span>
        <span class="badge badge-light">Rata-rata nilai: <b>{{ $ringkas['avg_score'] ?? 0 }}</b></span>
    </div>
    @if (! empty($ringkas['missing_months']))
        <div class="alert alert-light small">Belum ada laporan:
            @foreach ($ringkas['missing_months'] as $m)<a href="{{ route('karyawan.bulanan.create', ['bulan' => sprintf('%04d-%02d', $tahun, $m['month'])]) }}" class="badge badge-warning mr-1">{{ $m['label'] }}</a>@endforeach
        </div>
    @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Bulan</th><th>Target</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
            @forelse ($isi as $x)
                <tr>
                    <td>{{ $x['period_label'] ?? '' }}</td>
                    <td class="wrap small">{{ \Illuminate\Support\Str::limit((string) ($x['target'] ?? ''), 120) }}</td>
                    <td>@include('pages.karyawan.c8._status', ['s' => $x['status'] ?? 'draft'])</td>
                    <td>{{ ($x['status'] ?? '') === 'approved' ? ($x['score'] ?? 0) : '–' }}</td>
                    <td><a href="{{ route('karyawan.bulanan.edit', $x['id']) }}" class="btn btn-sm btn-light">{{ ! empty($x['can_edit']) ? 'Buka / edit' : 'Lihat' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">Belum ada laporan bulanan di tahun ini.</td></tr>
            @endforelse
        </table>
    </div></div></div>
@endsection
