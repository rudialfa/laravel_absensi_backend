@extends('site.layout')

@section('title', $kat ? 'Blog: ' . $kat->name : ($cari !== '' ? 'Cari: ' . $cari : 'Blog'))
@section('description', $kat?->description ?: 'Tips absensi, administrasi sekolah, pesantren, dan kabar terbaru dari ' . \App\Support\Brand::name() . '.')
@if ($cari !== '' || $artikel->currentPage() > 1) @push('head')<meta name="robots" content="noindex,follow">@endpush @endif

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal">
        <div>
            <div class="ws-remah"><a href="{{ route('web.home') }}">Beranda</a> / <a href="{{ route('web.blog.index') }}">Blog</a>@if ($kat) / {{ $kat->name }}@endif</div>
            <h1>{{ $kat ? $kat->name : ($cari !== '' ? 'Hasil pencarian "' . $cari . '"' : 'Blog') }}</h1>
            <p class="ws-lead">{{ $kat?->description ?: 'Tips absensi, administrasi lembaga, dan kabar terbaru dari kami.' }}</p>
        </div>
    </div>
</section>

<section class="ws-bagian" style="padding-top:10px">
    <div class="ws-wrap">
        <div class="ws-saring">
            <nav aria-label="Kategori">
                <a href="{{ route('web.blog.index') }}" class="{{ ! $kat ? 'on' : '' }}">Semua</a>
                @foreach ($kategori as $k)<a href="{{ route('web.blog.category', $k->slug) }}" class="{{ $kat && $kat->id === $k->id ? 'on' : '' }}">{{ $k->name }}</a>@endforeach
            </nav>
            <form class="ws-cari" method="GET" action="{{ route('web.blog.index') }}" role="search">
                <input type="search" name="q" value="{{ $cari }}" placeholder="Cari artikel" aria-label="Cari artikel">
                <button type="submit" aria-label="Cari">{!! \App\Support\Web\Ikon::svg('cari') !!}</button>
            </form>
        </div>

        @if ($unggulan)
            <a class="ws-unggulan" href="{{ $unggulan->url() }}">
                <div class="smpl">@if ($c = $unggulan->coverUrl())<img src="{{ $c }}" alt="{{ $unggulan->title }}">@else{!! \App\Support\Web\Ikon::svg('dokumen') !!}@endif</div>
                <div class="isi">
                    <div class="ws-meta">@if ($unggulan->category)<span class="kat">{{ $unggulan->category->name }}</span>@endif<span>{{ $unggulan->published_at?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y') }}</span></div>
                    <h2>{{ $unggulan->title }}</h2>
                    <p>{{ \Illuminate\Support\Str::limit($unggulan->ringkasan(), 220) }}</p>
                    <span class="ws-tautan">Baca artikel {!! \App\Support\Web\Ikon::svg('panah') !!}</span>
                </div>
            </a>
        @endif

        @if ($artikel->count())
            <div class="ws-kisi k3">@foreach ($artikel as $a) @include('site.blog._kartu', ['a' => $a]) @endforeach</div>
            @if ($artikel->hasPages())
                <nav class="ws-halaman" aria-label="Halaman">
                    @if ($artikel->onFirstPage())<span class="mati">&lsaquo;</span>@else<a href="{{ $artikel->previousPageUrl() }}" rel="prev">&lsaquo;</a>@endif
                    @for ($n = 1; $n <= $artikel->lastPage(); $n++)
                        @if ($n === $artikel->currentPage())<span class="on">{{ $n }}</span>@elseif (abs($n - $artikel->currentPage()) <= 2 || $n === 1 || $n === $artikel->lastPage())<a href="{{ $artikel->url($n) }}">{{ $n }}</a>@elseif (abs($n - $artikel->currentPage()) === 3)<span class="mati">…</span>@endif
                    @endfor
                    @if ($artikel->hasMorePages())<a href="{{ $artikel->nextPageUrl() }}" rel="next">&rsaquo;</a>@else<span class="mati">&rsaquo;</span>@endif
                </nav>
            @endif
        @elseif (! $unggulan)
            <div class="ws-kosong">{{ $cari !== '' ? 'Tidak ada artikel yang cocok dengan pencarian Anda.' : 'Belum ada artikel di sini. Nantikan tulisan pertama kami.' }}</div>
        @endif
    </div>
</section>
@include('site._ajak')
@endsection
