{{-- C10b: hasil cari ayat --}}
@extends('layouts.tenant')
@section('title', 'Cari ayat')
@section('header-action')
    <a href="{{ route('pondok.web.quran') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Al-Qur'an</a>
@endsection
@section('main')
    <form method="GET" class="mb-3" style="max-width:420px"><div class="input-group"><input name="q" class="form-control" minlength="3" value="{{ $q }}" required><div class="input-group-append"><button class="btn btn-primary">Cari</button></div></div></form>
    @if (! $ok)
        @if ($pesan)<div class="alert alert-light">{{ $pesan }}</div>@endif
    @else
        <p class="small text-muted">{{ $d['total'] ?? 0 }} hasil untuk "{{ $q }}"</p>
        <div class="card"><div class="list-group list-group-flush">
            @forelse ($d['matches'] ?? [] as $m)
                <a href="{{ route('pondok.web.quran.surah', $m['surah']['number'] ?? 1) }}" class="list-group-item list-group-item-action">
                    <b>{{ $m['surah']['englishName'] ?? '' }} {{ $m['ref'] ?? '' }}</b> <span class="small text-muted">· juz {{ $m['juz'] ?? '' }}, hal. {{ $m['page'] ?? '' }}</span>
                    <div class="small">{{ $m['terjemahan'] ?? '' }}</div>
                </a>
            @empty
                <div class="list-group-item text-muted">Tidak ada hasil.</div>
            @endforelse
        </div></div>
    @endif
@endsection
