@extends('layouts.app')

@section('title', 'Kategori Blog')

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Kategori Blog</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item">Kategori Blog</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')
            @if ($errors->any())
                <div class="alert alert-danger">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            <div class="row">
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h4>Tambah kategori</h4></div>
                        <form method="POST" action="{{ route('superadmin.website.categories.store') }}">
                            @csrf
                            <div class="card-body">
                                <div class="form-group"><label>Nama</label><input type="text" name="name" class="form-control" maxlength="80" required value="{{ old('name') }}" placeholder="mis. Tips Absensi"></div>
                                <div class="form-group"><label>Keterangan <small class="text-muted">(opsional)</small></label><input type="text" name="description" class="form-control" maxlength="255" value="{{ old('description') }}"></div>
                                <div class="form-group mb-0"><label>Urutan</label><input type="number" name="sort_order" class="form-control" min="0" max="9999" value="{{ old('sort_order', 0) }}"></div>
                            </div>
                            <div class="card-footer"><button class="btn btn-primary"><i class="fas fa-plus"></i> Tambah</button></div>
                        </form>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header"><h4>Daftar kategori</h4></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead><tr><th>Nama</th><th>Alamat</th><th class="text-center">Artikel</th><th class="text-center">Urutan</th><th></th></tr></thead>
                                    <tbody>
                                        @forelse ($kategori as $k)
                                            <tr>
                                                <td><b>{{ $k->name }}</b>@if ($k->description)<div class="small text-muted">{{ $k->description }}</div>@endif</td>
                                                <td><code>/blog/kategori/{{ $k->slug }}</code></td>
                                                <td class="text-center"><a href="{{ route('superadmin.website.posts.index', ['kategori' => $k->id]) }}">{{ $k->posts_count }}</a></td>
                                                <td class="text-center">{{ $k->sort_order }}</td>
                                                <td class="text-right text-nowrap">
                                                    <button type="button" class="btn btn-light btn-sm" data-toggle="collapse" data-target="#ubah-{{ $k->id }}"><i class="fas fa-pen"></i></button>
                                                    <form method="POST" action="{{ route('superadmin.website.categories.destroy', $k) }}" class="d-inline"
                                                        onsubmit="return confirm('Hapus kategori {{ addslashes($k->name) }}? Artikel di dalamnya tidak ikut terhapus, hanya jadi tanpa kategori.')">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-light btn-sm"><i class="fas fa-trash text-danger"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <tr class="collapse" id="ubah-{{ $k->id }}">
                                                <td colspan="5">
                                                    <form method="POST" action="{{ route('superadmin.website.categories.update', $k) }}" class="form-row align-items-end">
                                                        @csrf @method('PUT')
                                                        <div class="col-md-3"><label class="small">Nama</label><input type="text" name="name" class="form-control" value="{{ $k->name }}" maxlength="80" required></div>
                                                        <div class="col-md-3"><label class="small">Alamat (slug)</label><input type="text" name="slug" class="form-control" value="{{ $k->slug }}" maxlength="100"></div>
                                                        <div class="col-md-3"><label class="small">Keterangan</label><input type="text" name="description" class="form-control" value="{{ $k->description }}" maxlength="255"></div>
                                                        <div class="col-md-1"><label class="small">Urutan</label><input type="number" name="sort_order" class="form-control" value="{{ $k->sort_order }}" min="0" max="9999"></div>
                                                        <div class="col-md-2"><button class="btn btn-primary btn-block">Simpan</button></div>
                                                    </form>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada kategori. Artikel tetap bisa dibuat tanpa kategori.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
