{{-- C9: detail catatan HR (otomatis ditandai dibaca) --}}
@extends('layouts.tenant')
@section('title', 'Catatan HR')
@section('header-action')
    <a href="{{ route('karyawan.catatan') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="card" style="max-width:760px">
        <div class="card-header"><h4>{{ $n['title'] ?? '(tanpa judul)' }}</h4><div class="card-header-action"><span class="badge badge-light">{{ $n['type_label'] ?? '' }}</span></div></div>
        <div class="card-body">
            <p class="small text-muted">{{ $n['date_label'] ?? '' }} {{ $n['time'] ?? '' }}@if (! empty($n['creator']['name'])) · dari {{ $n['creator']['name'] }} @endif</p>
            <p class="wrap">{{ $n['note'] ?? '' }}</p>
            @if (! empty($n['reason']))<div class="small text-muted">Alasan</div><p class="wrap">{{ $n['reason'] }}</p>@endif
            @if (! empty($n['target_achievement']))<div class="small text-muted">Target / harapan</div><p class="wrap">{{ $n['target_achievement'] }}</p>@endif
            @if (! empty($n['image_url']))<a href="{{ $n['image_url'] }}" target="_blank" rel="noopener"><img src="{{ $n['image_url'] }}" alt="Lampiran" style="max-width:100%;max-height:360px;border-radius:6px"></a>@endif
        </div>
    </div>
@endsection
