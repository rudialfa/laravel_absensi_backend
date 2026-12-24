{{-- C10b: Al-Qur'an untuk ustadz: daftar surah, cari, halaman yang sudah dibaca santri --}}
@extends('layouts.tenant')
@section('title', "Al-Qur'an")
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card"><div class="card-header"><h4>Cari ayat (terjemahan)</h4></div><div class="card-body">
                <form method="GET" action="{{ route('pondok.web.quran.search') }}"><div class="input-group"><input name="q" class="form-control" minlength="3" placeholder="mis. sabar" required><div class="input-group-append"><button class="btn btn-primary">Cari</button></div></div></form>
            </div></div>
            <div class="card"><div class="card-header"><h4>Hafalan / bacaan santri</h4></div><div class="card-body">
                <form method="GET" onsubmit="window.location='{{ url('pondok/quran/santri') }}/' + this.santri.value; return false;">
                    <select name="santri" class="form-control mb-2">@foreach ($santri as $x)<option value="{{ $x->id }}">{{ $x->name }}{{ $x->department ? ' · ' . $x->department : '' }}</option>@endforeach</select>
                    <button class="btn btn-light btn-block">Lihat halaman yang sudah dibaca</button>
                </form>
            </div></div>
        </div>
        <div class="col-lg-8">
            @if (! $ok)
                <div class="alert alert-light">{{ $pesan }} Coba muat ulang beberapa saat lagi.</div>
            @else
                <div class="row">
                    @foreach ($surah as $s)
                        <div class="col-sm-6 mb-2"><a href="{{ route('pondok.web.quran.surah', $s['number']) }}" class="card mb-0 text-reset" style="text-decoration:none"><div class="card-body py-2 d-flex justify-content-between align-items-center">
                            <div><b>{{ $s['number'] }}. {{ $s['englishName'] ?? '' }}</b><div class="small text-muted">{{ $s['englishNameTrans'] ?? '' }} · {{ $s['numberOfAyahs'] ?? '' }} ayat</div></div>
                            <div style="font-size:1.4rem" dir="rtl" lang="ar">{{ $s['name'] ?? '' }}</div>
                        </div></a></div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
