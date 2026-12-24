@extends('layouts.tenant')
@section('title', 'Rekap Absensi Santri')
@section('header-action')
    <a href="{{ route('pondok.web.attendance.index') }}" class="btn btn-outline-secondary">&laquo; Harian</a>
    <a href="{{ route('pondok.web.attendance.recap.export', ['bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF tabel</a>
    <a href="{{ route('pondok.web.attendance.recap.pdf', ['bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <form class="form-inline mb-2" method="GET"><label class="mr-2">Bulan</label>
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-primary">Tampilkan</button></form>
            <small class="text-muted">{{ $rekap['awal']->translatedFormat('F Y') }} &middot; {{ $rekap['hari_kerja'] }} hari dihitung. "Tanpa keterangan" = hari tanpa absen dan tanpa izin yang disetujui.</small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>#</th><th>Nama</th><th>Kelas</th><th class="text-center">Hadir</th><th class="text-center">Tepat</th><th class="text-center">Terlambat</th>
                        <th class="text-center">Pulang cepat</th><th class="text-center">Izin</th><th class="text-center">Tanpa ket.</th></tr></thead>
                    <tbody>
                    @forelse ($rekap['rows'] as $x)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><a href="{{ route('pondok.web.santri.attendance', [$x['user']->id, 'bulan' => $bulan]) }}">{{ $x['user']->name }}</a></td><td>{{ $x['user']->department }}</td>
                            <td class="text-center">{{ $x['hadir'] }}</td><td class="text-center">{{ $x['tepat'] }}</td>
                            <td class="text-center">{{ $x['terlambat'] }}@if ($x['menit_telat'])<div class="small text-muted">{{ $x['menit_telat'] }} mnt</div>@endif</td>
                            <td class="text-center">{{ $x['pulang_cepat'] }}</td><td class="text-center">{{ $x['izin'] }}</td><td class="text-center">{{ $x['tanpa_keterangan'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada santri.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
