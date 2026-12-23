@extends('layouts.tenant')
@section('title', 'Catatan Santri')
@section('header-action')
    <a href="{{ route('pondok.web.notes.pdf', ['jenis' => request('jenis')]) }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF bulan ini</a>
    <a href="{{ route('pondok.web.notes.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tulis catatan</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <div class="col-md-3 mb-2"><select name="santri" class="form-control"><option value="">Semua santri</option>
                    @foreach ($santriList as $s)<option value="{{ $s->id }}" @selected((int) request('santri') === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2"><select name="jenis" class="form-control"><option value="">Semua jenis</option>
                    @foreach (\App\Models\Note::TYPE_LABELS as $k => $v)<option value="{{ $k }}" @selected(request('jenis') === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2"><select name="dibaca" class="form-control"><option value="">Semua</option><option value="belum" @selected(request('dibaca') === 'belum')>Belum dibaca</option></select></div>
                <div class="col-md-3 mb-2"><input type="text" name="q" class="form-control" value="{{ $q }}" placeholder="Cari judul / isi"></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Cari</button></div>
            </form>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Santri</th><th>Jenis</th><th>Catatan</th><th>Oleh</th><th>Dibaca</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $n)
                        <tr>
                            <td class="small">{{ $n->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                            <td>@if ($n->user)<a href="{{ route('pondok.web.santri.show', $n->user_id) }}">{{ $n->user->name }}</a><div class="small text-muted">{{ $n->user->department }}</div>@endif</td>
                            <td><span class="badge badge-light">{{ \App\Models\Note::TYPE_LABELS[$n->type] ?? $n->type }}</span></td>
                            <td class="wrap"><b>{{ $n->title }}</b><div class="small">{{ \Illuminate\Support\Str::limit($n->note, 120) }}</div>
                                @if ($n->image_url)<a href="{{ $n->image_full_url }}" target="_blank" rel="noopener" class="small">gambar</a>@endif</td>
                            <td class="small">{{ $n->creator?->name }}</td>
                            <td>{!! $n->is_read ? '<i class="fas fa-check text-success"></i>' : '<span class="small text-muted">belum</span>' !!}</td>
                            <td class="text-right">
                                <a href="{{ route('pondok.web.notes.edit', $n->id) }}" class="btn btn-sm btn-outline-primary">Ubah</a>
                                <form method="POST" action="{{ route('pondok.web.notes.destroy', $n->id) }}" class="d-inline" onsubmit="return confirm('Hapus catatan ini?')">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-link text-danger">Hapus</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada catatan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
