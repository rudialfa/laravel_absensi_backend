@extends('site.layout')

@php
    $I = fn (string $n) => \App\Support\Web\Ikon::svg($n);
    $grupPaket = $paket[''] ?? (reset($paket) ?: []);
    $nama = \App\Support\Brand::name();
@endphp

@push('head')
<script type="application/ld+json">{!! json_encode([
    "\x40context" => 'https://schema.org',
    "\x40type" => 'SoftwareApplication',
    'name' => $nama,
    'applicationCategory' => 'BusinessApplication',
    'operatingSystem' => 'Android, Web',
    'url' => url('/'),
    'downloadUrl' => \App\Support\Web\SitePages::playStore(),
    'description' => \App\Support\Web\SiteContent::nilai('seo', 'description'),
    'offers' => ["\x40type" => 'Offer', 'priceCurrency' => 'IDR', 'price' => '0'],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
<section class="ws-hero">
    <div class="ws-wrap ws-hero-isi">
        <div>
            @if ($b['hero_badge'])<span class="ws-pil"><span class="ws-titik"></span>{{ $b['hero_badge'] }}</span>@endif
            <h1>{{ $b['hero_title'] }}</h1>
            <p class="ws-lead">{{ $b['hero_subtitle'] }}</p>
            <div class="ws-hero-aksi">
                <a class="ws-btn ws-btn-terang" href="{{ route('web.download') }}" target="_blank" rel="noopener">{!! $I('putar') !!} Unduh di Google Play</a>
                <a class="ws-btn ws-btn-hantu" href="{{ route('web.contact') }}">Minta demo gratis</a>
            </div>
            @if ($b['hero_points'])
                <div class="ws-cip">@foreach ((array) $b['hero_points'] as $x)<span>{{ $x }}</span>@endforeach</div>
            @endif
        </div>
        <div class="ws-hp-tiruan" aria-hidden="true">
            <div class="ws-hp h1"><div class="lyr">
                <div class="atas">Selamat pagi<b>Andi Wijaya</b>PT Maju Bersama</div>
                <div class="kt"><div class="brs">
                    <div class="absn"><small>MASUK</small><div>07:52</div><div class="tb">Check in</div></div>
                    <div class="absn"><small>PULANG</small><div style="color:var(--redup)">--:--</div><div class="tb o">Check out</div></div>
                </div></div>
                <div class="ubin"><span><i></i>Izin</span><span><i></i>Lembur</span><span><i></i>Cuti</span><span><i></i>Gaji</span></div>
                <div class="dft"><div class="li">Senin <span class="ws-pl h">Hadir</span></div><div class="li">Selasa <span class="ws-pl k">Terlambat</span></div><div class="li">Rabu <span class="ws-pl h">Hadir</span></div></div>
            </div></div>
            <div class="ws-hp h2"><div class="lyr">
                <div class="atas">Wali murid<b>Aisyah Putri · 7A</b>SMP Nusantara</div>
                <div class="kt"><b style="font-size:12px">Hari ini</b><div style="color:var(--teks2)">Tiba 06:48 lewat kartu · gerbang utama</div><div style="margin-top:6px"><span class="ws-pl h">Hadir</span></div></div>
                <div class="dft">
                    <div class="li">Pengumuman <span class="ws-pl b">Baru</span></div>
                    <div class="li">Izin sakit Kamis <span class="ws-pl h">Disetujui</span></div>
                    <div class="li">Poin prestasi <span class="ws-pl b">+10</span></div>
                    <div class="li">Pulang 14:05 <span class="ws-pl h">Tercatat</span></div>
                </div>
            </div></div>
        </div>
    </div>
</section>

@if ($b['strip'])
<div class="ws-wrap ws-pita">
    <div class="ws-pita-isi">
        @foreach (array_slice((array) $b['strip'], 0, 4) as $i => $s)
            <div>{!! $I(['hp', 'grafik', 'kartu', 'lonceng'][$i] ?? 'kilau') !!}<div><b>{{ $s['judul'] }}</b><span>{{ $s['isi'] }}</span></div></div>
        @endforeach
    </div>
</div>
@endif

<section class="ws-bagian" id="produk">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Produk</span>
            <h2>Satu aplikasi untuk setiap jenis lembaga</h2>
            <p class="ws-sub">Pilih yang sesuai dengan lembaga Anda. Semua memakai aplikasi Android dan dashboard web yang sama.</p>
        </div>
        <div class="ws-kisi k4">
            @foreach ($produk as $p)
                <a class="ws-kartu ws-anim" href="{{ route('web.product', $p['slug']) }}">
                    <span class="ws-ikon {{ $p['tema'] === 'pesantren' ? 'pes' : '' }}">{!! $I($p['ikon']) !!}</span>
                    <h3>{{ $p['nama'] }}</h3>
                    <p>{{ \Illuminate\Support\Str::limit($p['sub'], 120) }}</p>
                    @if ($p['fitur'])<ul class="ws-cekl">@foreach ($p['fitur'] as $f)<li>{{ $f }}</li>@endforeach</ul>@endif
                    <span class="ws-tautan">Selengkapnya {!! $I('panah') !!}</span>
                </a>
            @endforeach
        </div>
    </div>
</section>

@if ($b['alasan'])
<section class="ws-bagian putih">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Kenapa kami</span>
            <h2>{{ $b['alasan_title'] }}</h2>
        </div>
        <div class="ws-kisi k3">
            @foreach ((array) $b['alasan'] as $i => $a)
                <div class="ws-kartu ws-anim">
                    <span class="ws-ikon lembut">{!! $I(\App\Support\Web\Ikon::gilir($i)) !!}</span>
                    <h3>{{ $a['judul'] }}</h3>
                    @if ($a['isi'])<p>{{ $a['isi'] }}</p>@endif
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if ($b['langkah'])
<section class="ws-bagian">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Cara mulai</span>
            <h2>{{ $b['langkah_title'] }}</h2>
        </div>
        <div class="ws-kisi k3 ws-langkah">
            @foreach ((array) $b['langkah'] as $l)
                <div class="ws-kartu ws-anim"><h3>{{ $l['judul'] }}</h3>@if ($l['isi'])<p>{{ $l['isi'] }}</p>@endif</div>
            @endforeach
        </div>
    </div>
</section>
@endif

@if ($grupPaket)
<section class="ws-bagian putih" id="harga">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Harga</span>
            <h2>{{ \App\Support\Web\SiteContent::nilai('harga', 'title') }}</h2>
            <p class="ws-sub">{{ \App\Support\Web\SiteContent::nilai('harga', 'subtitle') }}</p>
        </div>
        @include('site._paket', ['daftar' => array_slice($grupPaket, 0, 4), 'aktif' => true])
        <p class="ws-catatan"><a class="ws-tautan" style="padding:0" href="{{ route('web.pricing') }}">Lihat semua paket & rincian harga {!! $I('panah') !!}</a></p>
    </div>
</section>
@endif

<section class="ws-bagian">
    <div class="ws-wrap ws-dua">
        <div class="ws-kotak-biru ws-anim">
            <span class="ws-label" style="color:rgba(255,255,255,.75)">Tentang kami</span>
            <h3 style="margin-top:10px">{{ $tentang['title'] }}</h3>
            <p>{{ $tentang['intro'] }}</p>
            <div style="margin-top:22px"><a class="ws-btn ws-btn-terang" href="{{ route('web.about') }}">Kenali kami {!! $I('panah') !!}</a></div>
        </div>
        <div class="ws-kisi" style="gap:12px">
            @foreach (array_slice((array) $tentang['nilai'], 0, 3) as $i => $n)
                <div class="ws-nilai ws-anim">{!! $I(['perisai', 'orang', 'bantuan'][$i] ?? 'cek') !!}<div><b>{{ $n['judul'] }}</b>@if ($n['isi'])<span>{{ $n['isi'] }}</span>@endif</div></div>
            @endforeach
        </div>
    </div>
</section>

@if ($artikel->count())
<section class="ws-bagian putih">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">Blog</span>
            <h2>Tips & kabar terbaru</h2>
        </div>
        <div class="ws-kisi k3">
            @foreach ($artikel as $a)
                @include('site.blog._kartu', ['a' => $a])
            @endforeach
        </div>
        <p class="ws-catatan"><a class="ws-tautan" style="padding:0" href="{{ route('web.blog.index') }}">Semua artikel {!! $I('panah') !!}</a></p>
    </div>
</section>
@endif

@if ($faq)
<section class="ws-bagian">
    <div class="ws-wrap">
        <div class="ws-kepala-bagian ws-anim">
            <span class="ws-label">FAQ</span>
            <h2>Pertanyaan yang sering diajukan</h2>
        </div>
        <div class="ws-faq">
            @foreach ($faq as $f)
                <details class="ws-anim"><summary>{{ $f['tanya'] }}</summary><div>{{ $f['jawab'] }}</div></details>
            @endforeach
        </div>
        <p class="ws-catatan"><a class="ws-tautan" style="padding:0" href="{{ route('web.faq') }}">Lihat semua pertanyaan {!! $I('panah') !!}</a></p>
    </div>
</section>
@endif

@include('site._ajak', ['judul' => $b['cta_title'], 'isi' => $b['cta_subtitle']])
@endsection
