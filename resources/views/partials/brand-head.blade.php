{{-- B1: identitas aplikasi (favicon + warna dari superadmin > Identitas Aplikasi) --}}
@php($brandFavicon = \App\Support\Brand::image('brand_favicon'))
@if ($brandFavicon)
    <link rel="icon" href="{{ $brandFavicon }}">
    <link rel="apple-touch-icon" href="{{ \App\Support\Brand::image('brand_icon') ?? $brandFavicon }}">
@endif
<meta name="theme-color" content="{{ \App\Support\Brand::color('color_primary') }}">
<style id="brand-css">{!! \App\Support\Brand::css() !!}</style>
