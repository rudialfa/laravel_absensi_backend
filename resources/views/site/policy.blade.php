@extends('site.layout')

@section('title', $judul)

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi tunggal">
        <div>
            <span class="ws-pil"><span class="ws-titik"></span>Legal</span>
            <h1>{{ $judul }}</h1>
            @if ($versi || $tanggal)
                <p class="ws-lead">@if ($versi)Versi {{ $versi }}@endif @if ($tanggal) · berlaku sejak {{ $tanggal->timezone('Asia/Jakarta')->locale('id')->translatedFormat('j F Y') }}@endif</p>
            @endif
        </div>
    </div>
</section>
<section class="ws-bagian" style="padding-top:10px">
    <div class="ws-wrap">
        <div class="ws-baca ws-prosa">
            @if ($isi)
                @if ($isi !== strip_tags($isi))
                    {!! \App\Support\Web\HtmlBersih::bersihkan($isi) !!}
                @else
                    @foreach (preg_split('/\n\s*\n/', trim($isi)) as $par)<p>{!! nl2br(e($par)) !!}</p>@endforeach
                @endif
            @else
                <p>Dokumen ini sedang disiapkan. Untuk pertanyaan, silakan <a href="{{ route('web.contact') }}">hubungi kami</a>.</p>
            @endif
            <p style="margin-top:2em"><a href="{{ route('web.policy', $jenis === 'privasi' ? 'syarat' : 'privasi') }}">{{ $jenis === 'privasi' ? 'Baca juga Syarat & Ketentuan' : 'Baca juga Kebijakan Privasi' }}</a></p>
        </div>
    </div>
</section>
@endsection
