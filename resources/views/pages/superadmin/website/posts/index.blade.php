@extends('layouts.app')

@section('title', 'Blog')

@push('style')
<style>
    .bl-cover { width: 72px; height: 48px; border-radius: 8px; object-fit: cover; background: #eef0f6; display: block; }
    .bl-kosong { width: 72px; height: 48px; border-radius: 8px; background: #eef0f6; display: flex; align-items: center; justify-content: center; color: #b0b7c3; }
</style>
@endpush

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Blog</h1>
            <div class="section-header-button"><a href="{{ route('superadmin.website.posts.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tulis artikel</a></div>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item">Blog</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')

            <div class="card">
                <div class="card-header d-flex flex-wrap" style="gap:8px">
                    <ul class="nav nav-pills mr-auto" style="gap:4px">
                        @foreach (['' => 'Semua', 'terbit' => 'Terbit', 'terjadwal' => 'Terjadwal', 'draft' => 'Draf'] as $k => $l)
                            <li class="nav-item"><a class="nav-link {{ (string) $filter['status'] === $k ? 'active' : '' }}"
                                href="{{ route('superadmin.website.posts.index', array_filter(['status' => $k, 'kategori' => $filter['kategori'], 'q' => $filter['cari']])) }}">{{ $l }}
                                <span class="badge {{ (string) $filter['status'] === $k ? 'badge-white' : 'badge-light' }}">{{ $hitung[$k ?: 'semua'] }}</span></a></li>
                        @endforeach
                    </ul>
                    <form class="form-inline" method="GET">
                        @if ($filter['status'])<input type="hidden" name="status" value="{{ $filter['status'] }}">@endif
                        <select name="kategori" class="form-control form-control-sm mr-1" onchange="this.form.submit()">
                            <option value="">Semua kategori</option>
                            <option value="tanpa" @selected($filter['kategori'] === 'tanpa')>Tanpa kategori</option>
                            @foreach ($kategori as $k)<option value="{{ $k->id }}" @selected((string) $filter['kategori'] === (string) $k->id)>{{ $k->name }}</option>@endforeach
                        </select>
                        <input type="text" name="q" value="{{ $filter['cari'] }}" class="form-control form-control-sm mr-1" placeholder="Cari judul">
                        <button class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                    </form>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped mb-0">
                            <thead><tr><th style="width:90px"></th><th>Judul</th><th>Kategori</th><th>Status</th><th class="text-center">Dibaca</th><th></th></tr></thead>
                            <tbody>
                                @forelse ($artikel as $a)
                                    <tr>
                                        <td>@if ($c = $a->coverUrl())<img src="{{ $c }}" class="bl-cover" alt="">@else<span class="bl-kosong"><i class="far fa-image"></i></span>@endif</td>
                                        <td>
                                            <a href="{{ route('superadmin.website.posts.edit', $a) }}"><b>{{ $a->title }}</b></a>
                                            @if ($a->is_featured)<span class="badge badge-warning ml-1">Unggulan</span>@endif
                                            <div class="small text-muted">{{ count((array) $a->blocks) }} blok · {{ $a->menitBaca() }} menit baca · {{ $a->author->name ?? '-' }}</div>
                                        </td>
                                        <td class="small">{{ $a->category->name ?? '-' }}</td>
                                        <td class="small">
                                            @php $ls = $a->labelStatus(); @endphp
                                            <span class="badge badge-{{ $ls === 'Terbit' ? 'success' : ($ls === 'Terjadwal' ? 'info' : 'secondary') }}">{{ $ls }}</span>
                                            @if ($a->published_at)<div class="text-muted">{{ $a->published_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</div>@endif
                                        </td>
                                        <td class="text-center">{{ number_format($a->view_count, 0, ',', '.') }}</td>
                                        <td class="text-right text-nowrap">
                                            @if ($a->tampil())
                                                <a href="{{ $a->url() }}" target="_blank" class="btn btn-light btn-sm" title="Lihat di website"><i class="fas fa-external-link-alt"></i></a>
                                            @endif
                                            <a href="{{ route('superadmin.website.posts.edit', $a) }}" class="btn btn-light btn-sm" title="Ubah"><i class="fas fa-pen"></i></a>
                                            <form method="POST" action="{{ route('superadmin.website.posts.status', $a) }}" class="d-inline">
                                                @csrf
                                                @if ($a->status === 'published')
                                                    <input type="hidden" name="status" value="draft"><button class="btn btn-light btn-sm" title="Jadikan draf"><i class="fas fa-eye-slash"></i></button>
                                                @else
                                                    <input type="hidden" name="status" value="published"><button class="btn btn-light btn-sm" title="Terbitkan"><i class="fas fa-paper-plane text-success"></i></button>
                                                @endif
                                            </form>
                                            <form method="POST" action="{{ route('superadmin.website.posts.destroy', $a) }}" class="d-inline"
                                                onsubmit="return confirm('Hapus artikel ini beserta semua gambarnya? Tidak bisa dibatalkan.')">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-light btn-sm" title="Hapus"><i class="fas fa-trash text-danger"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-5">Belum ada artikel. <a href="{{ route('superadmin.website.posts.create') }}">Tulis artikel pertama</a>.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($artikel->hasPages())<div class="card-footer">{{ $artikel->links() }}</div>@endif
            </div>
        </div>
    </section>
</div>
@endsection
