@extends('site.layout')

@section('title', $t['title'])
@section('description', \Illuminate\Support\Str::limit($t['intro'], 160, ''))
@if ($gambar) @section('og_image', $gambar) @endif

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal">
        <div>
            <span class="ws-pil"><span class="ws-titik"></span>Tentang {{ $t['nama_usaha'] ?: \App\Support\Brand::name() }}</span>
            <h1>{{ $t['title'] }}</h1>
            <p class="ws-lead">{{ $t['intro'] }}</p>
        </div>
    </div>
</section>

<section class="ws-bagian" style="padding-top:20px">
    <div class="ws-wrap {{ $gambar ? 'ws-dua' : '' }}" style="align-items:start">
        <div class="{{ $gambar ? '' : 'ws-baca' }} ws-prosa">
            {!! \App\Support\Web\HtmlBersih::bersihkan($t['body']) !!}
            @if ($t['nama_usaha'] || $t['kota'])
                <p><b>{{ $t['nama_usaha'] ?: \App\Support\Brand::name() }}</b>@if ($t['kota']) berkedudukan di {{ $t['kota'] }}@endif.</p>
            @endif
        </div>
        @if ($gambar)<div><img src="{{ $gambar }}" alt="{{ $t['nama_usaha'] ?: \App\Support\Brand::name() }}" style="border-radius:22px;width:100%;box-shadow:var(--bayang)"></div>@endif
    </div>
</section>

@if ($t['nilai'])
<section class="ws-bagian putih">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian"><span class="ws-label">Komitmen kami</span><h2>Yang kami pegang</h2></div>
        <div class="ws-kisi k3">
            @foreach ((array) $t['nilai'] as $i => $n)
                <div class="ws-kartu ws-anim"><span class="ws-ikon lembut">{!! \App\Support\Web\Ikon::svg(['perisai', 'orang', 'bantuan', 'kilau', 'grafik', 'lonceng'][$i] ?? 'cek') !!}</span><h3>{{ $n['judul'] }}</h3>@if ($n['isi'])<p>{{ $n['isi'] }}</p>@endif</div>
            @endforeach
        </div>
    </div>
</section>
@endif

<section class="ws-bagian">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian"><span class="ws-label">Produk</span><h2>Untuk siapa kami bekerja</h2></div>
        <div class="ws-kisi k4">
            @foreach ($produk as $x)
                <a class="ws-kartu ws-anim" href="{{ route('web.product', $x['slug']) }}"><span class="ws-ikon {{ $x['tema'] === 'pesantren' ? 'pes' : '' }}">{!! \App\Support\Web\Ikon::svg($x['ikon']) !!}</span><h3>{{ $x['nama'] }}</h3><span class="ws-tautan">Lihat {!! \App\Support\Web\Ikon::svg('panah') !!}</span></a>
            @endforeach
        </div>
    </div>
</section>

@include('site._ajak')
@endsection
