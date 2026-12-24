{{-- C6: mulai chat dengan rekan satu lembaga --}}
@extends('layouts.tenant')
@section('title', 'Chat Baru')
@section('main')
    <form method="GET" class="mb-3"><div class="input-group">
        <input name="q" class="form-control" placeholder="Cari nama…" value="{{ $q }}"><div class="input-group-append"><button class="btn btn-primary">Cari</button></div>
    </div></form>
    <div class="card"><div class="card-body p-0">
        <ul class="list-unstyled mb-0">
            @forelse ($orang as $o)
                <li class="d-flex align-items-center p-3 border-bottom">
                    <div class="flex-grow-1"><b>{{ $o['name'] }}</b><div class="small text-muted">{{ $o['position'] ?? '' }} {{ ! empty($o['department']) ? '· ' . $o['department'] : '' }}</div></div>
                    <form method="POST" action="{{ route('akun.chat.open') }}">@csrf<input type="hidden" name="target_user_id" value="{{ $o['id'] }}"><button class="btn btn-sm btn-outline-primary"><i class="fas fa-comment"></i> Chat</button></form>
                </li>
            @empty
                <li class="text-center text-muted py-5">Tidak ada yang cocok.</li>
            @endforelse
        </ul>
    </div></div>
@endsection
