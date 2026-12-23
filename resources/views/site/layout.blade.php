@php
    $seo = \App\Support\Web\SiteContent::get('seo');
    $namaMerek = \App\Support\Brand::name();
    $judulSitus = $seo['title'] ?: ($namaMerek . ' - ' . \App\Support\Brand::tagline());
    $judulHal = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $judulPenuh = $judulHal !== '' ? $judulHal . ' | ' . $namaMerek : $judulSitus;
    $deskripsi = trim(html_entity_decode($__env->yieldContent('description'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: (string) $seo['description'];
    $gambarOg = trim(html_entity_decode($__env->yieldContent('og_image'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: (\App\Support\Web\SiteContent::gambar('seo', 'og_image') ?: (\App\Support\Brand::uploaded('brand_icon') ? \App\Support\Brand::image('brand_icon', true) : \App\Support\Brand::logo(true)));
    $kanonik = trim(html_entity_decode($__env->yieldContent('canonical'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: url()->current();
    $kontakSitus = \App\Support\Web\SitePages::kontak();
    $logoPutih = \App\Support\Brand::logoWhite();
    $logoGelap = \App\Support\Brand::logo();
    $pengguna = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judulPenuh }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit($deskripsi, 160, '') }}">
    @if ($seo['keywords'])<meta name="keywords" content="{{ $seo['keywords'] }}">@endif
    <link rel="canonical" href="{{ $kanonik }}">
    <meta property="og:site_name" content="{{ $namaMerek }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="{{ $judulHal !== '' ? $judulHal : $judulSitus }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit($deskripsi, 200, '') }}">
    <meta property="og:url" content="{{ $kanonik }}">
    @if ($gambarOg)<meta property="og:image" content="{{ $gambarOg }}">@endif
    <meta property="og:locale" content="id_ID">
    <meta name="twitter:card" content="summary_large_image">
    @include('partials.brand-head')
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/plus-jakarta-sans@5/latin-400.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/plus-jakarta-sans@5/latin-600.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/plus-jakarta-sans@5/latin-700.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/plus-jakarta-sans@5/latin-800.css">
    @include('site._css')
    @stack('head')
    @if ($seo['ga_id'])
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($seo['ga_id']) }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config',@json($seo['ga_id']));</script>
    @endif
</head>
<body class="ws">
<a class="ws-lewati" href="#isi">Langsung ke isi</a>
<header class="ws-head" id="atas">
    <div class="ws-wrap ws-nav">
        <a href="{{ route('web.home') }}" class="ws-merek" aria-label="{{ $namaMerek }}">
            @if ($logoPutih)<img src="{{ $logoPutih }}" alt="" class="ws-logo">@endif
            <span>{{ $namaMerek }}</span>
        </a>
        <nav class="ws-menu" id="ws-menu" aria-label="Menu utama">
            <a href="{{ route('web.home') }}" class="{{ request()->routeIs('web.home') ? 'on' : '' }}">Beranda</a>
            <div class="ws-turun">
                <button type="button" class="{{ request()->routeIs('web.product') ? 'on' : '' }}" aria-haspopup="true">Produk <span aria-hidden="true">▾</span></button>
                <div class="ws-turun-isi">
                    @foreach (\App\Support\Web\SitePages::PRODUK as $s => [, $n, $ik])
                        <a href="{{ route('web.product', $s) }}">{!! \App\Support\Web\Ikon::svg($ik) !!}<span>{{ $n }}</span></a>
                    @endforeach
                </div>
            </div>
            <a href="{{ route('web.pricing') }}" class="{{ request()->routeIs('web.pricing') ? 'on' : '' }}">Harga</a>
            <a href="{{ route('web.blog.index') }}" class="{{ request()->routeIs('web.blog.*') ? 'on' : '' }}">Blog</a>
            <a href="{{ route('web.about') }}" class="{{ request()->routeIs('web.about') ? 'on' : '' }}">Tentang</a>
            <a href="{{ route('web.faq') }}" class="{{ request()->routeIs('web.faq') ? 'on' : '' }}">FAQ</a>
            <a href="{{ route('web.contact') }}" class="{{ request()->routeIs('web.contact') ? 'on' : '' }}">Kontak</a>
            <div class="ws-menu-hp">
                <a class="ws-btn ws-btn-garis" href="{{ url('/login') }}">{{ $pengguna ? 'Buka dashboard' : 'Masuk' }}</a>
                <a class="ws-btn ws-btn-utama" href="{{ route('web.download') }}" target="_blank" rel="noopener">Unduh aplikasi</a>
            </div>
        </nav>
        <div class="ws-nav-aksi">
            <a class="ws-btn ws-btn-hantu" href="{{ url('/login') }}">{{ $pengguna ? 'Dashboard' : 'Masuk' }}</a>
            <a class="ws-btn ws-btn-terang" href="{{ route('web.download') }}" target="_blank" rel="noopener">Unduh aplikasi</a>
            <button type="button" class="ws-burger" id="ws-burger" aria-label="Buka menu" aria-expanded="false" aria-controls="ws-menu">{!! \App\Support\Web\Ikon::svg('menu') !!}</button>
        </div>
    </div>
</header>

<main id="isi">
    @yield('content')
</main>

<footer class="ws-kaki">
    <div class="ws-wrap ws-kaki-grid">
        <div class="ws-kaki-merek">
            <a href="{{ route('web.home') }}" class="ws-merek gelap">
                @if ($logoGelap)<img src="{{ $logoGelap }}" alt="" class="ws-logo">@endif
                <span>{{ $namaMerek }}</span>
            </a>
            <p>{{ \App\Support\Brand::tagline() }}</p>
            <a class="ws-gplay" href="{{ route('web.download') }}" target="_blank" rel="noopener">
                {!! \App\Support\Web\Ikon::svg('putar') !!}<span><small>Tersedia di</small>Google Play</span>
            </a>
        </div>
        <div>
            <h4>Produk</h4>
            @foreach (\App\Support\Web\SitePages::PRODUK as $s => [, $n])
                <a href="{{ route('web.product', $s) }}">{{ $n }}</a>
            @endforeach
            <a href="{{ route('web.pricing') }}">Harga</a>
        </div>
        <div>
            <h4>Perusahaan</h4>
            <a href="{{ route('web.about') }}">Tentang kami</a>
            <a href="{{ route('web.blog.index') }}">Blog</a>
            <a href="{{ route('web.faq') }}">FAQ</a>
            <a href="{{ route('web.contact') }}">Kontak</a>
        </div>
        <div>
            <h4>Hubungi kami</h4>
            @if ($kontakSitus['wa_url'])<a href="{{ $kontakSitus['wa_url'] }}" target="_blank" rel="noopener">{!! \App\Support\Web\Ikon::svg('chat') !!} WhatsApp</a>@endif
            @if ($kontakSitus['email'])<a href="mailto:{{ $kontakSitus['email'] }}">{!! \App\Support\Web\Ikon::svg('surat') !!} {{ $kontakSitus['email'] }}</a>@endif
            @if ($kontakSitus['telepon'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $kontakSitus['telepon']) }}">{!! \App\Support\Web\Ikon::svg('telepon') !!} {{ $kontakSitus['telepon'] }}</a>@endif
            @if ($kontakSitus['alamat'])<span class="ws-kaki-teks">{!! \App\Support\Web\Ikon::svg('lokasi') !!} {{ $kontakSitus['alamat'] }}</span>@endif
            @if ($kontakSitus['jam'])<span class="ws-kaki-teks">{!! \App\Support\Web\Ikon::svg('jam') !!} {{ $kontakSitus['jam'] }}</span>@endif
        </div>
    </div>
    <div class="ws-wrap ws-kaki-bawah">
        <span>&copy; {{ now()->year }} {{ \App\Support\Web\SiteContent::nilai('tentang', 'nama_usaha') ?: $namaMerek }}. Semua hak dilindungi.</span>
        <nav><a href="{{ route('web.policy', 'privasi') }}">Kebijakan Privasi</a><a href="{{ route('web.policy', 'syarat') }}">Syarat & Ketentuan</a></nav>
    </div>
</footer>

@if ($kontakSitus['wa_url'])
    <a class="ws-wa-melayang" href="{{ $kontakSitus['wa_url'] }}" target="_blank" rel="noopener" aria-label="Chat WhatsApp">{!! \App\Support\Web\Ikon::svg('chat') !!}<span>Chat kami</span></a>
@endif

<script>
(function () {
    var b = document.getElementById('ws-burger'), m = document.getElementById('ws-menu');
    if (b) b.addEventListener('click', function () {
        var buka = m.classList.toggle('buka');
        b.setAttribute('aria-expanded', buka ? 'true' : 'false');
        document.body.classList.toggle('menu-buka', buka);
    });
    document.querySelectorAll('.ws-turun > button').forEach(function (t) {
        t.addEventListener('click', function (e) { e.stopPropagation(); t.parentNode.classList.toggle('buka'); });
    });
    document.addEventListener('click', function () { document.querySelectorAll('.ws-turun.buka').forEach(function (x) { x.classList.remove('buka'); }); });
    var h = document.querySelector('.ws-head');
    var gulir = function () { h.classList.toggle('padat', window.scrollY > 20); };
    window.addEventListener('scroll', gulir, { passive: true }); gulir();
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('muncul'); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -40px 0px' });
        document.querySelectorAll('.ws-anim').forEach(function (el) { io.observe(el); });
    } else {
        document.querySelectorAll('.ws-anim').forEach(function (el) { el.classList.add('muncul'); });
    }
})();
</script>
@stack('scripts')
</body>
</html>
