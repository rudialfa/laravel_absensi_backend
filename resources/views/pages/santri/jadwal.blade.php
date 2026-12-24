{{-- C10: jadwal & undangan santri --}}
@extends('layouts.tenant')
@section('title', 'Jadwal & Undangan')
@php $jawab = ['invited' => ['warning', 'Menunggu jawaban'], 'accepted' => ['success', 'Hadir'], 'declined' => ['danger', 'Tidak hadir']]; @endphp
@section('main')
    <div class="mb-3">
        <a href="{{ route('santri.web.jadwal') }}" class="btn btn-sm {{ $semua ? 'btn-light' : 'btn-primary' }}">Akan datang</a>
        <a href="{{ route('santri.web.jadwal', ['lihat' => 'semua']) }}" class="btn btn-sm {{ $semua ? 'btn-primary' : 'btn-light' }}">Semua</a>
    </div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Waktu</th><th>Judul</th><th>Kehadiran saya</th></tr></thead>
            @forelse ($isi as $s)
                @php $m = $s['my_participation']['status'] ?? null; @endphp
                <tr>
                    <td class="small">{{ \Illuminate\Support\Carbon::parse($s['start_datetime'])->format('d/m/Y H:i') }}@if (! empty($s['end_datetime'])) – {{ substr((string) $s['end_datetime'], 11, 5) }} @endif</td>
                    <td><a href="{{ route('santri.web.jadwal.show', $s['id']) }}">{{ $s['title'] ?? '' }}</a></td>
                    <td>@if ($m)<span class="badge badge-{{ $jawab[$m][0] ?? 'light' }}">{{ $jawab[$m][1] ?? $m }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-center text-muted py-5">Tidak ada jadwal.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    @include('pages.hr._pager', ['hal' => $hal])
@endsection
