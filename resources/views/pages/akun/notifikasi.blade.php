{{-- C6: kotak masuk notifikasi (semua peran) --}}
@extends('layouts.tenant')
@section('title', 'Notifikasi')
@section('header-action')
    <form method="POST" action="{{ route('akun.notifications.readAll') }}">@csrf<button class="btn btn-sm btn-primary"><i class="fas fa-check-double"></i> Tandai semua dibaca</button></form>
@endsection
@section('main')
    <div class="mb-3">
        <a href="{{ route('akun.notifications') }}" class="btn btn-sm {{ ! request('kategori') && ! request('belum') ? 'btn-dark' : 'btn-light' }}">Semua</a>
        <a href="{{ route('akun.notifications', ['belum' => 1]) }}" class="btn btn-sm {{ request('belum') ? 'btn-dark' : 'btn-light' }}">Belum dibaca</a>
        @foreach ($kategori as $k)
            <a href="{{ route('akun.notifications', ['kategori' => $k]) }}" class="btn btn-sm {{ request('kategori') === $k ? 'btn-dark' : 'btn-light' }}">{{ ucfirst(str_replace('_', ' ', $k)) }}</a>
        @endforeach
    </div>
    <div class="card"><div class="card-body p-0">
        <ul class="list-unstyled mb-0">
            @forelse ($daftar as $n)
                @php $a = $n->toApiArray(); @endphp
                <li class="d-flex align-items-start p-3 border-bottom {{ $a['is_read'] ? '' : 'bg-light' }}">
                    <div class="mr-3 pt-1"><i class="fas fa-bell {{ $a['is_read'] ? 'text-muted' : 'text-primary' }}"></i></div>
                    <div class="flex-grow-1">
                        <form method="POST" action="{{ route('akun.notifications.open', $a['id']) }}">@csrf
                            <button class="btn btn-link p-0 text-left text-dark {{ $a['is_read'] ? '' : 'font-weight-bold' }}" style="white-space:normal">{{ $a['title'] }}</button>
                        </form>
                        <div class="small text-muted">{{ $a['body'] }}</div>
                        <div class="small text-muted mt-1">{{ $a['time_label'] }} @if ($a['category'])· {{ $a['category'] }}@endif</div>
                    </div>
                    <form method="POST" action="{{ route('akun.notifications.destroy', $a['id']) }}">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-link text-muted" title="Hapus"><i class="fas fa-times"></i></button></form>
                </li>
            @empty
                <li class="text-center text-muted py-5">Belum ada notifikasi.</li>
            @endforelse
        </ul>
    </div></div>
    {{ $daftar->links() }}
@endsection
