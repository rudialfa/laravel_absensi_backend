{{-- C6: tiket bantuan saya --}}
@extends('layouts.tenant')
@section('title', 'Tiket Bantuan')
@section('header-action')<a href="{{ route('akun.tickets.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tiket baru</a>@endsection
@section('main')
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-sm table-striped mb-0">
            <thead><tr><th>No.</th><th>Judul</th><th>Status</th><th>Balasan</th><th>Diperbarui</th></tr></thead>
            @forelse ($tiket as $t)
                @php [$sl, $sw] = $status[$t->status] ?? [$t->status, 'light']; @endphp
                <tr>
                    <td class="small">{{ \App\Support\HelpCenterFormat::ticketNumber($t) }}</td>
                    <td><a href="{{ route('akun.tickets.show', $t->id) }}">{{ $t->subject }}</a></td>
                    <td><span class="badge badge-{{ $sw }}">{{ $sl }}</span></td>
                    <td>{{ $t->balasan }}</td>
                    <td class="small">{{ $t->updated_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-5">Belum ada tiket.</td></tr>
            @endforelse
        </table>
    </div></div></div>
    {{ $tiket->links() }}
@endsection
