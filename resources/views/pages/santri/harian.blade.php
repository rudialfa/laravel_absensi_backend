{{-- C10: laporan harian santri (target pagi + pencapaian sore) --}}
@extends('layouts.tenant')
@section('title', 'Laporan Harian')
@php
    $r = (array) ($hariIni['data'] ?? []);
    $progres = fn ($x) => ($x['achievement'] ?? null) === null ? ['warning', 'Sore belum diisi'] : (! empty($x['is_achieved']) ? ['success', 'Tercapai'] : ['danger', 'Tidak tercapai']);
@endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}">
        <button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('santri.web.harian.export', ['bulan' => $bulan->format('Y-m')]) }}" class="btn btn-sm btn-light"><i class="fas fa-file-pdf"></i> PDF</a>
    </form>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Hari ini · {{ now()->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    @if (! $r)
                        <form method="POST" action="{{ route('santri.web.harian.store') }}">
                            @csrf
                            <div class="form-group"><label>Target hari ini (pagi)</label><textarea name="target" class="form-control" rows="4" minlength="3" maxlength="5000" required>{{ old('target') }}</textarea></div>
                            <button class="btn btn-primary btn-block"><i class="fas fa-save"></i> Simpan target</button>
                        </form>
                    @else
                        <div class="small text-muted">Target pagi</div>
                        <p class="wrap">{{ $r['target'] ?? '' }}</p>
                        @if (($r['achievement'] ?? null) !== null)
                            <div class="small text-muted">Pencapaian sore</div>
                            <p class="wrap mb-1">{{ $r['achievement'] }}</p>
                            <span class="badge badge-{{ ! empty($r['is_achieved']) ? 'success' : 'danger' }}">{{ ! empty($r['is_achieved']) ? 'Target tercapai' : 'Target tidak tercapai' }}</span>
                            @if (! empty($r['reason_not_achieved']))<div class="small text-muted mt-1">Alasan: {{ $r['reason_not_achieved'] }}</div>@endif
                            <details class="mt-3"><summary class="small text-primary">Perbaiki pencapaian</summary>@include('pages.santri._harian-sore', ['id' => (int) $r['id'], 'lama' => $r])</details>
                        @else
                            <hr><h6>Pencapaian sore</h6>
                            @include('pages.santri._harian-sore', ['id' => (int) $r['id']])
                        @endif
                    @endif
                </div>
            </div>
            @if ($kemarin)
                <div class="card border-warning">
                    <div class="card-header"><h4>Kemarin: pencapaian sore belum diisi</h4></div>
                    <div class="card-body"><p class="small mb-2"><b>Target:</b> {{ $kemarin->target }}</p>@include('pages.santri._harian-sore', ['id' => (int) $kemarin->id])</div>
                </div>
            @endif
        </div>
        <div class="col-lg-7">
            <div class="mb-3 small">
                <span class="badge badge-light mr-1">Hari dilaporkan: <b>{{ (int) ($ringkas['total_days'] ?? 0) }}</b></span>
                <span class="badge badge-light mr-1">Tercapai: <b>{{ (int) ($ringkas['total_achieved'] ?? 0) }}</b></span>
                <span class="badge badge-light mr-1">Tidak tercapai: <b>{{ (int) ($ringkas['total_not_achieved'] ?? 0) }}</b></span>
                <span class="badge badge-light mr-1">Sore belum diisi: <b>{{ (int) ($ringkas['total_pending'] ?? 0) }}</b></span>
                <span class="badge badge-light">Capaian: <b>{{ (float) ($ringkas['achievement_rate'] ?? 0) }}%</b></span>
            </div>
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Target</th><th>Pencapaian</th><th>Status</th></tr></thead>
                    @forelse ($isi as $x)
                        @php $p = $progres($x); @endphp
                        <tr>
                            <td class="small">{{ ! empty($x['date']) ? \Illuminate\Support\Carbon::parse($x['date'])->format('d/m/Y') : '' }}</td>
                            <td class="wrap small">{{ $x['target'] ?? '' }}</td>
                            <td class="wrap small">{{ $x['achievement'] ?? '' }}@if (! empty($x['reason_not_achieved']))<div class="text-muted">Alasan: {{ $x['reason_not_achieved'] }}</div>@endif</td>
                            <td><span class="badge badge-{{ $p[0] }}">{{ $p[1] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">Belum ada laporan harian di bulan ini.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
        </div>
    </div>
@endsection
