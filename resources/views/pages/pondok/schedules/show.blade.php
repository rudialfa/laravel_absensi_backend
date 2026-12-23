@extends('layouts.tenant')
@section('title', $s->title)
@section('header-action')
    <a href="{{ route('pondok.web.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Jadwal</a>
    <a href="{{ route('pondok.web.schedules.edit', $s->id) }}" class="btn btn-primary">Ubah</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <p><b>{{ $s->start_datetime?->translatedFormat('l, d F Y H:i') }}{{ $s->end_datetime ? ' – ' . $s->end_datetime->format('H:i') : '' }}</b></p>
                    <p class="mb-1">{{ \App\Models\Schedule::TYPE_LABELS[$s->type] ?? $s->type }} &middot; {{ $s->location['name'] ?? 'tanpa tempat' }} &middot;
                        <span class="badge badge-light">{{ \App\Models\Schedule::STATUS_LABELS[$s->status] ?? $s->status }}</span></p>
                    <p class="small text-muted">Penanggung jawab: {{ $s->user?->name }} &middot; dibuat oleh {{ $s->creator?->name }}</p>
                    @if ($s->description)<p class="wrap">{{ $s->description }}</p>@endif
                    <div class="mt-2">
                        @foreach (['done' => ['Tandai selesai', 'btn-outline-success'], 'canceled' => ['Batalkan', 'btn-outline-danger'], 'upcoming' => ['Aktifkan lagi', 'btn-outline-secondary']] as $st => [$lbl, $cls])
                            @if ($s->status !== $st)<form method="POST" action="{{ route('pondok.web.schedules.status', $s->id) }}" class="d-inline">@csrf
                                <input type="hidden" name="status" value="{{ $st }}"><button class="btn btn-sm {{ $cls }}">{{ $lbl }}</button></form>@endif
                        @endforeach
                        <form method="POST" action="{{ route('pondok.web.schedules.destroy', $s->id) }}" class="d-inline" onsubmit="return confirm('Hapus jadwal ini?')">@csrf @method('DELETE')
                            <button class="btn btn-sm btn-link text-danger">Hapus</button></form>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Peserta ({{ $s->participants->count() }})</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($s->participants as $p)
                            <tr><td>{{ $p->user?->name }} <span class="small text-muted">{{ $p->user?->role }}</span></td><td class="small">{{ $p->status }}</td>
                                <td class="text-right"><form method="POST" action="{{ route('pondok.web.schedules.participants.destroy', [$s->id, $p->user_id]) }}">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger p-0">hapus</button></form></td></tr>
                        @empty
                            <tr><td class="text-muted text-center py-3">Belum ada peserta.</td></tr>
                        @endforelse
                    </table>
                </div>
                @if ($calon->isNotEmpty())
                    <form method="POST" action="{{ route('pondok.web.schedules.participants.store', $s->id) }}" class="card-body">@csrf
                        <select name="participants[]" class="form-control mb-2" multiple size="5">@foreach ($calon as $o)<option value="{{ $o->id }}">{{ $o->name }} ({{ $o->role }})</option>@endforeach</select>
                        <button class="btn btn-sm btn-outline-primary">Tambah peserta</button></form>
                @endif
            </div>
        </div>
    </div>
@endsection
