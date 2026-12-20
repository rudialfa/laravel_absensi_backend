@extends('layouts.tenant')
@section('title', 'Pengumuman')
@section('header-action')
    @if ($ubah)<a href="{{ route('school.web.announcements.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Buat pengumuman</a>@endif
@endsection
@section('main')
    @php
        $sasaran = \App\Http\Controllers\Web\School\AnnouncementController::SASARAN;
        $warna = ['draf' => 'light', 'terbit' => 'success', 'dibatalkan' => 'danger'];
    @endphp
    <ul class="nav nav-pills mb-3">
        @foreach (['' => 'Semua', 'draf' => 'Draf', 'terbit' => 'Terbit', 'dibatalkan' => 'Dibatalkan'] as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('school.web.announcements.index', array_filter(['status' => $k])) }}">{{ $v }}</a></li>
        @endforeach
    </ul>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Judul</th><th>Sasaran</th><th>Tayang</th><th>Status</th><th>Dibaca</th><th>Dibuat oleh</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $p)
                        <tr>
                            <td class="wrap"><a href="{{ route('school.web.announcements.show', $p->id) }}" class="font-weight-bold">{{ $p->title }}</a></td>
                            <td class="small">{{ $sasaran[$p->audience] ?? $p->audience }}{{ $p->audience === 'kelas' ? ': ' . $p->schoolClass?->name : '' }}{{ $p->audience === 'tingkat' ? ' ' . $p->grade_level : '' }}{{ $p->audience === 'unit' ? ': ' . $p->unit?->name : '' }}</td>
                            <td class="small">{{ $p->publish_at?->copy()->setTimezone($tz)->format('d/m/Y H:i') }}@if ($p->expires_at)<div class="text-muted">s/d {{ $p->expires_at->copy()->setTimezone($tz)->format('d/m/Y H:i') }}</div>@endif</td>
                            <td><span class="badge badge-{{ $warna[$p->status] ?? 'light' }}">{{ ucfirst($p->status) }}</span></td>
                            <td>{{ $p->recipients_count ? $p->dibaca_count . ' / ' . $p->recipients_count : '–' }}</td>
                            <td class="small">{{ $p->creator?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada pengumuman.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
