@extends('site.layout')

@section('title', $f['title'])

@push('head')
<script type="application/ld+json">{!! json_encode([
    "\x40context" => 'https://schema.org',
    "\x40type" => 'FAQPage',
    'mainEntity' => array_map(fn ($x) => ["\x40type" => 'Question', 'name' => $x['tanya'], 'acceptedAnswer' => ["\x40type" => 'Answer', 'text' => (string) $x['jawab']]], (array) $f['items']),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal" style="text-align:center;margin:0 auto">
        <div>
            <span class="ws-pil"><span class="ws-titik"></span>FAQ</span>
            <h1>{{ $f['title'] }}</h1>
            <p class="ws-lead" style="margin:0 auto">Tidak menemukan jawabannya? <a href="{{ route('web.contact') }}" style="text-decoration:underline">Tanyakan langsung ke kami</a>.</p>
        </div>
    </div>
</section>
<section class="ws-bagian" style="padding-top:10px">
    <div class="ws-wrap">
        <div class="ws-faq">
            @foreach ((array) $f['items'] as $x)
                <details @if ($loop->first) open @endif><summary>{{ $x['tanya'] }}</summary><div>{{ $x['jawab'] }}</div></details>
            @endforeach
        </div>
    </div>
</section>
@include('site._ajak')
@endsection
