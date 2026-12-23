@extends('layouts.tenant')
@section('title', 'Ubah Hari Libur')
@section('header-action')
    <a href="{{ route('pondok.web.holidays.index', ['tahun' => $h->start_date?->format('Y')]) }}" class="btn btn-outline-secondary">&laquo; Hari libur</a>
@endsection
@section('main')
    <div class="card" style="max-width:520px">
        @include('pages.pondok.holidays._form', ['h' => $h, 'aksi' => route('pondok.web.holidays.update', $h->id)])
    </div>
@endsection
