<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gunakan aplikasi HP &mdash; {{ \App\Support\Brand::name() }}</title>
    <link rel="stylesheet" href="{{ asset('backend/asset/library/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('backend/asset/css/style.css') }}">
</head>
<body style="background:#f4f6f9">
    <div class="container" style="max-width:520px;padding-top:12vh">
        <div class="card shadow-sm">
            <div class="card-body text-center p-5">
                <i class="fas fa-mobile-alt fa-3x text-primary mb-3"></i>
                <h5 class="mb-2">Halo, {{ $user->name }}</h5>
                <p class="text-muted">Akun Anda dipakai lewat <b>aplikasi {{ \App\Support\Brand::name() }} di HP</b>. Halaman web hanya untuk HR, admin/guru sekolah, dan ustadz.</p>
                {{-- C7: karyawan perusahaan bisa memakai web karyawan --}}
                @if (\Illuminate\Support\Facades\Route::has('karyawan.home') && $user->role === 'employee' && $user->company?->type === 'company')
                    <a href="{{ route('karyawan.home') }}" class="btn btn-primary btn-lg btn-block mb-3"><i class="fas fa-desktop"></i> Buka web karyawan</a>
                @endif
                {{-- C10: santri pondok / TPQ bisa memakai web santri --}}
                @if (\Illuminate\Support\Facades\Route::has('santri.web.home') && $user->role === 'santri' && $user->company?->type === 'pesantren')
                    <a href="{{ route('santri.web.home') }}" class="btn btn-success btn-lg btn-block mb-3"><i class="fas fa-desktop"></i> Buka web santri</a>
                @endif
                {{-- C6: fitur akun yang sudah ada di web untuk semua peran --}}
                @if (\Illuminate\Support\Facades\Route::has('akun.chat'))
                    <div class="row no-gutters mb-4">
                        <div class="col-6 p-1"><a href="{{ route('akun.chat') }}" class="btn btn-light btn-block py-3"><i class="far fa-comments fa-lg d-block mb-1"></i>Chat</a></div>
                        <div class="col-6 p-1"><a href="{{ route('akun.notifications') }}" class="btn btn-light btn-block py-3"><i class="far fa-bell fa-lg d-block mb-1"></i>Notifikasi</a></div>
                        <div class="col-6 p-1"><a href="{{ route('akun.profile') }}" class="btn btn-light btn-block py-3"><i class="far fa-user fa-lg d-block mb-1"></i>Profil Saya</a></div>
                        <div class="col-6 p-1"><a href="{{ route('akun.help') }}" class="btn btn-light btn-block py-3"><i class="fas fa-life-ring fa-lg d-block mb-1"></i>Bantuan</a></div>
                    </div>
                @endif
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="btn btn-outline-danger"><i class="fas fa-sign-out-alt"></i> Keluar</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
