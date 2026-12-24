{{-- C6: daftar percakapan chat --}}
@extends('layouts.tenant')
@section('title', 'Chat')
@section('header-action')<a href="{{ route('akun.chat.new') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Chat baru</a>@endsection
@section('main')
    <div class="card"><div class="card-body p-0">
        <ul class="list-unstyled mb-0">
            @forelse ($daftar as $c)
                @php $o = $c['other_user'] ?? []; $foto = ! empty($o['image_url']) ? (str_starts_with($o['image_url'], 'http') ? $o['image_url'] : asset($o['image_url'])) : asset('backend/asset/img/avatar/avatar-1.png'); @endphp
                <li class="border-bottom">
                    <a href="{{ route('akun.chat.room', $c['id']) }}" class="d-flex align-items-center p-3 text-decoration-none text-dark">
                        <img src="{{ $foto }}" alt="" class="rounded-circle mr-3" width="42" height="42" style="object-fit:cover">
                        <div class="flex-grow-1" style="min-width:0">
                            <div class="d-flex justify-content-between"><b>{{ $o['name'] ?? '–' }}</b><span class="small text-muted">{{ $c['last_message_time'] ?? '' }}</span></div>
                            <div class="small text-muted text-truncate">{{ is_array($c['last_message'] ?? null) ? ($c['last_message']['preview'] ?? $c['last_message']['body'] ?? '') : ($c['last_message'] ?? '') }}</div>
                        </div>
                        @if (($c['unread_count'] ?? 0) > 0)<span class="badge badge-primary ml-2">{{ $c['unread_count'] }}</span>@endif
                    </a>
                </li>
            @empty
                <li class="text-center text-muted py-5">Belum ada percakapan. <a href="{{ route('akun.chat.new') }}">Mulai chat</a>.</li>
            @endforelse
        </ul>
    </div></div>
@endsection
