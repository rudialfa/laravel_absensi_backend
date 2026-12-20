@extends('layouts.tenant')
@section('title', 'Absensi Harian')
@php
    $r = $hari['ringkas'];
    $tgl = $hari['tanggal'];
    $pilihan = ['' => 'Semua', 'hadir' => 'Hadir (termasuk terlambat)', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'cuti' => 'Cuti', 'belum' => 'Belum absen', 'tidak_hadir' => 'Tidak hadir', 'libur' => 'Libur'];
@endphp
@section('header-action')
    <a href="{{ route('hr.attendance.daily.export', ['tanggal' => $tgl->toDateString()]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <form class="form-row align-items-end no-print" method="GET">
                <div class="col-sm-3 mb-2">
                    <label class="mb-1">Tanggal</label>
                    <input type="date" name="tanggal" class="form-control" value="{{ $tgl->toDateString() }}" max="{{ now()->toDateString() }}">
                </div>
                <div class="col-sm-3 mb-2">
                    <label class="mb-1">Status</label>
                    <select name="status" class="form-control">
                        @foreach ($pilihan as $k => $v)<option value="{{ $k }}" @selected($filter === $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-4 mb-2">
                    <label class="mb-1">Cari nama / departemen</label>
                    <input type="text" name="q" class="form-control" value="{{ $cari }}" placeholder="Ketik nama...">
                </div>
                <div class="col-sm-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Tampilkan</button></div>
            </form>
            <div class="mt-2">
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('hr.attendance.daily', ['tanggal' => $tgl->copy()->subDay()->toDateString()]) }}">&laquo; Kemarinnya</a>
                @if ($tgl->lt(today()))
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('hr.attendance.daily', ['tanggal' => $tgl->copy()->addDay()->toDateString()]) }}">Besoknya &raquo;</a>
                @endif
                <span class="ml-2 font-weight-bold">{{ $tgl->translatedFormat('l, d F Y') }}</span>
                @if ($hari['libur'])<span class="badge badge-light ml-2">Libur: {{ $hari['libur'] }}</span>@endif
            </div>
            <div class="mt-3">
                <span class="badge badge-kode-hadir">Hadir {{ $r['hadir'] }}</span>
                <span class="badge badge-kode-terlambat">Terlambat {{ $r['terlambat'] }}</span>
                <span class="badge badge-kode-izin">Izin {{ $r['izin'] }}</span>
                <span class="badge badge-kode-cuti">Cuti {{ $r['cuti'] }}</span>
                <span class="badge badge-kode-belum">Belum {{ $r['belum'] }}</span>
                <span class="badge badge-kode-tidak_hadir">Tidak hadir {{ $r['tidak_hadir'] }}</span>
                @if ($r['libur'])<span class="badge badge-kode-libur">Libur {{ $r['libur'] }}</span>@endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>#</th><th>Nama</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Pulang cepat</th><th>Cara</th><th>Foto</th><th>Catatan</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $x)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>
                                <a href="{{ route('hr.attendance.employee', ['user' => $x['user']->id, 'bulan' => $tgl->format('Y-m')]) }}" class="font-weight-bold">{{ $x['user']->name }}</a>
                                <div class="small text-muted">{{ trim($x['user']->position . ($x['user']->department ? ' · ' . $x['user']->department : '')) }}</div>
                            </td>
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
                        <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data untuk pilihan ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
