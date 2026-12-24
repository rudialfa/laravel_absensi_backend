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
        {{-- C6: chat & notifikasi (semua peran) --}}
        @if (\Illuminate\Support\Facades\Route::has('akun.chat'))
            @php $belumChat = \App\Support\Web\AkunWidget::chatBelum($me); $belumNotif = \App\Support\Web\AkunWidget::notifBelum($me); @endphp
            <li><a href="{{ route('akun.chat') }}" class="nav-link nav-link-lg {{ $belumChat ? 'beep' : '' }}" title="Chat" aria-label="Chat"><i class="far fa-comments"></i>@if ($belumChat)<span class="badge badge-danger" style="position:absolute;top:6px;right:0;font-size:10px;padding:2px 5px">{{ $belumChat > 99 ? '99+' : $belumChat }}</span>@endif</a></li>
            <li><a href="{{ route('akun.notifications') }}" class="nav-link nav-link-lg {{ $belumNotif ? 'beep' : '' }}" title="Notifikasi" aria-label="Notifikasi"><i class="far fa-bell"></i>@if ($belumNotif)<span class="badge badge-danger" style="position:absolute;top:6px;right:0;font-size:10px;padding:2px 5px">{{ $belumNotif > 99 ? '99+' : $belumNotif }}</span>@endif</a></li>
        @endif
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
                @if (\Illuminate\Support\Facades\Route::has('akun.profile'))
                    <a href="{{ route('akun.profile') }}" class="dropdown-item has-icon"><i class="far fa-user"></i> Profil Saya</a>
                    <a href="{{ route('akun.notifications') }}" class="dropdown-item has-icon"><i class="far fa-bell"></i> Notifikasi</a>
                    <a href="{{ route('akun.chat') }}" class="dropdown-item has-icon"><i class="far fa-comments"></i> Chat</a>
                    <a href="{{ route('akun.help') }}" class="dropdown-item has-icon"><i class="fas fa-life-ring"></i> Bantuan</a>
                @endif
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
