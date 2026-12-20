@extends('layouts.tenant')
@section('title', 'Rekap Absensi Siswa')
@section('header-action')
    <a href="{{ route('school.web.attendance.index') }}" class="btn btn-outline-secondary">&laquo; Absensi harian</a>
    <a href="{{ route('school.web.attendance.export', array_filter(['dari' => $dari, 'sampai' => $sampai, 'kelas' => $kelas?->id])) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-3 mb-2"><label class="small mb-1">Dari</label><input type="date" name="dari" class="form-control" value="{{ $dari }}"></div>
                <div class="col-md-3 mb-2"><label class="small mb-1">Sampai</label><input type="date" name="sampai" class="form-control" value="{{ $sampai }}"></div>
                <div class="col-md-3 mb-2">
                    <label class="small mb-1">Kelas</label>
                    <select name="kelas" class="form-control">
                        <option value="">Semua kelas (per kelas)</option>
                        @foreach ($semuaKelas as $k)<option value="{{ $k->id }}" @selected($kelas?->id === $k->id)>{{ $k->name }} (per siswa)</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Tampilkan</button></div>
            </form>
            <small class="text-muted">Persen hadir = (hadir + terlambat) / hari sekolah. Hari sekolah mengikuti jam sekolah, aturan jam, dan hari libur. Maksimal 366 hari.</small>
        </div>
    </div>
    @if ($pesan)<div class="alert alert-warning">{{ $pesan }}</div>@endif
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    @if ($kelas)
                        <thead><tr><th>NIS</th><th>Nama</th><th>Hari sekolah</th><th>Hadir</th><th>Terlambat</th><th>Menit telat</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Belum tercatat</th><th>% hadir</th></tr></thead>
                        <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td>{{ $r['nis'] }}</td>
                                <td><a href="{{ route('school.web.attendance.student', ['id' => $r['_id'], 'bulan' => substr($sampai, 0, 7)]) }}">{{ $r['nama'] }}</a></td>
                                <td>{{ $r['hari_sekolah'] }}</td><td>{{ $r['hadir'] }}</td><td>{{ $r['terlambat'] }}</td><td>{{ $r['menit_terlambat'] }}</td>
                                <td>{{ $r['izin'] }}</td><td>{{ $r['sakit'] }}</td><td>{{ $r['alpa'] }}</td><td>{{ $r['belum_tercatat'] }}</td>
                                <td class="font-weight-bold">{{ $r['persen_hadir'] === null ? '–' : $r['persen_hadir'] . '%' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center text-muted py-4">Tidak ada data.</td></tr>
                        @endforelse
                        </tbody>
                    @else
                        <thead><tr><th>Kelas</th><th>Wali kelas</th><th>Siswa</th><th>Hari efektif</th><th>Hadir</th><th>Terlambat</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Belum tercatat</th><th>% hadir</th></tr></thead>
                        <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td><a href="{{ route('school.web.attendance.recap', ['dari' => $dari, 'sampai' => $sampai, 'kelas' => $r['_id']]) }}" class="font-weight-bold">{{ $r['kelas'] }}</a></td>
                                <td>{{ $r['wali_kelas'] ?: '–' }}</td><td>{{ $r['jumlah_siswa'] }}</td><td>{{ $r['hari_efektif'] }}</td>
                                <td>{{ $r['hadir'] }}</td><td>{{ $r['terlambat'] }}</td><td>{{ $r['izin'] }}</td><td>{{ $r['sakit'] }}</td><td>{{ $r['alpa'] }}</td><td>{{ $r['belum_tercatat'] }}</td>
                                <td class="font-weight-bold">{{ $r['persen_hadir'] === null ? '–' : $r['persen_hadir'] . '%' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="text-center text-muted py-4">Tidak ada data.</td></tr>
                        @endforelse
                        </tbody>
                    @endif
                </table>
            </div>
        </div>
    </div>
@endsection
