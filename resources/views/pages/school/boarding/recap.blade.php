@extends('layouts.tenant')
@section('title', 'Rekap Asrama')
@section('header-action')
    <a href="{{ route('school.web.boarding.index') }}" class="btn btn-outline-secondary">&laquo; Asrama</a>
@endsection
@section('main')
    @include('pages.school.activities._recap_table', [
        'aksi' => route('school.web.boarding.recap'),
        'unduh' => route('school.web.boarding.recap.export', array_filter(['dari' => $dari, 'sampai' => $sampai, 'asrama' => $d?->id])),
        'filterNama' => 'asrama', 'filterPilih' => $d?->id, 'filterSemua' => 'Semua asrama', 'pilihan' => $semua,
    ])
@endsection
