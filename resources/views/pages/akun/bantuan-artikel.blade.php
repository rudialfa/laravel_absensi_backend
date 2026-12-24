{{-- C6: isi artikel bantuan --}}
@extends('layouts.tenant')
@section('title', 'Bantuan')
@section('header-action')<a href="{{ route('akun.help') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Semua bantuan</a>@endsection
@section('main')
    <div class="row">
        <div class="col-lg-8"><div class="card"><div class="card-body">
            <div class="small text-muted mb-1">{{ $a->category }}</div>
            <h4>{{ $a->title }}</h4>
            <div class="mt-3 isi-artikel">{!! \App\Support\Web\AkunWidget::isiAman($a->content) !!}</div>
            <div class="small text-muted mt-4">Diperbarui {{ $a->updated_at?->timezone(config('app.timezone'))->translatedFormat('d F Y') }}</div>
        </div></div></div>
        <div class="col-lg-4">
            @if ($terkait->isNotEmpty())
                <div class="card"><div class="card-header"><h4>Artikel terkait</h4></div><div class="card-body small">
                    @foreach ($terkait as $t)<a href="{{ route('akun.help.article', $t->id) }}" class="d-block mb-1">{{ $t->title }}</a>@endforeach
                </div></div>
            @endif
            <div class="card"><div class="card-body small">Belum terjawab? <a href="{{ route('akun.tickets.create') }}">Buat tiket bantuan</a>.</div></div>
        </div>
    </div>
@endsection
