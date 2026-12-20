@extends('layouts.tenant')
@section('title', 'Rekap Absensi Guru & Staf')
@section('header-action')
    <a href="{{ route('school.web.staff-attendance.index') }}" class="btn btn-outline-secondary">&laquo; Absensi harian</a>
    <a href="{{ route('school.web.staff-attendance.export', ['dari' => $dari, 'sampai' => $sampai]) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
@endsection
@section('main')
    @php $peran = \App\Http\Controllers\Web\School\StaffAttendanceController::PERAN; @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-3 mb-2"><label class="small mb-1">Dari</label><input type="date" name="dari" class="form-control" value="{{ $dari }}"></div>
                <div class="col-md-3 mb-2"><label class="small mb-1">Sampai</label><input type="date" name="sampai" class="form-control" value="{{ $sampai }}"></div>
                <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Tampilkan</button></div>
            </form>
        </div>
    </div>
    @if ($pesan)<div class="alert alert-warning">{{ $pesan }}</div>@endif
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Peran</th><th>Hadir</th><th>Terlambat</th><th>Menit telat</th><th>Izin</th><th>Sakit</th><th>Dinas</th><th>Alpa</th><th>Total tercatat</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td class="font-weight-bold">{{ $r['nama'] }}</td><td>{{ $peran[$r['role']] ?? $r['role'] }}</td>
                            <td>{{ $r['hadir'] }}</td><td>{{ $r['terlambat'] }}</td><td>{{ $r['menit_terlambat'] }}</td><td>{{ $r['izin'] }}</td>
                            <td>{{ $r['sakit'] }}</td><td>{{ $r['dinas'] }}</td><td>{{ $r['alpa'] }}</td><td>{{ $r['total_tercatat'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
