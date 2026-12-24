{{-- C11: tata letak web wali murid (akun wali tidak terikat satu lembaga, jadi tidak memakai header / menu lembaga) --}}
@php
    $me = auth()->user();
    $menuAnak = app(\App\Services\School\GuardianAccountService::class)->daftarAnak($me)->all();
    $bolehSekolah = [];
    $belumBaca = app(\App\Services\School\AnnouncementService::class)->untukWali($me)
        ->filter(fn ($p) => $bolehSekolah[$p->company_id] ??= \App\Support\School\SchoolGate::boleh((int) $p->company_id))
        ->where('dibaca', false)->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta content="width=device-width, initial-scale=1, maximum-scale=1, shrink-to-fit=no" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') &mdash; Wali Murid {{ \App\Support\Brand::name() }}</title>
    <link rel="stylesheet" href="{{ asset('backend/asset/library/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css"
        integrity="sha512-KfkfwYDsLkIlwQp6LFnl8zNdLGxu9YAA1QvwINks4PhcElQSvqcyVLLD9aMhXd13uQjoXtEKNosOWaZqXgel0g=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="{{ asset('backend/asset/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('backend/asset/css/components.css') }}">
    <style>
        .tw-table td, .tw-table th { vertical-align: middle !important; white-space: nowrap; }
        .tw-table td.wrap { white-space: normal; min-width: 180px; }
        .wali-anak .angka { font-size:1.3rem; font-weight:700; color:#34395e; }
    </style>
</head>
<body>
    <div id="app">
        <div class="main-wrapper">
            <div class="navbar-bg"></div>
            <nav class="navbar navbar-expand-lg main-navbar">
                <ul class="navbar-nav mr-3"><li><a href="#" data-toggle="sidebar" class="nav-link nav-link-lg"><i class="fas fa-bars"></i></a></li></ul>
                <div class="mr-auto"></div>
                <ul class="navbar-nav navbar-right">
                    <li><a href="{{ route('wali.web.announcements') }}" class="nav-link nav-link-lg {{ $belumBaca ? 'beep' : '' }}" title="Pengumuman"><i class="far fa-bell"></i></a></li>
                    <li class="dropdown"><a href="#" data-toggle="dropdown" class="nav-link dropdown-toggle nav-link-lg nav-link-user">
                        <div class="d-sm-none d-lg-inline-block">{{ $me->name }}</div></a>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a href="{{ route('wali.web.account') }}" class="dropdown-item has-icon"><i class="far fa-user"></i> Akun Saya</a>
                            <div class="dropdown-divider"></div>
                            <form method="POST" action="{{ route('wali.web.logout') }}">@csrf
                                <button class="dropdown-item has-icon text-danger"><i class="fas fa-sign-out-alt"></i> Keluar</button>
                            </form>
                        </div>
                    </li>
                </ul>
            </nav>
            <div class="main-sidebar sidebar-style-2">
                <aside id="sidebar-wrapper">
                    <div class="sidebar-brand"><a href="{{ route('wali.web.home') }}">Wali Murid</a></div>
                    <div class="sidebar-brand sidebar-brand-sm"><a href="{{ route('wali.web.home') }}">WM</a></div>
                    <ul class="sidebar-menu">
                        <li class="menu-header">Wali Murid</li>
                        <li class="{{ request()->routeIs('wali.web.home') ? 'active' : '' }}"><a href="{{ route('wali.web.home') }}" class="nav-link"><i class="fas fa-home"></i><span>Anak Saya</span></a></li>
                        <li class="{{ request()->routeIs('wali.web.announcements') ? 'active' : '' }}"><a href="{{ route('wali.web.announcements') }}" class="nav-link"><i class="fas fa-bullhorn"></i><span>Pengumuman</span>
                            @if ($belumBaca)
                                <span class="badge badge-warning ml-auto" style="position:static;width:auto;padding:2px 7px">{{ $belumBaca > 99 ? '99+' : $belumBaca }}</span>
                            @endif
                        </a></li>
                        <li class="{{ request()->routeIs('wali.web.account') ? 'active' : '' }}"><a href="{{ route('wali.web.account') }}" class="nav-link"><i class="fas fa-user"></i><span>Akun Saya</span></a></li>
                        @if ($menuAnak)
                            <li class="menu-header">Anak</li>
                            @foreach ($menuAnak as $m)
                                <li class="{{ (int) request()->route('studentId') === (int) $m['id'] ? 'active' : '' }}"><a href="{{ route('wali.web.child', $m['id']) }}" class="nav-link"><i class="fas fa-child"></i><span>{{ \Illuminate\Support\Str::limit($m['name'], 22) }}</span></a></li>
                            @endforeach
                        @endif
                    </ul>
                </aside>
            </div>
            <div class="main-content">
                <section class="section">
                    <div class="section-header"><h1>@yield('title')</h1></div>
                    <div class="section-body">
                        @if (session('success'))
                            <div class="alert alert-success alert-dismissible show fade"><div class="alert-body"><button class="close" data-dismiss="alert"><span>&times;</span></button>{{ session('success') }}</div></div>
                        @endif
                        @if (session('error'))
                            <div class="alert alert-danger alert-dismissible show fade"><div class="alert-body"><button class="close" data-dismiss="alert"><span>&times;</span></button>{{ session('error') }}</div></div>
                        @endif
                        @if ($errors->any())
                            <div class="alert alert-danger"><div class="alert-body">{{ $errors->first() }}</div></div>
                        @endif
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
    <script src="{{ asset('backend/asset/js/scripts.js') }}"></script>
    <script src="{{ asset('backend/asset/js/custom.js') }}"></script>
</body>
</html>
