@extends('layouts.tenant')
@section('title', 'Jadwal Kegiatan')
@section('header-action')
    <a href="{{ route('pondok.web.schedules.pdf') }}" class="btn btn-danger"><i class="fas fa-file-pdf"></i> PDF</a>
    <a href="{{ route('pondok.web.schedules.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Buat jadwal</a>
@endsection
@section('main')
    <ul class="nav nav-pills mb-3">
        <li class="nav-item"><a class="nav-link {{ $tampil === 'mendatang' ? 'active' : '' }}" href="{{ route('pondok.web.schedules.index') }}">Mendatang</a></li>
        <li class="nav-item"><a class="nav-link {{ $tampil === 'semua' ? 'active' : '' }}" href="{{ route('pondok.web.schedules.index', ['tampil' => 'semua']) }}">Semua</a></li>
    </ul>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Waktu</th><th>Judul</th><th>Jenis</th><th>Tempat</th><th>Peserta</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $s)
                        <tr>
                            <td class="small">{{ $s->start_datetime?->translatedFormat('D, d/m/Y H:i') }}{{ $s->end_datetime ? ' – ' . $s->end_datetime->format('H:i') : '' }}</td>
                            <td><a href="{{ route('pondok.web.schedules.show', $s->id) }}" class="font-weight-bold">{{ $s->title }}</a></td>
                            <td>{{ \App\Models\Schedule::TYPE_LABELS[$s->type] ?? $s->type }}</td><td class="small">{{ $s->location['name'] ?? '' }}</td>
                            <td>{{ $s->participants->count() }}</td><td><span class="badge badge-light">{{ \App\Models\Schedule::STATUS_LABELS[$s->status] ?? $s->status }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada jadwal.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
