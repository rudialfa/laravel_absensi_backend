{{-- C10b: analitik satu santri per bulan --}}
@extends('layouts.tenant')
@section('title', 'Analitik ' . ($d['santri']['name'] ?? 'santri'))
@php
    $s = (array) ($d['summary'] ?? []); $m = (array) ($d['mutabaah_summary'] ?? []);
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->timezone(config('app.timezone'))->format('d/m/Y') : '';
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tidak hadir'];
@endphp
@section('header-action')
    <form method="GET" class="form-inline"><input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('pondok.web.analytics', ['bulan' => $bulan->format('Y-m')]) }}" class="btn btn-sm btn-light">&laquo; Analitik</a></form>
@endsection
@section('main')
    <div class="mb-3">
        @foreach (['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'alpha' => 'Tidak hadir', 'izin' => 'Izin'] as $k => $v)<span class="badge badge-light mr-1">{{ $v }}: <b>{{ $s[$k] ?? 0 }}</b></span>@endforeach
        <span class="badge badge-light mr-1">Telat: <b>{{ $s['total_late_minutes'] ?? 0 }} mnt</b></span>
        <span class="badge badge-light">Ngaji: <b>{{ $m['total_sesi'] ?? 0 }} sesi</b> (lanjut {{ $m['total_lanjut'] ?? 0 }}, ulang {{ $m['total_ulang'] ?? 0 }})</span>
    </div>
    <div class="row">
        <div class="col-lg-6"><div class="card"><div class="card-header"><h4>Kehadiran</h4></div><div class="card-body p-0"><table class="table table-sm table-striped mb-0">
            @forelse ($d['attendances'] ?? [] as $a)<tr><td>{{ $tgl($a['date'] ?? null) }}</td><td>{{ $jam($a['time_in'] ?? null) }} – {{ $jam($a['time_out'] ?? null) }}</td><td class="small">{{ $label[$a['status'] ?? ''] ?? ($a['status'] ?? '') }}@if ((int) ($a['late_minutes'] ?? 0) > 0) ({{ (int) $a['late_minutes'] }} mnt) @endif</td></tr>
            @empty<tr><td class="text-center text-muted py-4">Belum ada kehadiran.</td></tr>@endforelse
        </table></div></div></div>
        <div class="col-lg-6">
            <div class="card"><div class="card-header"><h4>Mutaba'ah</h4></div><div class="card-body p-0"><table class="table table-sm table-striped mb-0">
                @forelse ($d['mutabaah'] ?? [] as $x)<tr><td>{{ $tgl($x['tanggal'] ?? null) }} {{ ucfirst((string) ($x['sesi'] ?? '')) }}</td><td>{{ ucfirst((string) ($x['kitab'] ?? '')) }} {{ $x['jilid'] ?? '' }} hal. {{ $x['halaman_dari'] ?? '' }}{{ ! empty($x['halaman_sampai']) && $x['halaman_sampai'] != ($x['halaman_dari'] ?? null) ? '–' . $x['halaman_sampai'] : '' }}</td><td><b>{{ $x['keterangan'] ?? '' }}</b></td></tr>
                @empty<tr><td class="text-center text-muted py-4">Belum ada catatan ngaji.</td></tr>@endforelse
            </table></div></div>
            <div class="card"><div class="card-header"><h4>Izin</h4></div><div class="card-body small">
                @forelse ($d['permissions'] ?? [] as $p)<div>{{ $tgl($p['date_permission'] ?? null) }} · {{ $p['reason'] ?? '' }} · {{ ($p['is_approved'] ?? null) === true ? 'disetujui' : (($p['is_approved'] ?? null) === false ? 'ditolak' : 'menunggu') }}</div>
                @empty<div class="text-muted">Tidak ada izin.</div>@endforelse
            </div></div>
        </div>
    </div>
@endsection
