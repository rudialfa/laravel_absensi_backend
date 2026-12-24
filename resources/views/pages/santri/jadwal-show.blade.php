{{-- C10: detail jadwal + jawab undangan --}}
@extends('layouts.tenant')
@section('title', $s['title'] ?? 'Jadwal')
@php
    $saya = (array) ($s['my_participation'] ?? []);
    $jawab = ['invited' => ['warning', 'Menunggu jawaban'], 'accepted' => ['success', 'Hadir'], 'declined' => ['danger', 'Tidak hadir']];
    $akhir = $s['end_datetime'] ?? $s['start_datetime'] ?? null;
    $bisa = $saya && ! in_array($s['status'] ?? '', ['canceled', 'done'], true) && ! ($akhir && \Illuminate\Support\Carbon::parse($akhir)->lt(now()));
    $lok = $s['location'] ?? null;
@endphp
@section('header-action')
    <a href="{{ route('santri.web.jadwal') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $s['title'] ?? '' }}</h4></div>
                <div class="card-body">
                    <p><i class="far fa-clock"></i> {{ \Illuminate\Support\Carbon::parse($s['start_datetime'])->translatedFormat('l, d F Y H:i') }}@if (! empty($s['end_datetime'])) – {{ substr((string) $s['end_datetime'], 11, 5) }} @endif</p>
                    @if ($lok)<p><i class="fas fa-map-marker-alt"></i> {{ is_array($lok) ? ($lok['name'] ?? $lok['address'] ?? '') : $lok }}</p>@endif
                    @if (! empty($s['description']))<p class="wrap">{{ $s['description'] }}</p>@endif
                    @if (! empty($s['creator']['name']))<p class="small text-muted mb-0">Dibuat oleh {{ $s['creator']['name'] }}</p>@endif
                </div>
            </div>
            @if ($saya)
                <div class="card">
                    <div class="card-header"><h4>Kehadiran saya</h4><div class="card-header-action"><span class="badge badge-{{ $jawab[$saya['status'] ?? ''][0] ?? 'light' }}">{{ $jawab[$saya['status'] ?? ''][1] ?? '' }}</span></div></div>
                    <div class="card-body">
                        @if (! empty($saya['note']))<p class="small">Catatan saya: {{ $saya['note'] }}</p>@endif
                        @if ($bisa)
                            <form method="POST" action="{{ route('santri.web.jadwal.respond', $s['id']) }}">
                                @csrf
                                <div class="form-group"><input name="note" class="form-control" maxlength="500" placeholder="Catatan (wajib bila tidak hadir)" value="{{ old('note') }}"></div>
                                <button class="btn btn-success" name="status" value="accepted"><i class="fas fa-check"></i> Saya hadir</button>
                                <button class="btn btn-outline-danger" name="status" value="declined"><i class="fas fa-times"></i> Tidak bisa hadir</button>
                            </form>
                        @else
                            <p class="small text-muted mb-0">Jadwal sudah lewat / selesai / dibatalkan.</p>
                        @endif
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-5">
            <div class="card"><div class="card-header"><h4>Peserta</h4></div><div class="list-group list-group-flush">
                @forelse ($s['participants'] ?? [] as $p)
                    <div class="list-group-item d-flex justify-content-between"><span>{{ $p['user']['name'] ?? '' }}</span><span class="badge badge-{{ $jawab[$p['status'] ?? ''][0] ?? 'light' }}">{{ $jawab[$p['status'] ?? ''][1] ?? '' }}</span></div>
                @empty
                    <div class="list-group-item text-muted small">Tidak ada peserta lain.</div>
                @endforelse
            </div></div>
        </div>
    </div>
@endsection
