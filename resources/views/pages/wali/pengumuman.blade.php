{{-- C11: pengumuman sekolah untuk wali --}}
@extends('pages.wali._layout')
@section('title', 'Pengumuman')
@section('main')
    @if ($belumDibaca)
        <p class="text-muted">{{ $belumDibaca }} pengumuman belum dibaca.</p>
    @endif
    @forelse ($isi as $p)
        <div class="card {{ $p['is_read'] ? '' : 'border-warning' }}">
            <div class="card-header"><h4>{{ $p['title'] }}</h4>
                <div class="card-header-action">
                    @if ($p['is_read'])
                        <span class="badge badge-light">Sudah dibaca</span>
                    @else
                        <form method="POST" action="{{ route('wali.web.announcements.read', $p['id']) }}" class="d-inline">@csrf
                            <span class="badge badge-warning mr-1">Belum dibaca</span><button class="btn btn-sm btn-outline-primary">Tandai dibaca</button></form>
                    @endif
                </div></div>
            <div class="card-body">
                <div class="text-muted small mb-2">{{ $p['school']['name'] ?? '' }}@if ($p['published_at']) &middot; {{ \Illuminate\Support\Carbon::parse($p['published_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}@endif
                    @if ($p['expires_at']) &middot; tampil sampai {{ \Illuminate\Support\Carbon::parse($p['expires_at'])->timezone(config('app.timezone'))->format('d/m/Y') }}@endif</div>
                <div style="white-space:pre-line">{{ $p['body'] }}</div>
            </div>
        </div>
    @empty
        <div class="card"><div class="card-body text-center text-muted py-5">Belum ada pengumuman.</div></div>
    @endforelse
@endsection
