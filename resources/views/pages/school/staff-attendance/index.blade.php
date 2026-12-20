@extends('layouts.tenant')
@section('title', 'Absensi Guru & Staf')
@section('header-action')
    <a href="{{ route('school.web.staff-attendance.recap') }}" class="btn btn-outline-primary"><i class="fas fa-table"></i> Rekap</a>
@endsection
@section('main')
    @php
        $label = \App\Http\Controllers\Web\School\StaffAttendanceController::LABEL;
        $peran = \App\Http\Controllers\Web\School\StaffAttendanceController::PERAN;
    @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-3 mb-2"><label class="small mb-1">Tanggal</label><input type="date" name="tanggal" class="form-control" value="{{ $tgl }}" max="{{ $hariIni }}"></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Tampilkan</button></div>
            </form>
            <div class="d-flex flex-wrap mt-1">
                @foreach ($label as $k => $v)
                    @if (! empty($ringkas[$k]))<span class="mr-3 mb-1">@include('pages.school.attendance._badge', ['st' => $k]) {{ $ringkas[$k] }}</span>@endif
                @endforeach
            </div>
        </div>
    </div>
    <form method="POST" action="{{ route('school.web.staff-attendance.save') }}">
        @csrf
        <input type="hidden" name="tanggal" value="{{ $tgl }}">
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr><th>Nama</th><th>Peran</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th>@if ($ubah)<th>Ubah status</th>@endif<th>Catatan</th></tr></thead>
                        <tbody>
                        @forelse ($baris as $b)
                            <tr>
                                <td class="font-weight-bold">{{ $b['nama'] }}</td>
                                <td>{{ $peran[$b['role']] ?? $b['role'] }}</td>
                                <td>@include('pages.school.attendance._badge', ['st' => $b['status']])</td>
                                <td>{{ $b['masuk'] ?: '–' }}</td><td>{{ $b['pulang'] ?: '–' }}</td>
                                <td>{{ $b['telat'] ? $b['telat'] . ' mnt' : '' }}</td>
                                @if ($ubah)
                                    <td>
                                        <select name="status[{{ $b['id'] }}]" class="form-control form-control-sm" style="min-width:120px">
                                            <option value="">{{ $b['status'] === 'belum_tercatat' ? '– tidak diisi –' : '– tetap –' }}</option>
                                            @foreach (\App\Models\School\StaffAttendance::STATUS as $st)<option value="{{ $st }}" @selected($st === $b['status'])>{{ $label[$st] }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td><input type="text" name="catatan[{{ $b['id'] }}]" class="form-control form-control-sm" maxlength="255" value="{{ $b['catatan'] }}" style="min-width:160px"></td>
                                @else
                                    <td class="small">{{ $b['catatan'] }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Belum ada akun guru / staf.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($ubah && $baris)
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted">Hanya baris yang berubah yang disimpan. Jam tap kartu tidak dihapus.</small>
                    <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan absensi</button>
                </div>
            @endif
        </div>
    </form>
@endsection
