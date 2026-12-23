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
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="btn btn-outline-danger"><i class="fas fa-sign-out-alt"></i> Keluar</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
