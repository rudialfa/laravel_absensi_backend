{{-- C10b: baca satu surah (ustadz) (teks Arab + terjemahan) --}}
@extends('layouts.tenant')
@section('title', $ok ? (($s['englishName'] ?? '') . ' · ' . ($s['name'] ?? '')) : "Al-Qur'an")
@section('header-action')
    <a href="{{ route('pondok.web.quran') }}" class="btn btn-sm btn-light mr-1"><i class="fas fa-list"></i> Daftar surah</a>
    @if ($nomor > 1)<a href="{{ route('pondok.web.quran.surah', $nomor - 1) }}" class="btn btn-sm btn-light mr-1">&laquo;</a>@endif
    @if ($nomor < 114)<a href="{{ route('pondok.web.quran.surah', $nomor + 1) }}" class="btn btn-sm btn-light">&raquo;</a>@endif
@endsection
@section('main')
    @if (! $ok)
        <div class="alert alert-light">{{ $pesan }} Coba muat ulang beberapa saat lagi.</div>
    @else
        <div class="card" style="max-width:900px">
            <div class="card-header"><h4>{{ $s['number'] ?? '' }}. {{ $s['englishName'] ?? '' }} <small class="text-muted">({{ $s['englishNameTrans'] ?? '' }}, {{ $s['numberOfAyahs'] ?? '' }} ayat)</small></h4></div>
            <div class="list-group list-group-flush">
                @foreach ($s['ayahs'] ?? [] as $a)
                    <div class="list-group-item">
                        <div class="d-flex"><span class="badge badge-light mr-3 align-self-start">{{ $a['numberInSurah'] ?? '' }}</span>
                            <div class="flex-fill text-right" dir="rtl" lang="ar" style="font-size:1.6rem;line-height:2.6rem">{{ $a['text'] ?? '' }}</div></div>
                        @if (! empty($a['terjemahan']))<div class="small text-muted mt-2">{{ $a['terjemahan'] }}</div>@endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endsection
