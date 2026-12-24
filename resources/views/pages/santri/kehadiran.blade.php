{{-- C10: riwayat kehadiran santri per bulan --}}
@extends('layouts.tenant')
@section('title', 'Kehadiran')
@php
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tidak hadir'];
@endphp
@section('header-action')
    <form method="GET" class="form-inline"><input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-sm btn-primary">Tampilkan</button></form>
@endsection
@section('main')
    <div class="mb-3 small">
        @foreach (['hadir', 'terlambat', 'izin', 'alpha'] as $k)<span class="badge badge-light mr-1">{{ $ringkas[$k]['label'] ?? $k }}: <b>{{ $ringkas[$k]['count'] ?? 0 }}</b></span>@endforeach
        <span class="badge badge-light">Total telat: <b>{{ $ringkas['total_late_minutes'] ?? 0 }} menit</b></span>
    </div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Tanggal</th><th>Masuk</th><th>Pulang</th><th>Status</th></tr></thead>
            @forelse ($isi as $a)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($a['date'])->timezone(config('app.timezone'))->format('d/m/Y') }}</td>
                    <td>{{ $jam($a['time_in'] ?? null) }}</td>
                    <td>{{ $jam($a['time_out'] ?? null) }}</td>
                    <td>{{ $label[$a['status'] ?? ''] ?? ($a['status'] ?? '') }}@if ((int) ($a['late_minutes'] ?? 0) > 0) ({{ (int) $a['late_minutes'] }} mnt) @endif</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-muted py-5">Belum ada kehadiran di bulan ini.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    <p class="small text-muted">Absen masuk / pulang memakai aplikasi HP (verifikasi wajah).</p>
@endsection
