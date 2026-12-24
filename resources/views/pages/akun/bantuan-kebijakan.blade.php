{{-- C6: isi kebijakan aplikasi --}}
@extends('layouts.tenant')
@section('title', $p->title)
@section('header-action')<a href="{{ route('akun.help') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Bantuan</a>@endsection
@section('main')
    <div class="card"><div class="card-body">
        @if ($p->version)<div class="small text-muted mb-2">Versi {{ $p->version }} @if ($p->published_at)· berlaku {{ \Illuminate\Support\Carbon::parse($p->published_at)->timezone(config('app.timezone'))->translatedFormat('d F Y') }}@endif</div>@endif
        {!! \App\Support\Web\AkunWidget::isiAman($p->content) !!}
    </div></div>
@endsection
