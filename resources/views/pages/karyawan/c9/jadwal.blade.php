{{-- C9: jadwal & undangan karyawan --}}
@extends('layouts.tenant')
@section('title', 'Jadwal & Undangan')
@php $jawab = ['invited' => ['warning', 'Menunggu jawaban'], 'accepted' => ['success', 'Hadir'], 'declined' => ['danger', 'Tidak hadir']]; @endphp
@section('main')
    @if ($undangan)
        <div class="card border-warning">
            <div class="card-header"><h4>Undangan menunggu jawaban ({{ count($undangan) }})</h4></div>
            <div class="list-group list-group-flush">
                @foreach ($undangan as $u)
                    @php $s = (array) ($u['schedule'] ?? []); @endphp
                    @if ($s)
                        <a href="{{ route('karyawan.jadwal.show', $s['id']) }}" class="list-group-item list-group-item-action">
                            <b>{{ $s['title'] ?? '' }}</b> <span class="text-muted small">· {{ $s['date_label'] ?? '' }} {{ $s['time_label'] ?? '' }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    @endif
    <div class="mb-3">
        <a href="{{ route('karyawan.jadwal') }}" class="btn btn-sm {{ $semua ? 'btn-light' : 'btn-primary' }}">Akan datang</a>
        <a href="{{ route('karyawan.jadwal', ['lihat' => 'semua']) }}" class="btn btn-sm {{ $semua ? 'btn-primary' : 'btn-light' }}">Semua</a>
    </div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Waktu</th><th>Judul</th><th>Jenis</th><th>Status</th><th>Kehadiran saya</th></tr></thead>
            @forelse ($isi as $s)
                @php $m = $s['my_participation']['status'] ?? null; @endphp
                <tr>
                    <td class="small">{{ $s['date_label'] ?? '' }}<br>{{ $s['time_label'] ?? '' }}</td>
                    <td><a href="{{ route('karyawan.jadwal.show', $s['id']) }}">{{ $s['title'] ?? '' }}</a></td>
                    <td class="small">{{ $s['type_label'] ?? '' }}</td>
                    <td class="small">{{ $s['status_label'] ?? '' }}</td>
                    <td>@if ($m)<span class="badge badge-{{ $jawab[$m][0] ?? 'light' }}">{{ $jawab[$m][1] ?? $m }}</span>@elseif (! empty($s['is_owner']))<span class="badge badge-light">Jadwal saya</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">Tidak ada jadwal.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    @include('pages.hr._pager', ['hal' => $hal])
@endsection
