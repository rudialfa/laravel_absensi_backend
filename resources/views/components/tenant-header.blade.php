@php
    $me = auth()->user();
    $lembaga = $me->company;
    $peranLabel = [
        'hr' => 'HR', 'admin' => 'Admin sekolah', 'kepsek' => 'Kepala sekolah', 'guru' => 'Guru', 'staf' => 'Staf',
        'musyrif' => 'Musyrif', 'ustadz' => 'Ustadz',
    ][$me->role] ?? ucfirst((string) $me->role);
    $foto = $me->image_url ? (\Illuminate\Support\Str::startsWith($me->image_url, ['http://', 'https://']) ? $me->image_url : asset($me->image_url)) : asset('backend/asset/img/avatar/avatar-1.png');
@endphp
<div class="navbar-bg"></div>
<nav class="navbar navbar-expand-lg main-navbar">
    <ul class="navbar-nav mr-3">
        <li><a href="#" data-toggle="sidebar" class="nav-link nav-link-lg" aria-label="Buka menu"><i class="fas fa-bars"></i></a></li>
    </ul>
    <div class="mr-auto d-none d-md-block text-white font-weight-bold">{{ $lembaga?->name }}</div>
    <ul class="navbar-nav navbar-right">
        <li class="dropdown">
            <a href="#" data-toggle="dropdown" class="nav-link dropdown-toggle nav-link-lg nav-link-user">
                <img alt="Foto profil" src="{{ $foto }}" class="rounded-circle mr-1" width="30" height="30" style="object-fit:cover">
                <div class="d-sm-none d-lg-inline-block">Hi, {{ $me->name }}</div>
            </a>
            <div class="dropdown-menu dropdown-menu-right">
                <div class="dropdown-title">
                    {{ $peranLabel }}
                    @if ($me->email)<div class="text-muted small font-weight-normal">{{ $me->email }}</div>@endif
                </div>
                <div class="dropdown-divider"></div>
                <a href="#" class="dropdown-item has-icon text-danger"
                   onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
            </div>
        </li>
    </ul>
</nav>
