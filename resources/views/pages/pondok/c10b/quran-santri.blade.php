{{-- C10b: kartu ngaji & halaman Al-Qur'an yang sudah dibaca satu santri --}}
@extends('layouts.tenant')
@section('title', "Bacaan Al-Qur'an " . $s->name)
@php $q = $k['progress_quran'] ?? null; $i = $k['progress_iqro'] ?? null; $ay = $k['ayat_terakhir'] ?? null; $sudah = array_flip(array_map('intval', $b['halaman_dibaca'] ?? [])); @endphp
@section('header-action')
    <a href="{{ route('pondok.web.mutabaah.card', $s->id) }}" class="btn btn-sm btn-light mr-1">Kartu mutaba'ah</a>
    <a href="{{ route('pondok.web.quran') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Al-Qur'an</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-md-4"><div class="card"><div class="card-header"><h4>Al-Qur'an</h4></div><div class="card-body small">
            @if ($q)<div class="h5">{{ $q['halaman'] ?? '' }} <span class="badge badge-light">{{ $q['keterangan'] ?? '' }}</span></div><div>Berikutnya halaman {{ $q['halaman_berikutnya'] ?? '' }} · {{ ! empty($q['tanggal']) ? \Illuminate\Support\Carbon::parse($q['tanggal'])->format('d/m/Y') : '' }}</div>
            @else<span class="text-muted">Belum ada catatan Al-Qur'an.</span>@endif
            @if ($ay)<div class="mt-2 text-right" dir="rtl" lang="ar" style="font-size:1.3rem">{{ $ay['teks_pertama'] ?? '' }}</div><div class="text-muted">{{ $ay['terjemahan_pertama'] ?? '' }}</div>@endif
        </div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-header"><h4>Iqro</h4></div><div class="card-body small">
            @if ($i)<div class="h5">Jilid {{ $i['jilid'] ?? '' }} · {{ $i['halaman'] ?? '' }} <span class="badge badge-light">{{ $i['keterangan'] ?? '' }}</span></div><div>Berikutnya halaman {{ $i['halaman_berikutnya'] ?? '' }}</div>
            @else<span class="text-muted">Belum ada catatan Iqro.</span>@endif
        </div></div></div>
        <div class="col-md-4"><div class="card"><div class="card-header"><h4>Ringkasan</h4></div><div class="card-body small">
            {{ $b['total_halaman_unique'] ?? 0 }} halaman berbeda · tertinggi hal. {{ $b['halaman_tertinggi'] ?? 0 }} (± juz {{ $b['juz_perkiraan'] ?? 0 }}) · {{ $b['total_sesi'] ?? 0 }} sesi
        </div></div></div>
    </div>
    <div class="card"><div class="card-header"><h4>Peta 604 halaman</h4></div><div class="card-body">
        <div style="display:flex;flex-wrap:wrap;gap:2px">
            @for ($h = 1; $h <= 604; $h++)<span title="Hal. {{ $h }}" style="width:14px;height:14px;border-radius:2px;background:{{ isset($sudah[$h]) ? '#28a745' : '#e9ecef' }}"></span>@endfor
        </div>
        <div class="small text-muted mt-2"><span style="display:inline-block;width:10px;height:10px;background:#28a745"></span> sudah dibaca / disetor</div>
    </div></div>
@endsection
