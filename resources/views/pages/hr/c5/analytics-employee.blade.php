{{-- C5: analitik kehadiran satu karyawan (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Analitik Karyawan')
@php
    $u = (array) ($d['user'] ?? []);
    $s = (array) ($d['summary'] ?? []);
    // tanggal dari API bisa berbentuk "2026-12-20T17:00:00.000000Z" (UTC) — ubah ke zona waktu aplikasi dulu
    $tgl = fn ($v) => \Illuminate\Support\Carbon::parse((string) $v)->timezone(config('app.timezone'));
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tanpa keterangan', 'overtime' => 'Lembur', 'guest' => 'Tamu'];
@endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan }}">
        <button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('hr.analytics.index', ['bulan' => $bulan]) }}" class="btn btn-sm btn-light">Kembali</a>
    </form>
@endsection
@section('main')
    <div class="card"><div class="card-body">
        <h5 class="mb-0">{{ $u['name'] ?? '' }}</h5>
        <div class="text-muted small">{{ $u['position'] ?? '' }} {{ ! empty($u['department']) ? '· ' . $u['department'] : '' }} · {{ $d['period']['label'] ?? $bulan }}</div>
        <div class="mt-3">
            @foreach (['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'alpha' => 'Tanpa keterangan', 'izin' => 'Izin', 'cuti' => 'Cuti'] as $k => $l)
                <span class="badge badge-light mr-1 mb-1">{{ $l }}: <b>{{ $s[$k] ?? 0 }}</b></span>
            @endforeach
            <span class="badge badge-light mb-1">Lembur: <b>{{ round(((int) ($s['total_lembur_menit'] ?? 0)) / 60, 1) }} jam</b></span>
            <a href="{{ route('hr.attendance.employee', ['user' => $id, 'bulan' => $bulan]) }}" class="btn btn-sm btn-outline-primary float-right">Riwayat absen lengkap</a>
        </div>
    </div></div>
    <div class="row">
        <div class="col-lg-7"><div class="card">
            <div class="card-header"><h4>Absensi</h4></div>
            <div class="card-body p-0"><table class="table table-sm table-striped mb-0">
                <thead><tr><th>Tanggal</th><th>Masuk</th><th>Pulang</th><th>Status</th></tr></thead>
                @forelse ($d['attendances'] ?? [] as $a)
                    <tr><td>{{ $tgl($a['date'])->format('d/m/Y') }}</td><td>{{ substr((string) ($a['time_in'] ?? ''), 0, 5) ?: '–' }}</td><td>{{ substr((string) ($a['time_out'] ?? ''), 0, 5) ?: '–' }}</td><td>{{ $label[$a['status'] ?? ''] ?? ($a['status'] ?? '') }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-3">Belum ada absen bulan ini.</td></tr>
                @endforelse
            </table></div>
        </div></div>
        <div class="col-lg-5">
            <div class="card"><div class="card-header"><h4>Izin</h4></div><div class="card-body p-0"><table class="table table-sm mb-0">
                @forelse ($d['permissions'] ?? [] as $p)
                    <tr><td>{{ $tgl($p['date_permission'])->format('d/m/Y') }}</td><td class="small">{{ $p['reason'] ?? '' }}</td><td>{{ ($p['is_approved'] ?? null) === null ? 'Menunggu' : (($p['is_approved'] ?? false) ? 'Disetujui' : 'Ditolak') }}</td></tr>
                @empty
                    <tr><td class="text-center text-muted py-3">Tidak ada.</td></tr>
                @endforelse
            </table></div></div>
            <div class="card"><div class="card-header"><h4>Cuti disetujui</h4></div><div class="card-body p-0"><table class="table table-sm mb-0">
                @forelse ($d['leaves'] ?? [] as $l)
                    <tr><td>{{ $tgl($l['start_date'])->format('d/m') }} – {{ $tgl($l['end_date'])->format('d/m/Y') }}</td><td class="small">{{ $l['reason'] ?? ($l['type'] ?? '') }}</td></tr>
                @empty
                    <tr><td class="text-center text-muted py-3">Tidak ada.</td></tr>
                @endforelse
            </table></div></div>
        </div>
    </div>
@endsection
