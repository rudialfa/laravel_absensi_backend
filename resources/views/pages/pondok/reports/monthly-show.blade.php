@extends('layouts.tenant')
@section('title', 'Laporan Bulanan ' . $r->user?->name)
@section('header-action')
    <a href="{{ route('pondok.web.reports.monthly.index', ['bulan' => sprintf('%04d-%02d', $r->year, $r->month)]) }}" class="btn btn-outline-secondary">&laquo; Laporan bulanan</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <p class="text-muted">{{ $r->period_label }} &middot; {{ $r->user?->department }} &middot; <span class="badge badge-light">{{ $r->status_label }}</span></p>
                    @foreach (['target' => 'Target', 'achievement' => 'Capaian', 'problem' => 'Kendala', 'solution' => 'Solusi'] as $k => $v)
                        @if ($r->{$k})<h6>{{ $v }}</h6><p class="wrap">{{ $r->{$k} }}</p>@endif
                    @endforeach
                    @if ($r->attachment_url)<a href="{{ $r->attachment_url }}" target="_blank" rel="noopener">Lampiran</a>@endif
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    @if ($r->status === 'submitted')
                        <form method="POST" action="{{ route('pondok.web.reports.monthly.approve', $r->id) }}" class="mb-3">@csrf
                            <label>Nilai (0-100)</label><input type="number" name="score" class="form-control mb-2 @error('score') is-invalid @enderror" min="0" max="100" step="0.5" required>
                            @error('score')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <button class="btn btn-success btn-block">Setujui</button></form>
                        <form method="POST" action="{{ route('pondok.web.reports.monthly.reject', $r->id) }}" onsubmit="return confirm('Tolak laporan ini? Santri perlu memperbaiki dan mengirim ulang.')">@csrf
                            <button class="btn btn-outline-danger btn-block">Tolak</button></form>
                    @else
                        <p class="mb-1">Status: <b>{{ $r->status_label }}</b></p>
                        @if ($r->status === 'approved')<p class="mb-1">Nilai: <b>{{ number_format((float) $r->score, 1) }}</b></p>@endif
                        <p class="small text-muted mb-0">{{ $r->approver?->name }} {{ $r->approved_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
