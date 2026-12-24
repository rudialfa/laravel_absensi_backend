{{-- C6: detail tiket bantuan + percakapan --}}
@extends('layouts.tenant')
@section('title', 'Tiket ' . $nomor)
@php [$sl, $sw] = $status[$t->status] ?? [$t->status, 'light']; $tz = config('app.timezone'); @endphp
@section('header-action')<a href="{{ route('akun.tickets') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Tiket saya</a>@endsection
@section('main')
    <div class="card"><div class="card-body">
        <h5 class="mb-1">{{ $t->subject }}</h5>
        <div class="small text-muted mb-3"><span class="badge badge-{{ $sw }}">{{ $sl }}</span> · {{ $kategori[$t->category] ?? $t->category }} · prioritas {{ $prioritas[$t->priority] ?? $t->priority }} · {{ $t->created_at?->timezone($tz)->format('d/m/Y H:i') }}</div>
        <div style="white-space:pre-wrap">{{ $t->message }}</div>
    </div></div>
    @foreach ($balasan as $r)
        @php $saya = (int) $r->user_id === (int) auth()->id(); @endphp
        <div class="card {{ $saya ? '' : 'border-primary' }}"><div class="card-body">
            <div class="small text-muted mb-1"><b>{{ $saya ? 'Saya' : 'Tim ' . \App\Support\Brand::name() }}</b> · {{ $r->created_at?->timezone($tz)->format('d/m/Y H:i') }}</div>
            <div style="white-space:pre-wrap">{{ $r->message }}</div>
            @if ($r->attachment)<a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($r->attachment) }}" target="_blank"><img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($r->attachment) }}" alt="Lampiran" style="max-width:240px;max-height:200px" class="mt-2 rounded"></a>@endif
        </div></div>
    @endforeach
    @if ($t->status === 'closed')
        <div class="alert alert-light">Tiket ini sudah ditutup. <a href="{{ route('akun.tickets.create') }}">Buat tiket baru</a> kalau masih butuh bantuan.</div>
    @else
        <div class="card"><div class="card-body">
            <form method="POST" action="{{ route('akun.tickets.reply', $t->id) }}" enctype="multipart/form-data">
                @csrf
                <div class="form-group"><label>Balas</label><textarea name="message" class="form-control" rows="3" maxlength="5000">{{ old('message') }}</textarea></div>
                <div class="form-group"><input type="file" name="lampiran" accept="image/png,image/jpeg" class="form-control-file"><small class="text-muted">Lampiran gambar JPG / PNG, maks. 3 MB (opsional)</small></div>
                <button class="btn btn-primary"><i class="fas fa-reply"></i> Kirim balasan</button>
                @if ($t->status === 'resolved')<small class="text-muted ml-2">Membalas tiket yang selesai akan membukanya lagi.</small>@endif
            </form>
        </div></div>
    @endif
@endsection
