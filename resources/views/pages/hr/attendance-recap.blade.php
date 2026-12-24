@extends('layouts.tenant')
@section('title', 'Rekap Absensi Bulanan')
@php
    $awal = $rekap['awal'];
    $jam = fn (int $m) => $m >= 60 ? intdiv($m, 60) . ' j ' . ($m % 60) . ' m' : $m . ' m';
@endphp
@section('header-action')
    <a href="{{ route('hr.attendance.recap.export', ['bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF tabel</a>
    <a href="{{ route('hr.attendance.recap.pdf', ['bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <form class="form-row align-items-end no-print" method="GET">
                <div class="col-sm-3 mb-2">
                    <label class="mb-1">Bulan</label>
                    <input type="month" name="bulan" class="form-control" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}">
                </div>
                <div class="col-sm-2 mb-2"><button class="btn btn-primary btn-block">Tampilkan</button></div>
            </form>
            <div class="text-muted small">
                {{ $awal->translatedFormat('F Y') }} &middot; {{ $rekap['hari_kerja'] }} hari kerja dihitung (sampai {{ $rekap['akhir']->min(today())->translatedFormat('d F') }}).
                "Tanpa keterangan" = hari kerja tanpa absen, izin, atau cuti.
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead>
                        <tr>
                            <th>#</th><th>Nama</th><th class="text-center">Hadir</th><th class="text-center">Tepat</th><th class="text-center">Terlambat</th>
                            <th class="text-center">Pulang cepat</th><th class="text-center">Izin</th><th class="text-center">Cuti</th>
                            <th class="text-center">Tanpa ket.</th><th class="text-center">Lembur</th><th class="text-center">Lewat scan</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($rekap['rows'] as $x)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                <a href="{{ route('hr.attendance.employee', ['user' => $x['user']->id, 'bulan' => $bulan]) }}" class="font-weight-bold">{{ $x['user']->name }}</a>
                                <div class="small text-muted">{{ $x['user']->position }}</div>
                            </td>
                            <td class="text-center font-weight-bold">{{ $x['hadir'] }}</td>
                            <td class="text-center">{{ $x['tepat'] }}</td>
                            <td class="text-center">{{ $x['terlambat'] }}@if ($x['menit_telat'])<div class="small text-muted">{{ $jam($x['menit_telat']) }}</div>@endif</td>
                            <td class="text-center">{{ $x['pulang_cepat'] }}@if ($x['menit_pulang_cepat'])<div class="small text-muted">{{ $jam($x['menit_pulang_cepat']) }}</div>@endif</td>
                            <td class="text-center">{{ $x['izin'] }}</td>
                            <td class="text-center">{{ $x['cuti'] }}</td>
                            <td class="text-center {{ $x['tanpa_keterangan'] ? 'text-danger font-weight-bold' : '' }}">{{ $x['tanpa_keterangan'] }}</td>
                            <td class="text-center">{{ $x['menit_lembur'] ? $jam($x['menit_lembur']) : '–' }}</td>
                            <td class="text-center">{{ $x['lewat_scan'] ?: '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="text-center text-muted py-4">Belum ada karyawan aktif.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
