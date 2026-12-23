@extends('layouts.tenant')
@section('title', 'Guru & Staf')
@section('header-action')
    <a href="{{ route('school.web.staff.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
    @if ($ubah)<a href="{{ route('school.web.staff.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah pegawai</a>@endif
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\StaffController::class;
        $peran = request('peran', '');
        $status = request('status', 'aktif');
    @endphp
    <div class="row">
        @foreach ($C::PERAN as $k => $v)
            <div class="col mb-3" style="min-width:150px">
                <a href="{{ route('school.web.staff.index', ['peran' => $k]) }}" class="card mb-0 text-decoration-none"><div class="card-body py-3 text-center">
                    <div class="h4 mb-0">{{ $hitung[$k] ?? 0 }}</div><div class="small text-muted">{{ $v }}</div>
                </div></a>
            </div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <div class="col-md-5 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama, email, no. HP, NIP / NUPTK"></div>
                <div class="col-md-3 mb-2"><select name="peran" class="form-control"><option value="">Semua peran</option>@foreach ($C::PERAN as $k => $v)<option value="{{ $k }}" @selected($peran === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2"><select name="status" class="form-control"><option value="aktif">Aktif</option><option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option><option value="semua" @selected($status === 'semua')>Semua</option></select></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Peran</th><th>Jabatan</th><th>NIP</th><th>Kontak</th><th>Kartu</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $u)
                        @php $s = $staf->get($u->id); @endphp
                        <tr class="{{ $u->is_active ? '' : 'text-muted' }}">
                            <td><a href="{{ route('school.web.staff.show', $u->id) }}" class="font-weight-bold">{{ $u->name }}</a>
                                @if ($s?->unit)<div class="small text-muted">{{ $s->unit->name }}</div>@endif</td>
                            <td>{{ $C::PERAN[$u->role] ?? $u->role }}</td>
                            <td class="small">{{ $s?->position }}</td>
                            <td class="small">{{ $s?->nip }}</td>
                            <td class="small">{{ $u->email }}@if ($u->phone)<div>{{ $u->phone }}</div>@endif</td>
                            <td>{!! isset($kartu[$u->id]) ? '<code>' . e($kartu[$u->id]) . '</code>' : '<span class="badge badge-light">belum</span>' !!}</td>
                            <td>{!! $u->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada pegawai.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
