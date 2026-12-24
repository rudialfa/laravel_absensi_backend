{{-- C10: mutaba'ah / kartu prestasi ngaji santri --}}
@extends('layouts.tenant')
@section('title', "Mutaba'ah Ngaji")
@php
    $warna = ['green' => 'success', 'blue' => 'primary', 'yellow' => 'warning', 'red' => 'danger'];
    $nilai = fn ($k) => in_array($k, ['A+', 'A', 'A-'], true) ? 'success' : (in_array($k, ['B+', 'B'], true) ? 'primary' : (in_array($k, ['B-', 'C+', 'C', 'C-'], true) ? 'warning' : 'danger'));
    $posisi = fn ($x) => ucfirst((string) ($x['kitab'] ?? '')) . ' Jilid ' . ($x['jilid'] ?? '') . ' – Hal. ' . ($x['halaman_dari'] ?? '') . (! empty($x['halaman_sampai']) && $x['halaman_sampai'] != ($x['halaman_dari'] ?? null) ? '–' . $x['halaman_sampai'] : '');
    $prog = (array) ($p['progress'] ?? []);
    $stat = (array) ($p['statistik'] ?? []);
@endphp
@section('header-action')
    <a href="{{ route('santri.web.ngaji.export') }}" class="btn btn-sm btn-light"><i class="fas fa-file-pdf"></i> PDF</a>
@endsection
@section('main')
    <div class="row">
        @foreach (['iqro' => 'Iqro', 'quran' => "Al-Qur'an"] as $k => $judul)
            @php $x = $prog[$k] ?? null; @endphp
            <div class="col-md-6">
                <div class="card"><div class="card-header"><h4>{{ $judul }}</h4></div><div class="card-body">
                    @if ($x)
                        <div class="h5 mb-1">Jilid {{ $x['jilid'] ?? '' }} · {{ $x['halaman_terakhir'] ?? '' }}</div>
                        <div class="mb-2"><span class="badge badge-{{ $warna[$x['warna_keterangan'] ?? ''] ?? 'light' }}">{{ $x['keterangan'] ?? '' }}</span> {{ ! empty($x['is_lanjut']) ? 'lanjut' : 'ulang' }}</div>
                        <div class="small text-muted">Berikutnya halaman {{ $x['halaman_berikutnya'] ?? '' }} · terakhir {{ ! empty($x['tanggal_terakhir']) ? \Illuminate\Support\Carbon::parse($x['tanggal_terakhir'])->format('d/m/Y') : '' }}</div>
                    @else
                        <div class="text-muted">Belum ada catatan.</div>
                    @endif
                </div></div>
            </div>
        @endforeach
    </div>
    <div class="mb-3 small">
        <span class="badge badge-light mr-1">Total sesi: <b>{{ $stat['keseluruhan']['total_sesi'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Lanjut: <b>{{ $stat['keseluruhan']['total_lanjut'] ?? 0 }}</b></span>
        <span class="badge badge-light mr-1">Ulang: <b>{{ $stat['keseluruhan']['total_ulang'] ?? 0 }}</b></span>
        <span class="badge badge-light">Bulan ini: <b>{{ $stat['bulan_ini']['total_sesi'] ?? 0 }} sesi</b></span>
    </div>
    <div class="mb-3">
        <a href="{{ route('santri.web.ngaji') }}" class="btn btn-sm {{ $kitab ? 'btn-light' : 'btn-primary' }}">Semua</a>
        <a href="{{ route('santri.web.ngaji', ['kitab' => 'iqro']) }}" class="btn btn-sm {{ $kitab === 'iqro' ? 'btn-primary' : 'btn-light' }}">Iqro</a>
        <a href="{{ route('santri.web.ngaji', ['kitab' => 'quran']) }}" class="btn btn-sm {{ $kitab === 'quran' ? 'btn-primary' : 'btn-light' }}">Al-Qur'an</a>
    </div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0 tw-table">
            <thead><tr><th>Tanggal</th><th>Sesi</th><th>Posisi</th><th>Nilai</th><th>Ustadz</th><th>Paraf</th></tr></thead>
            @forelse ($isi as $x)
                <tr>
                    <td class="small">{{ ! empty($x['tanggal']) ? \Illuminate\Support\Carbon::parse($x['tanggal'])->timezone(config('app.timezone'))->format('d/m/Y') : '' }}</td>
                    <td class="small">{{ ucfirst((string) ($x['sesi'] ?? '')) }}</td>
                    <td>{{ $posisi($x) }}@if (! empty($x['catatan']))<div class="small text-muted">{{ $x['catatan'] }}</div>@endif</td>
                    <td><span class="badge badge-{{ $nilai($x['keterangan'] ?? '') }}">{{ $x['keterangan'] ?? '' }}</span></td>
                    <td class="small">{{ $x['ustadz']['name'] ?? '' }}</td>
                    <td class="small">{!! ! empty($x['signed_by']) ? '<i class="fas fa-check text-success"></i>' : '–' !!}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">Belum ada catatan ngaji.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    @include('pages.hr._pager', ['hal' => $hal])
@endsection
