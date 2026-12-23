@extends('layouts.tenant')
@section('title', 'Data Santri')
@section('header-action')
    <a href="{{ route('pondok.web.santri.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Excel</a>
    <a href="{{ route('pondok.web.santri.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah santri</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-4 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama / email / HP"></div>
                <div class="col-md-3 mb-2"><select name="kelas" class="form-control"><option value="">Semua kelas / angkatan</option>
                    @foreach ($kelas as $k)<option value="{{ $k }}" @selected(request('kelas') === $k)>{{ $k }}</option>@endforeach</select></div>
                <div class="col-md-3 mb-2"><select name="kamar" class="form-control"><option value="">Semua kamar</option>
                    @foreach ($kamar as $k)<option value="{{ $k }}" @selected(request('kamar') === $k)>{{ $k }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Cari</button></div>
            </form>
            <small class="text-muted">{{ $total }} santri terdaftar.</small>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Kelas / angkatan</th><th>Kamar</th><th>Email</th><th>No. HP</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $u)
                        <tr>
                            <td><a href="{{ route('pondok.web.santri.show', $u->id) }}" class="font-weight-bold">{{ $u->name }}</a>@unless ($u->is_active) <span class="badge badge-light">nonaktif</span>@endunless</td>
                            <td>{{ $u->department }}</td><td>{{ $u->position }}</td><td class="small">{{ $u->email }}</td><td class="small">{{ $u->phone }}</td>
                            <td class="text-right"><a href="{{ route('pondok.web.mutabaah.card', $u->id) }}" class="btn btn-sm btn-outline-primary">Kartu ngaji</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada santri.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
