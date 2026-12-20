@extends('layouts.tenant')
@section('title', 'Riwayat Absensi')
@section('header-action')
    <a href="{{ route('hr.attendance.employee.pdf', ['user' => $karyawan->id, 'bulan' => $bulan]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-end justify-content-between">
            <div class="mb-2">
                <h5 class="mb-0">{{ $karyawan->name }}</h5>
                <div class="text-muted">{{ trim($karyawan->position . ($karyawan->department ? ' · ' . $karyawan->department : '')) }}</div>
            </div>
            <form class="form-inline no-print mb-2" method="GET">
                <input type="month" name="bulan" class="form-control mr-2" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}">
                <button class="btn btn-primary">Tampilkan</button>
                <a href="{{ route('hr.attendance.recap', ['bulan' => $bulan]) }}" class="btn btn-link">&laquo; Rekap</a>
            </form>
        </div>
        @if ($rekap)
            <div class="card-body pt-0">
                <span class="badge badge-kode-hadir">Hadir {{ $rekap['hadir'] }}</span>
                <span class="badge badge-kode-terlambat">Terlambat {{ $rekap['terlambat'] }}x ({{ $rekap['menit_telat'] }} mnt)</span>
                <span class="badge badge-kode-izin">Izin {{ $rekap['izin'] }}</span>
                <span class="badge badge-kode-cuti">Cuti {{ $rekap['cuti'] }}</span>
                <span class="badge badge-kode-tidak_hadir">Tanpa keterangan {{ $rekap['tanpa_keterangan'] }}</span>
                @if ($rekap['menit_lembur'])<span class="badge badge-light">Lembur {{ $rekap['menit_lembur'] }} mnt</span>@endif
            </div>
        @endif
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Pulang cepat</th><th>Cara</th><th>Foto</th><th>Catatan</th></tr></thead>
                    <tbody>
                    @forelse ($hari as $x)
                        <tr>
                            <td>{{ $x['tanggal']->translatedFormat('D, d M') }}</td>
                            <td><span class="badge badge-kode-{{ $x['kode'] }}">{{ $x['label'] }}</span></td>
                            <td>{{ $x['masuk'] ?? '–' }}</td>
                            <td>{{ $x['pulang'] ?? '–' }}</td>
                            <td>{{ $x['telat'] ? $x['telat'] . ' mnt' : '–' }}</td>
                            <td>{{ $x['pulang_cepat'] ? $x['pulang_cepat'] . ' mnt' : '–' }}</td>
                            <td>{{ $x['cara'] ?? '–' }}</td>
                            <td>
                                @include('pages.hr._foto', ['path' => $x['foto_masuk'], 'judul' => 'Foto masuk'])
                                @if ($x['foto_pulang']) @include('pages.hr._foto', ['path' => $x['foto_pulang'], 'judul' => 'Foto pulang']) @endif
                            </td>
                            <td class="wrap small">{{ $x['catatan'] ?: ($x['izin'] ?: '') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada hari di bulan ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
