{{-- C10: detail catatan ustadz (otomatis ditandai dibaca) --}}
@extends('layouts.tenant')
@section('title', 'Catatan Ustadz')
@php $gambar = ! empty($n['image_url']) ? (str_starts_with((string) $n['image_url'], 'http') ? $n['image_url'] : asset($n['image_url'])) : null; @endphp
@section('header-action')
    <a href="{{ route('santri.web.catatan') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="card" style="max-width:760px">
        <div class="card-header"><h4>{{ $n['title'] ?? '(tanpa judul)' }}</h4><div class="card-header-action"><span class="badge badge-light">{{ $jenis[$n['type'] ?? ''] ?? '' }}</span></div></div>
        <div class="card-body">
            <p class="small text-muted">{{ ! empty($n['created_at']) ? \Illuminate\Support\Carbon::parse($n['created_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') : '' }}@if (! empty($n['creator']['name'])) · dari {{ $n['creator']['name'] }} @endif</p>
            <p class="wrap">{{ $n['note'] ?? '' }}</p>
            @if (! empty($n['reason']))<div class="small text-muted">Alasan</div><p class="wrap">{{ $n['reason'] }}</p>@endif
            @if (! empty($n['target_achievement']))<div class="small text-muted">Target / harapan</div><p class="wrap">{{ $n['target_achievement'] }}</p>@endif
            @if ($gambar)<a href="{{ $gambar }}" target="_blank" rel="noopener"><img src="{{ $gambar }}" alt="Lampiran" style="max-width:100%;max-height:360px;border-radius:6px"></a>@endif
        </div>
    </div>
@endsection
