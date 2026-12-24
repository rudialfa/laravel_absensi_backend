{{-- C6: pusat bantuan (artikel, kebijakan, tiket) --}}
@extends('layouts.tenant')
@section('title', 'Bantuan')
@section('header-action')<a href="{{ route('akun.tickets') }}" class="btn btn-primary"><i class="fas fa-ticket-alt"></i> Tiket saya @if ($tiketAktif)<span class="badge badge-light ml-1">{{ $tiketAktif }}</span>@endif</a>@endsection
@section('main')
    <form method="GET" class="mb-3"><div class="input-group">
        <input name="q" class="form-control" placeholder="Cari bantuan, mis. lupa password" value="{{ $q }}">
        @if ($kat)<input type="hidden" name="kategori" value="{{ $kat }}">@endif
        <div class="input-group-append"><button class="btn btn-primary"><i class="fas fa-search"></i></button></div>
    </div></form>
    <div class="mb-3">
        <a href="{{ route('akun.help', array_filter(['q' => $q])) }}" class="btn btn-sm {{ $kat === '' ? 'btn-dark' : 'btn-light' }}">Semua</a>
        @foreach ($kategori as $k)<a href="{{ route('akun.help', array_filter(['kategori' => $k, 'q' => $q])) }}" class="btn btn-sm {{ $kat === $k ? 'btn-dark' : 'btn-light' }}">{{ $k }}</a>@endforeach
    </div>
    <div class="row">
        <div class="col-lg-8">
            <div class="card"><div class="card-body p-0"><ul class="list-unstyled mb-0">
                @forelse ($artikel as $a)
                    <li class="border-bottom"><a href="{{ route('akun.help.article', $a->id) }}" class="d-block p-3 text-dark text-decoration-none">
                        <b>{{ $a->title }}</b><div class="small text-muted">{{ $a->category }} · {{ \Illuminate\Support\Str::limit(strip_tags((string) $a->content), 120) }}</div></a></li>
                @empty
                    <li class="text-center text-muted py-5">Tidak ada artikel yang cocok. <a href="{{ route('akun.tickets.create') }}">Tanya tim kami</a>.</li>
                @endforelse
            </ul></div></div>
            {{ $artikel->links() }}
        </div>
        <div class="col-lg-4">
            <div class="card"><div class="card-body">
                <h6>Masih butuh bantuan?</h6>
                <p class="small text-muted">Kirim tiket, tim {{ \App\Support\Brand::name() }} akan membalas.</p>
                <a href="{{ route('akun.tickets.create') }}" class="btn btn-outline-primary btn-block">Buat tiket bantuan</a>
            </div></div>
            @if ($kebijakan->isNotEmpty())
                <div class="card"><div class="card-header"><h4>Kebijakan</h4></div><div class="card-body small">
                    @foreach ($kebijakan as $p)<a href="{{ route('akun.help.policy', $p->type) }}" class="d-block mb-1"><i class="fas fa-file-alt"></i> {{ $p->title }}</a>@endforeach
                </div></div>
            @endif
        </div>
    </div>
@endsection
