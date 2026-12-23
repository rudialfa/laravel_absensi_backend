@extends('site.layout')

@section('title', $nama . ': ' . $p['title'])
@section('description', \Illuminate\Support\Str::limit($p['subtitle'], 160, ''))
@if ($gambar) @section('og_image', $gambar) @endif

@php($I = fn (string $n) => \App\Support\Web\Ikon::svg($n))

@section('content')
<section class="ws-hero {{ $tema === 'pesantren' ? 'pes' : '' }}">
    <div class="ws-wrap ws-hero-isi {{ $gambar ? '' : 'tunggal' }}">
        <div>
            <div class="ws-remah"><a href="{{ route('web.home') }}">Beranda</a> / Produk / {{ $nama }}</div>
            <span class="ws-pil"><span class="ws-titik"></span>{{ $nama }}</span>
            <h1>{{ $p['title'] }}</h1>
            <p class="ws-lead">{{ $p['subtitle'] }}</p>
            @if ($p['peran'])
                <div class="ws-peran" style="margin-top:20px">@foreach ((array) $p['peran'] as $x)<span>{{ $x }}</span>@endforeach</div>
            @endif
            <div class="ws-hero-aksi">
                <a class="ws-btn ws-btn-terang" href="{{ route('web.contact') }}?keperluan={{ $slug === 'perangkat' ? 'perangkat' : 'demo' }}">{{ $slug === 'perangkat' ? 'Tanya harga alat' : 'Minta demo gratis' }}</a>
                <a class="ws-btn ws-btn-hantu" href="{{ route('web.pricing') }}">Lihat harga</a>
            </div>
        </div>
        @if ($gambar)
            <div><img src="{{ $gambar }}" alt="{{ $p['title'] }}" style="border-radius:22px;box-shadow:0 40px 80px -30px rgba(0,0,0,.55);width:100%"></div>
        @endif
    </div>
</section>

@if ($p['fitur'])
<section class="ws-bagian" style="padding-top:40px">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Fitur</span>
            <h2>Yang Anda dapatkan</h2>
        </div>
        <div class="ws-kisi k3">
            @foreach ((array) $p['fitur'] as $i => $f)
                <div class="ws-fitur ws-anim">
                    <span class="ws-ikon {{ $tema === 'pesantren' ? 'pes' : '' }}">{!! $I(\App\Support\Web\Ikon::gilir($i)) !!}</span>
                    <div><b>{{ $f['judul'] }}</b>@if ($f['isi'])<span>{{ $f['isi'] }}</span>@endif</div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if ($p['body'])
<section class="ws-bagian putih">
    <div class="ws-wrap"><div class="ws-baca ws-prosa">{!! \App\Support\Web\HtmlBersih::bersihkan($p['body']) !!}</div></div>
</section>
@endif

<section class="ws-bagian">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim"><span class="ws-label">Produk lain</span><h2>Dipakai juga oleh</h2></div>
        <div class="ws-kisi k3">
            @foreach ($lain as $x)
                <a class="ws-kartu ws-anim" href="{{ route('web.product', $x['slug']) }}">
                    <span class="ws-ikon {{ $x['tema'] === 'pesantren' ? 'pes' : '' }}">{!! $I($x['ikon']) !!}</span>
                    <h3>{{ $x['nama'] }}</h3>
                    <p>{{ \Illuminate\Support\Str::limit($x['sub'], 110) }}</p>
                    <span class="ws-tautan">Selengkapnya {!! $I('panah') !!}</span>
                </a>
            @endforeach
        </div>
    </div>
</section>

@include('site._ajak')
@endsection
