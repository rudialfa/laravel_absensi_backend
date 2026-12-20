@extends('layouts.tenant')
@section('title', $p->title)
@section('header-action')
    <a href="{{ route('school.web.announcements.index') }}" class="btn btn-outline-secondary">&laquo; Daftar pengumuman</a>
    @if ($ubah && $p->status === 'draf')
        <form method="POST" action="{{ route('school.web.announcements.publish', $p->id) }}" class="d-inline" onsubmit="return confirm('Terbitkan ke wali sekarang?')">@csrf<button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Terbitkan</button></form>
    @endif
    @if ($ubah && $p->status !== 'dibatalkan')
        <form method="POST" action="{{ route('school.web.announcements.cancel', $p->id) }}" class="d-inline" onsubmit="return confirm('Batalkan pengumuman? Pengumuman hilang dari aplikasi wali.')">@csrf<button class="btn btn-outline-danger">Batalkan</button></form>
    @endif
@endsection
@section('main')
    @php
        $sasaran = \App\Http\Controllers\Web\School\AnnouncementController::SASARAN;
        $warna = ['draf' => 'light', 'terbit' => 'success', 'dibatalkan' => 'danger'];
        $notif = ['menunggu' => 'menunggu dikirim', 'lewati' => 'tidak dikirim', 'terkirim' => 'terkirim', 'gagal' => 'gagal'];
    @endphp
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4><span class="badge badge-{{ $warna[$p->status] ?? 'light' }}">{{ ucfirst($p->status) }}</span></h4>
                    <div class="card-header-action small text-muted">oleh {{ $p->creator?->name }}</div></div>
                <div class="card-body">
                    <div style="white-space:pre-line">{{ $p->body }}</div>
                    <hr>
                    <table class="table table-sm mb-0">
                        <tr><th style="width:35%">Sasaran</th><td>{{ $sasaran[$p->audience] ?? $p->audience }}{{ $p->audience === 'kelas' ? ': ' . $p->schoolClass?->name : '' }}{{ $p->audience === 'tingkat' ? ' ' . $p->grade_level : '' }}{{ $p->audience === 'unit' ? ': ' . $p->unit?->name : '' }}
                            @if ($siswa->count())<div class="small">{{ $siswa->map(fn ($x) => $x->name . ' (' . $x->nis . ')')->implode(', ') }}</div>@endif</td></tr>
                        <tr><th>Mulai tayang</th><td>{{ $p->publish_at?->copy()->setTimezone($tz)->format('d/m/Y H:i') }}</td></tr>
                        <tr><th>Tayang sampai</th><td>{{ $p->expires_at ? $p->expires_at->copy()->setTimezone($tz)->format('d/m/Y H:i') : 'tidak dibatasi' }}</td></tr>
                        @if ($p->published_at)<tr><th>Diterbitkan</th><td>{{ $p->published_at->copy()->setTimezone($tz)->format('d/m/Y H:i') }}</td></tr>@endif
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body tw-stat">
                    <div class="ikon bg-primary"><i class="fas fa-envelope-open-text"></i></div>
                    <div><div class="angka">{{ $stat['dibaca'] }}<small class="text-muted" style="font-size:.9rem"> / {{ $stat['penerima'] }}</small></div>
                        <div class="ket">Wali sudah membaca{{ $stat['persen_dibaca'] !== null ? ' (' . $stat['persen_dibaca'] . '%)' : '' }} &middot; {{ $stat['antrean'] }} notifikasi menunggu</div></div>
                </div>
            </div>
        </div>
    </div>
    @if ($p->status !== 'draf')
        <div class="card">
            <div class="card-header"><h4>Penerima</h4></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr><th>Wali</th><th>Anak</th><th>Aplikasi wali</th><th>Notifikasi</th><th>Dibaca</th></tr></thead>
                        <tbody>
                        @forelse ($penerima as $r)
                            <tr>
                                <td>{{ $r->guardian?->name }} <span class="small text-muted">{{ $r->guardian?->phone }}</span></td>
                                <td class="small">{{ $r->student?->name }}{{ $r->student?->currentClass ? ' (' . $r->student->currentClass->name . ')' : '' }}</td>
                                <td>{!! $r->guardian?->user_id ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">belum</span>' !!}</td>
                                <td class="small">{{ $notif[$r->notify_status] ?? $r->notify_status }}</td>
                                <td class="small">{!! $r->read_at ? e($r->read_at->copy()->setTimezone($tz)->format('d/m H:i')) : '<span class="text-muted">belum</span>' !!}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada penerima.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @include('pages.hr._pager', ['hal' => ['sekarang' => $penerima->currentPage(), 'akhir' => $penerima->lastPage(), 'total' => $penerima->total()]])
    @endif
@endsection
