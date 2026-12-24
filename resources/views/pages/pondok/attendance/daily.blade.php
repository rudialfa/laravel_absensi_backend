@extends('layouts.tenant')
@section('title', 'Absensi Santri')
@php $r = $hari['ringkas']; $tgl = $hari['tanggal']; $C = \App\Http\Controllers\Web\Pondok\PondokAttendanceController::class; @endphp
@section('header-action')
    <a href="{{ route('pondok.web.attendance.recap') }}" class="btn btn-outline-primary">Rekap bulanan</a>
    <a href="{{ route('pondok.web.attendance.export', request()->query()) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body">
            <form class="form-row align-items-end" method="GET">
                <div class="col-sm-3 mb-2"><label class="mb-1">Tanggal</label><input type="date" name="tanggal" class="form-control" value="{{ $tgl->toDateString() }}" max="{{ now()->toDateString() }}"></div>
                <div class="col-sm-3 mb-2"><label class="mb-1">Status</label><select name="status" class="form-control">
                    @foreach ($C::STATUS as $k => $v)<option value="{{ $k }}" @selected($filter === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-sm-2 mb-2"><label class="mb-1">Kelas</label><select name="kelas" class="form-control"><option value="">Semua</option>
                    @foreach ($kelas as $k)<option value="{{ $k }}" @selected(request('kelas') === $k)>{{ $k }}</option>@endforeach</select></div>
                <div class="col-sm-2 mb-2"><label class="mb-1">Cari</label><input type="text" name="q" class="form-control" value="{{ $cari }}" placeholder="Nama / kamar"></div>
                <div class="col-sm-2 mb-2"><button class="btn btn-primary btn-block">Tampilkan</button></div>
            </form>
            <div class="mt-2"><span class="font-weight-bold">{{ $tgl->translatedFormat('l, d F Y') }}</span>
                @if ($hari['libur'])<span class="badge badge-kode-libur ml-2">Libur: {{ $hari['libur'] }}</span>@endif</div>
            <div class="mt-2">
                <span class="badge badge-kode-hadir">Hadir {{ $r['hadir'] }}</span> <span class="badge badge-kode-terlambat">Terlambat {{ $r['terlambat'] }}</span>
                <span class="badge badge-kode-izin">Izin {{ $r['izin'] }}</span> <span class="badge badge-kode-belum">Belum {{ $r['belum'] }}</span>
                <span class="badge badge-kode-tidak_hadir">Tidak hadir {{ $r['tidak_hadir'] }}</span>
            </div>
            <small class="text-muted d-block mt-2">Absen santri dilakukan di aplikasi HP (lokasi + wajah).
                @if (\Illuminate\Support\Facades\Route::has('pondok.web.mark')) {{-- C10c --}}
                    Bila HP santri tidak ada, ustadz bisa <a href="{{ route('pondok.web.mark') }}" class="font-weight-bold">tandai absen santri lewat web</a> (foto + lokasi).
                @endif
            </small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>#</th><th>Nama</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Cara</th><th>Keterangan</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $x)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><a href="{{ route('pondok.web.santri.attendance', [$x['user']->id, 'bulan' => $tgl->format('Y-m')]) }}" class="font-weight-bold">{{ $x['user']->name }}</a>
                                <div class="small text-muted">{{ trim($x['user']->department . ($x['user']->position ? ' · ' . $x['user']->position : '')) }}</div></td>
                            <td><span class="badge badge-kode-{{ $x['kode'] }}">{{ $x['label'] }}</span></td>
                            <td>{{ $x['masuk'] ?? '–' }}</td><td>{{ $x['pulang'] ?? '–' }}</td><td>{{ $x['telat'] ? $x['telat'] . ' mnt' : '–' }}</td>
                            <td class="small">{{ $x['cara'] ?? '–' }}</td><td class="small wrap">{{ $x['izin'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data untuk pilihan ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
