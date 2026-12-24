{{-- C10: daftar surah Al-Qur'an --}}
@extends('layouts.tenant')
@section('title', "Al-Qur'an")
@section('main')
    @if (! $ok)
        <div class="alert alert-light">{{ $pesan }} Coba muat ulang beberapa saat lagi.</div>
    @else
        <div class="form-group" style="max-width:320px"><input id="cariSurah" class="form-control" placeholder="Cari surah…"></div>
        <div class="row" id="daftarSurah">
            @foreach ($surah as $s)
                <div class="col-sm-6 col-lg-4 mb-2" data-nama="{{ strtolower(($s['englishName'] ?? '') . ' ' . ($s['englishNameTrans'] ?? '') . ' ' . ($s['number'] ?? '')) }}">
                    <a href="{{ route('santri.web.quran.surah', $s['number']) }}" class="card mb-0 text-reset" style="text-decoration:none"><div class="card-body py-2 d-flex justify-content-between align-items-center">
                        <div><b>{{ $s['number'] }}. {{ $s['englishName'] ?? '' }}</b><div class="small text-muted">{{ $s['englishNameTrans'] ?? '' }} · {{ $s['numberOfAyahs'] ?? '' }} ayat</div></div>
                        <div style="font-size:1.4rem" dir="rtl" lang="ar">{{ $s['name'] ?? '' }}</div>
                    </div></a>
                </div>
            @endforeach
        </div>
    @endif
@endsection
@push('scripts')
    <script>
        (function () {
            var c = document.getElementById('cariSurah'); if (!c) { return; }
            c.addEventListener('input', function () { var q = c.value.toLowerCase(); document.querySelectorAll('#daftarSurah [data-nama]').forEach(function (el) { el.style.display = el.getAttribute('data-nama').indexOf(q) >= 0 ? '' : 'none'; }); });
        })();
    </script>
@endpush
