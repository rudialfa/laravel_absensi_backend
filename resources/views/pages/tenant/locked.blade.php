<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul }} &mdash; {{ \App\Support\Brand::name() }}</title>
    <link rel="stylesheet" href="{{ asset('backend/asset/library/bootstrap/dist/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('backend/asset/css/style.css') }}">
</head>
<body style="background:#f4f6f9">
    <div class="container" style="max-width:520px;padding-top:12vh">
        <div class="card shadow-sm">
            <div class="card-body text-center p-5">
                <i class="fas fa-lock fa-3x text-warning mb-3"></i>
                <h5 class="mb-2">{{ $judul }}</h5>
                <p class="text-muted">{{ $pesan }}</p>
                {{-- C4: tombol pilih paket & bayar untuk penanggung jawab lembaga --}}
                @if (auth()->check() && \Illuminate\Support\Facades\Route::has('langganan.index') && ($judul ?? '') !== 'Lembaga dinonaktifkan')
                    @if (\App\Support\Web\Langganan::penagih(auth()->user()))
                        <a href="{{ route('langganan.index') }}" class="btn btn-primary btn-lg btn-block mb-3"><i class="fas fa-credit-card"></i> Pilih paket &amp; bayar</a>
                    @else
                        <p class="small text-muted">Hubungi penanggung jawab lembaga (HR / admin sekolah / ustadz pengelola) untuk memperpanjang langganan.</p>
                    @endif
                @endif
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="btn btn-outline-secondary"><i class="fas fa-sign-out-alt"></i> Keluar</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
