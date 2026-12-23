@extends('layouts.tenant')
@section('title', 'Absensi ' . $u->name)
@section('header-action')
    <a href="{{ route('pondok.web.santri.show', $u->id) }}" class="btn btn-outline-secondary">&laquo; {{ $u->name }}</a>
    <a href="{{ route('pondok.web.santri.attendance.pdf', [$u->id, 'bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <form class="form-inline mb-2" method="GET"><label class="mr-2">Bulan</label>
                <input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}"><button class="btn btn-sm btn-primary">Tampilkan</button></form>
            @if ($rekap)Hadir {{ $rekap['hadir'] }} &middot; terlambat {{ $rekap['terlambat'] }} ({{ $rekap['menit_telat'] }} mnt) &middot; izin {{ $rekap['izin'] }} &middot; tanpa keterangan {{ $rekap['tanpa_keterangan'] }}@endif
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <table class="table table-striped table-sm mb-0">
                <thead><tr><th>Tanggal</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Keterangan</th></tr></thead>
                <tbody>
                @forelse ($hari as $h)
                    <tr><td>{{ $h['tanggal']->translatedFormat('D, d/m') }}</td><td><span class="badge badge-kode-{{ $h['kode'] }}">{{ $h['label'] }}</span></td>
                        <td>{{ $h['masuk'] ?? '–' }}</td><td>{{ $h['pulang'] ?? '–' }}</td><td class="small wrap">{{ $h['izin'] }}</td></tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Belum ada hari yang dihitung.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
