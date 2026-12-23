@extends('layouts.tenant')
@section('title', 'Rekap Kehadiran Kegiatan')
@section('header-action')
    <a href="{{ route('school.web.activities.index') }}" class="btn btn-outline-secondary">&laquo; Kegiatan</a>
@endsection
@section('main')
    @include('pages.school.activities._recap_table', [
        'aksi' => route('school.web.activities.recap'),
        'unduh' => route('school.web.activities.recap.export', array_filter(['dari' => $dari, 'sampai' => $sampai, 'kegiatan' => $k?->id])),
        'filterNama' => 'kegiatan', 'filterPilih' => $k?->id, 'filterSemua' => 'Semua kegiatan', 'pilihan' => $semua,
    ])
@endsection
