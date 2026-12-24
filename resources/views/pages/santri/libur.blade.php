{{-- C10: hari libur pondok --}}
@extends('layouts.tenant')
@section('title', 'Hari Libur')
@php $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->timezone(config('app.timezone'))->format('d/m/Y') : ''; @endphp
@section('header-action')
    <form method="GET" class="form-inline"><select name="tahun" class="form-control form-control-sm mr-2">@for ($t = now()->year + 1; $t >= 2024; $t--)<option value="{{ $t }}" @selected($t === $tahun)>{{ $t }}</option>@endfor</select><button class="btn btn-sm btn-primary">Tampilkan</button></form>
@endsection
@section('main')
    <div class="card"><div class="card-body p-0"><table class="table table-sm table-striped mb-0 tw-table">
        <thead><tr><th>Nama</th><th>Tanggal</th><th>Lama</th><th>Keterangan</th></tr></thead>
        @forelse ($isi as $l)
            <tr class="{{ ! empty($l['is_active_today']) ? 'table-info' : '' }}">
                <td>{{ $l['name'] ?? '' }}</td>
                <td class="small">{{ $tgl($l['start_date'] ?? null) }}@if (($l['end_date'] ?? null) && $tgl($l['end_date']) !== $tgl($l['start_date'] ?? null)) – {{ $tgl($l['end_date']) }} @endif</td>
                <td class="small">{{ $l['total_days'] ?? 1 }} hari</td>
                <td class="small">{{ $l['note'] ?? '' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-5">Tidak ada hari libur di tahun ini.</td></tr>
        @endforelse
    </table></div></div>
@endsection
