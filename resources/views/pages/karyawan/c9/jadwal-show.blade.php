{{-- C9: detail jadwal + jawab undangan --}}
@extends('layouts.tenant')
@section('title', $s['title'] ?? 'Jadwal')
@php
    $saya = (array) ($s['my_participation'] ?? []);
    $jawab = ['invited' => ['warning', 'Menunggu jawaban'], 'accepted' => ['success', 'Hadir'], 'declined' => ['danger', 'Tidak hadir']];
    $bisa = $saya && ! in_array($s['time_status'] ?? '', ['past', 'canceled', 'done'], true);
    $lok = $s['location'] ?? null;
@endphp
@section('header-action')
    <a href="{{ route('karyawan.jadwal') }}" class="btn btn-sm btn-light"><i class="fas fa-arrow-left"></i> Kembali</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $s['title'] ?? '' }}</h4><div class="card-header-action"><span class="badge badge-light">{{ $s['type_label'] ?? '' }}</span> <span class="badge badge-info">{{ $s['status_label'] ?? '' }}</span></div></div>
                <div class="card-body">
                    <p><i class="far fa-clock"></i> {{ $s['date_label'] ?? '' }} · {{ $s['time_label'] ?? '' }}</p>
                    @if ($lok)<p><i class="fas fa-map-marker-alt"></i> {{ is_array($lok) ? ($lok['name'] ?? $lok['address'] ?? implode(', ', array_filter(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $lok)))) : $lok }}</p>@endif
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
                            <form method="POST" action="{{ route('karyawan.jadwal.respond', $s['id']) }}">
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
            <div class="card">
                <div class="card-header"><h4>Peserta ({{ $s['participant_counts']['total'] ?? 0 }})</h4></div>
                <div class="list-group list-group-flush">
                    @forelse ($s['participants'] ?? [] as $p)
                        <div class="list-group-item d-flex justify-content-between"><span>{{ $p['user']['name'] ?? '' }}</span><span class="badge badge-{{ $jawab[$p['status'] ?? ''][0] ?? 'light' }}">{{ $jawab[$p['status'] ?? ''][1] ?? '' }}</span></div>
                    @empty
                        <div class="list-group-item text-muted small">Tidak ada peserta lain.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
