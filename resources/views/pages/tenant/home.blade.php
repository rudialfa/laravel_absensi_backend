@extends('layouts.tenant')
@section('title', $judul)
@section('main')
    <div class="card">
        <div class="card-body text-center py-5">
            <i class="fas fa-tools fa-3x text-primary mb-3"></i>
            <h5>Selamat datang, {{ auth()->user()->name }}</h5>
            <p class="text-muted mb-0" style="max-width:560px;margin:0 auto">{{ $pesan }}</p>
        </div>
    </div>
@endsection
