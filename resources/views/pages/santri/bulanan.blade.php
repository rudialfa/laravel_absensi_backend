{{-- C10: laporan bulanan santri --}}
@extends('layouts.tenant')
@section('title', 'Laporan Bulanan')
@php $namaBulan = fn ($m) => \Illuminate\Support\Carbon::create($tahun, (int) $m, 1)->translatedFormat('F Y'); @endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <select name="tahun" class="form-control form-control-sm mr-2">@for ($t = now()->year; $t >= 2024; $t--)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endfor</select>
        <button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('santri.web.bulanan.export', ['tahun' => $tahun]) }}" class="btn btn-sm btn-light mr-2"><i class="fas fa-file-pdf"></i> PDF</a>
        <a href="{{ route('santri.web.bulanan.create') }}" class="btn btn-sm btn-success"><i class="fas fa-plus"></i> Buat laporan</a>
    </form>
@endsection
@section('main')
    <div class="mb-3 small">
        @foreach (['total' => 'Total', 'approved' => 'Disetujui', 'submitted' => 'Menunggu ustadz', 'rejected' => 'Ditolak', 'draft' => 'Draft', 'avg_score' => 'Rata-rata nilai'] as $k => $v)<span class="badge badge-light mr-1">{{ $v }}: <b>{{ $ringkas[$k] ?? 0 }}</b></span>@endforeach
    </div>
    @if ($belum)
        <div class="alert alert-light small">Belum ada laporan:
            @foreach ($belum as $m)<a href="{{ route('santri.web.bulanan.create', ['bulan' => sprintf('%04d-%02d', $tahun, $m)]) }}" class="badge badge-warning mr-1">{{ $namaBulan($m) }}</a>@endforeach
        </div>
    @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Bulan</th><th>Target</th><th>Status</th><th>Nilai</th><th></th></tr></thead>
            @forelse ($isi as $x)
                <tr>
                    <td>{{ $x['period_label'] ?? '' }}</td>
                    <td class="wrap small">{{ \Illuminate\Support\Str::limit((string) ($x['target'] ?? ''), 120) }}</td>
                    <td>@include('pages.santri._status', ['s' => $x['status'] ?? 'draft'])</td>
                    <td>{{ ($x['status'] ?? '') === 'approved' ? ($x['score'] ?? 0) : '–' }}</td>
                    <td><a href="{{ route('santri.web.bulanan.edit', $x['id']) }}" class="btn btn-sm btn-light">{{ in_array($x['status'] ?? '', ['draft', 'rejected'], true) ? 'Buka / edit' : 'Lihat' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">Belum ada laporan bulanan di tahun ini.</td></tr>
            @endforelse
        </table>
    </div></div></div>
@endsection
