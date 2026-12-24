{{-- C10: catatan dari ustadz untuk santri --}}
@extends('layouts.tenant')
@section('title', 'Catatan Ustadz')
@php
    $warna = ['warning' => 'danger', 'praise' => 'success', 'performance' => 'info', 'absence' => 'warning', 'general' => 'light'];
    $wkt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->timezone(config('app.timezone'))->format('d/m/Y H:i') : '';
@endphp
@section('main')
    <div class="mb-3">
        <a href="{{ route('santri.web.catatan') }}" class="btn btn-sm {{ request('jenis') || request('baca') ? 'btn-light' : 'btn-primary' }}">Semua</a>
        <a href="{{ route('santri.web.catatan', ['baca' => 'belum']) }}" class="btn btn-sm {{ request('baca') === 'belum' ? 'btn-primary' : 'btn-light' }}">Belum dibaca</a>
        @foreach ($jenis as $k => $v)<a href="{{ route('santri.web.catatan', ['jenis' => $k]) }}" class="btn btn-sm {{ request('jenis') === $k ? 'btn-primary' : 'btn-light' }}">{{ $v }}</a>@endforeach
    </div>
    <div class="card"><div class="list-group list-group-flush">
        @forelse ($isi as $n)
            <a href="{{ route('santri.web.catatan.show', $n['id']) }}" class="list-group-item list-group-item-action {{ empty($n['is_read']) ? 'font-weight-bold' : '' }}">
                <div class="d-flex justify-content-between">
                    <span><span class="badge badge-{{ $warna[$n['type'] ?? ''] ?? 'light' }} mr-1">{{ $jenis[$n['type'] ?? ''] ?? ($n['type'] ?? '') }}</span>{{ $n['title'] ?? '(tanpa judul)' }}</span>
                    <small class="text-muted">{{ $wkt($n['created_at'] ?? null) }}</small>
                </div>
                <div class="small text-muted text-truncate">{{ \Illuminate\Support\Str::limit((string) ($n['note'] ?? ''), 140) }}</div>
            </a>
        @empty
            <div class="text-center text-muted py-5">Belum ada catatan dari ustadz.</div>
        @endforelse
    </div></div>
    @include('pages.hr._pager', ['hal' => $hal])
@endsection
