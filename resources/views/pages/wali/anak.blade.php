{{-- C11: kehadiran anak (hari ini + rekap bulan) --}}
@extends('pages.wali._layout')
@section('title', 'Kehadiran')
@section('main')
    @include('pages.wali._tab', ['aktif' => 'hadir'])
    @if (! $kunci)
        @php $h = $hariIni['attendance'] ?? null; $r = $rekap['summary'] ?? []; @endphp
        <div class="row">
            <div class="col-lg-4">
                <div class="card"><div class="card-header"><h4>Hari ini</h4></div><div class="card-body">
                    @if ($h)
                        <div class="mb-2">@include('pages.wali._status', ['s' => $h['status']])
                            @if ($h['late_minutes'] > 0) <span class="text-warning">terlambat {{ $h['late_minutes'] }} menit</span>@endif</div>
                        <div>Masuk <b>{{ $h['check_in'] ?? '-' }}</b> &middot; Pulang <b>{{ $h['check_out'] ?? '-' }}</b></div>
                        @if ($h['notes'])<div class="text-muted small mt-1">{{ $h['notes'] }}</div>@endif
                    @else
                        <div class="text-muted">{{ $hariIni['note'] ?? 'Belum ada catatan absen hari ini.' }}</div>
                    @endif
                </div></div>
                <div class="card"><div class="card-header"><h4>Rekap {{ $bulan->format('m/Y') }}</h4></div><div class="card-body">
                    <table class="table table-sm mb-0">
                        @foreach (['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'] as $k => $l)
                            <tr><td>{{ $l }}</td><td class="text-right font-weight-bold">{{ (int) ($r[$k] ?? 0) }}</td></tr>
                        @endforeach
                        <tr><td>Total terlambat</td><td class="text-right font-weight-bold">{{ (int) ($r['total_late_minutes'] ?? 0) }} menit</td></tr>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header"><h4>Riwayat absen</h4>
                        <div class="card-header-action"><form method="GET" class="form-inline">
                            <input type="month" name="bulan" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}" class="form-control form-control-sm mr-1">
                            <button class="btn btn-sm btn-primary">Lihat</button></form></div></div>
                    <div class="card-body p-0"><div class="table-responsive">
                        <table class="table table-sm table-striped mb-0 tw-table">
                            <thead><tr><th>Tanggal</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Catatan</th></tr></thead>
                            @forelse ($rekap['days'] ?? [] as $d)
                                <tr>
                                    <td>{{ \Illuminate\Support\Carbon::parse($d['date'])->format('d/m/Y') }}</td>
                                    <td>@include('pages.wali._status', ['s' => $d['status']]) @if ($d['late_minutes'] > 0)<small class="text-warning">{{ $d['late_minutes'] }} mnt</small>@endif</td>
                                    <td>{{ $d['check_in'] ?? '-' }}</td>
                                    <td>{{ $d['check_out'] ?? '-' }}</td>
                                    <td class="wrap small">{{ $d['notes'] ?? '' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada catatan absen di bulan ini.</td></tr>
                            @endforelse
                        </table>
                    </div></div>
                </div>
            </div>
        </div>
    @endif
@endsection
