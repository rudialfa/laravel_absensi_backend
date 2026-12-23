{{-- W1: layout web lembaga (HR company, sekolah, pondok). Memakai aset Stisla yang sama dengan panel superadmin. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, shrink-to-fit=no" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') &mdash; {{ auth()->user()?->company?->name ?? \App\Support\Brand::name() }}</title>
    <link rel="stylesheet" href="{{ asset('backend/asset/library/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css"
        integrity="sha512-KfkfwYDsLkIlwQp6LFnl8zNdLGxu9YAA1QvwINks4PhcElQSvqcyVLLD9aMhXd13uQjoXtEKNosOWaZqXgel0g=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    @stack('style')
    <link rel="stylesheet" href="{{ asset('backend/asset/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('backend/asset/css/components.css') }}">
    @include('partials.brand-head')
    <style>
        .tw-stat { display:flex; align-items:center; gap:.9rem; }
        .tw-stat .ikon { width:46px; height:46px; border-radius:10px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:1.15rem; flex:0 0 46px; }
        .tw-stat .angka { font-size:1.45rem; font-weight:700; line-height:1.1; color:#34395e; }
        .tw-stat .ket { font-size:.8rem; color:#6c757d; }
        .tw-table td, .tw-table th { vertical-align: middle !important; white-space: nowrap; }
        .tw-table td.wrap { white-space: normal; min-width: 180px; }
        .tw-foto { width:34px; height:34px; object-fit:cover; border-radius:6px; }
        .badge-kode-hadir { background:#47c363; color:#fff; } .badge-kode-terlambat { background:#ffa426; color:#fff; }
        .badge-kode-izin { background:#3abaf4; color:#fff; } .badge-kode-cuti { background:#6777ef; color:#fff; }
        .badge-kode-libur { background:#cdd3d8; color:#34395e; } .badge-kode-tidak_hadir { background:#fc544b; color:#fff; }
        .badge-kode-belum { background:#e3eaef; color:#6c757d; }
        .badge-st-pending { background:#ffa426; color:#fff; } .badge-st-approved { background:#47c363; color:#fff; }
        .badge-st-rejected { background:#fc544b; color:#fff; } .badge-st-canceled { background:#cdd3d8; color:#34395e; }
        @media print { .main-sidebar, .navbar, .navbar-bg, .main-footer, .no-print { display:none !important; } .main-content { padding:0 !important; width:100% !important; } }
    </style>
</head>
<body>
    <div id="app">
        <div class="main-wrapper">
            @include('components.tenant-header')
            @include('components.tenant-sidebar')
            <div class="main-content">
                <section class="section">
                    <div class="section-header">
                        <h1>@yield('title')</h1>
                        @hasSection('header-action')
                            <div class="section-header-button ml-auto no-print">@yield('header-action')</div>
                        @endif
                    </div>
                    <div class="section-body">
                        @include('layouts.alert')
                        @yield('main')
                    </div>
                </section>
            </div>
            @include('components.footer')
        </div>
    </div>
    <script src="{{ asset('backend/asset/library/jquery/dist/jquery.min.js') }}"></script>
    <script src="{{ asset('backend/asset/library/popper.js/dist/umd/popper.js') }}"></script>
    <script src="{{ asset('backend/asset/library/tooltip.js/dist/umd/tooltip.js') }}"></script>
    <script src="{{ asset('backend/asset/library/bootstrap/dist/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('backend/asset/library/jquery.nicescroll/dist/jquery.nicescroll.min.js') }}"></script>
    <script src="{{ asset('backend/asset/library/moment/min/moment.min.js') }}"></script>
    <script src="{{ asset('backend/asset/js/stisla.js') }}"></script>
    @stack('scripts')
    <script src="{{ asset('backend/asset/js/scripts.js') }}"></script>
    <script src="{{ asset('backend/asset/js/custom.js') }}"></script>
</body>
</html>
