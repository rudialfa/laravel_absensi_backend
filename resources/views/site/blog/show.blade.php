@extends('site.layout')

@section('title', $a->meta_title ?: $a->title)
@section('description', $a->meta_description ?: \Illuminate\Support\Str::limit($a->ringkasan(), 160, ''))
@section('og_type', 'article')
@section('canonical', $a->url())
@if ($a->coverUrl()) @section('og_image', $a->coverUrl()) @endif

@push('head')
@if ($pratinjau)<meta name="robots" content="noindex,nofollow">@endif
<script type="application/ld+json">{!! json_encode(array_filter([
    "\x40context" => 'https://schema.org',
    "\x40type" => 'BlogPosting',
    'headline' => $a->title,
    'description' => \Illuminate\Support\Str::limit($a->ringkasan(), 200, ''),
    'image' => $a->coverUrl(),
    'datePublished' => $a->published_at?->toAtomString(),
    'dateModified' => $a->updated_at?->toAtomString(),
    'author' => ["\x40type" => 'Organization', 'name' => \App\Support\Brand::name()],
    'publisher' => ["\x40type" => 'Organization', 'name' => \App\Support\Brand::name(), 'logo' => ["\x40type" => 'ImageObject', 'url' => \App\Support\Brand::logo(true)]],
    'mainEntityOfPage' => $a->url(),
]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
@if ($pratinjau)
    <div class="ws-pratinjau">Pratinjau: artikel ini {{ strtolower($a->labelStatus()) }} dan belum tampil untuk pengunjung.
        <a href="{{ route('superadmin.website.posts.edit', $a) }}" style="text-decoration:underline">Kembali ke editor</a></div>
@endif
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal" style="padding-bottom:{{ $a->coverUrl() ? '150px' : '116px' }}">
        <div>
            <div class="ws-remah"><a href="{{ route('web.home') }}">Beranda</a> / <a href="{{ route('web.blog.index') }}">Blog</a>@if ($a->category) / <a href="{{ route('web.blog.category', $a->category->slug) }}">{{ $a->category->name }}</a>@endif</div>
            <h1>{{ $a->title }}</h1>
            <div class="ws-cip">
                <span>{{ ($a->published_at ?? $a->created_at)?->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y') }}</span>
                <span>{{ $a->menitBaca() }} menit baca</span>
                @if ($a->category)<span>{{ $a->category->name }}</span>@endif
            </div>
        </div>
    </div>
</section>

@if ($c = $a->coverUrl())
    <div class="ws-wrap"><div class="ws-sampul-besar"><img src="{{ $c }}" alt="{{ $a->title }}"></div></div>
@endif

<section class="ws-bagian" style="padding-top:{{ $a->coverUrl() ? '0' : '20px' }}">
    <div class="ws-wrap">
        <article class="ws-baca ws-prosa">
            @include('site.blog._blok', ['blok' => $a->blocks, 'judul' => $a->title])

            <div class="ws-bagikan">
                <span>Bagikan:</span>
                <a href="https://wa.me/?text={{ rawurlencode($a->title . ' ' . $a->url()) }}" target="_blank" rel="noopener">WhatsApp</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($a->url()) }}" target="_blank" rel="noopener">Facebook</a>
                <a href="https://x.com/intent/post?url={{ rawurlencode($a->url()) }}&text={{ rawurlencode($a->title) }}" target="_blank" rel="noopener">X</a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url={{ rawurlencode($a->url()) }}" target="_blank" rel="noopener">LinkedIn</a>
            </div>
        </article>
    </div>
</section>

@if ($terkait->count())
<section class="ws-bagian putih">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian"><span class="ws-label">Baca juga</span><h2>Artikel lainnya</h2></div>
        <div class="ws-kisi k3">@foreach ($terkait as $x) @include('site.blog._kartu', ['a' => $x]) @endforeach</div>
    </div>
</section>
@endif

@include('site._ajak')
@endsection
