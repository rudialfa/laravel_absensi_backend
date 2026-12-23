@extends('layouts.app')

@section('title', 'Website')

@push('style')
<style>
    .wc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 16px; }
    .wc { background: #fff; border-radius: 12px; padding: 18px; border: 1px solid #eef0f6; display: flex; flex-direction: column; gap: 6px; transition: .15s; color: inherit; }
    .wc:hover { text-decoration: none; border-color: var(--brand-primary); box-shadow: 0 6px 18px rgba(var(--brand-primary-rgb), .10); color: inherit; }
    .wc .ik { width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: var(--brand-tint); color: var(--brand-primary); font-size: 17px; }
    .wc b { font-size: 15px; color: #1f2937; }
    .wc small { color: #6b7280; }
    .wk-stat { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
    .wk-stat a { background: #fff; border-radius: 12px; padding: 14px 18px; border: 1px solid #eef0f6; min-width: 170px; color: inherit; }
    .wk-stat a:hover { text-decoration: none; border-color: var(--brand-primary); }
    .wk-stat b { font-size: 22px; display: block; color: #1f2937; }
</style>
@endpush

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Website</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item">Website</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')

            <div class="wk-stat">
                <a href="{{ route('superadmin.website.posts.index', ['status' => 'terbit']) }}"><small class="text-muted">Artikel terbit</small><b>{{ $artikel['terbit'] }}</b></a>
                <a href="{{ route('superadmin.website.posts.index', ['status' => 'draft']) }}"><small class="text-muted">Draf artikel</small><b>{{ $artikel['draf'] }}</b></a>
                <a href="{{ route('superadmin.website.messages.index', ['status' => 'baru']) }}"><small class="text-muted">Pesan baru</small><b class="{{ $pesanBaru ? 'text-danger' : '' }}">{{ $pesanBaru }}</b></a>
            </div>

            <p class="text-muted mb-3">Pilih bagian website yang ingin diubah. Isian yang dikosongkan otomatis memakai isi bawaan. Nama, logo, dan warna website diatur di
                @if (Route::has('superadmin.branding.show'))<a href="{{ route('superadmin.branding.show') }}">Identitas Aplikasi</a>@else Identitas Aplikasi @endif;
                harga diambil otomatis dari <a href="{{ Route::has('superadmin.plans.index') ? route('superadmin.plans.index') : '#' }}">Paket Langganan</a> yang aktif.</p>

            <div class="wc-grid">
                @foreach ($bagian as $k => [$judul, $ikon])
                    <a class="wc" href="{{ route('superadmin.website.content.edit', $k) }}">
                        <span class="ik"><i class="fas {{ $ikon }}"></i></span>
                        <b>{{ $judul }}</b>
                        <small>
                            @if (isset($diubah[$k]))
                                Diubah {{ \Illuminate\Support\Carbon::parse($diubah[$k], config('app.timezone'))->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}
                            @else
                                Memakai isi bawaan
                            @endif
                        </small>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
</div>
@endsection
