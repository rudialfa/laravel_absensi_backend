@extends('layouts.tenant')
@section('title', 'Data Karyawan')
@section('header-action')
    <a href="{{ route('hr.employees.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
    <a href="{{ route('hr.employees.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah karyawan</a>
@endsection
@section('main')
    @php $status = request('status', 'aktif'); @endphp
    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'semua' => 'Semua'] as $k => $v)
                    <li class="nav-item">
                        <a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('hr.employees.index', array_filter(['status' => $k, 'q' => request('q'), 'departemen' => request('departemen')])) }}">
                            {{ $v }} @if (isset($jumlah[$k]))<span class="badge {{ $status === $k ? 'badge-white' : 'badge-primary' }}">{{ $jumlah[$k] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <form class="form-row" method="GET">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="col-sm-5 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama, email, HP, jabatan"></div>
                <div class="col-sm-4 mb-2">
                    <select name="departemen" class="form-control">
                        <option value="">Semua departemen</option>
                        @foreach ($departemen as $d)<option value="{{ $d }}" @selected(request('departemen') === $d)>{{ $d }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Kontak</th><th>Jabatan / departemen</th><th>Shift hari ini</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $u)
                        @php $s = $shift[$u->id] ?? null; @endphp
                        <tr>
                            <td><a href="{{ route('hr.employees.show', $u->id) }}" class="font-weight-bold">{{ $u->name }}</a></td>
                            <td class="small">{{ $u->email }}@if ($u->phone)<div class="text-muted">{{ $u->phone }}</div>@endif</td>
                            <td class="small">{{ $u->position ?: '–' }}@if ($u->department)<div class="text-muted">{{ $u->department }}</div>@endif</td>
                            <td class="small">@if ($s){{ $s->name }} <span class="text-muted">{{ substr((string) $s->start_time, 0, 5) }}–{{ substr((string) $s->end_time, 0, 5) }}</span>@else<span class="text-muted">Jam kantor</span>@endif</td>
                            <td>@if ($u->is_active)<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">Nonaktif</span>@endif</td>
                            <td class="text-right">
                                <a href="{{ route('hr.employees.show', $u->id) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                                <a href="{{ route('hr.attendance.employee', $u->id) }}" class="btn btn-sm btn-outline-secondary">Absensi</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada karyawan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
