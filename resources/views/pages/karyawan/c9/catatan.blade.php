{{-- C9: catatan dari HR untuk karyawan --}}
@extends('layouts.tenant')
@section('title', 'Catatan HR')
@php $warna = ['warning' => 'danger', 'praise' => 'success', 'performance' => 'info', 'absence' => 'warning', 'general' => 'light']; @endphp
@section('header-action')
    @if ($belum > 0)
        <form method="POST" action="{{ route('karyawan.catatan.readall') }}">@csrf<button class="btn btn-sm btn-light"><i class="fas fa-check-double"></i> Tandai semua dibaca ({{ $belum }})</button></form>
    @endif
@endsection
@section('main')
    <div class="mb-3">
        <a href="{{ route('karyawan.catatan') }}" class="btn btn-sm {{ request('jenis') || request('baca') ? 'btn-light' : 'btn-primary' }}">Semua</a>
        <a href="{{ route('karyawan.catatan', ['baca' => 'belum']) }}" class="btn btn-sm {{ request('baca') === 'belum' ? 'btn-primary' : 'btn-light' }}">Belum dibaca</a>
        @foreach ($jenis as $k => $v)
            <a href="{{ route('karyawan.catatan', ['jenis' => $k]) }}" class="btn btn-sm {{ request('jenis') === $k ? 'btn-primary' : 'btn-light' }}">{{ $v }}</a>
        @endforeach
    </div>
    <div class="card"><div class="card-body p-0">
        <div class="list-group list-group-flush">
            @forelse ($isi as $n)
                <a href="{{ route('karyawan.catatan.show', $n['id']) }}" class="list-group-item list-group-item-action {{ empty($n['is_read']) ? 'font-weight-bold' : '' }}">
                    <div class="d-flex justify-content-between">
                        <span><span class="badge badge-{{ $warna[$n['type'] ?? ''] ?? 'light' }} mr-1">{{ $n['type_label'] ?? '' }}</span>{{ $n['title'] ?? '(tanpa judul)' }}</span>
                        <small class="text-muted">{{ $n['date_label'] ?? '' }} {{ $n['time'] ?? '' }}</small>
                    </div>
                    <div class="small text-muted text-truncate">{{ \Illuminate\Support\Str::limit((string) ($n['note'] ?? ''), 140) }}</div>
                </a>
            @empty
                <div class="text-center text-muted py-5">Belum ada catatan dari HR.</div>
            @endforelse
        </div>
    </div></div>
    @include('pages.hr._pager', ['hal' => $hal])
@endsection
