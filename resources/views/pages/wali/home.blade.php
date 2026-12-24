{{-- C11: anak saya (sama dengan beranda aplikasi HP wali) --}}
@extends('pages.wali._layout')
@section('title', 'Anak Saya')
@section('main')
    @if (! $anak)
        <div class="card"><div class="card-body text-center text-muted py-5">
            <i class="fas fa-child fa-2x mb-2"></i><div>Belum ada anak yang terhubung ke akun ini.</div>
            <div class="small">Kalau anak Anda bersekolah di sekolah lain, minta kode aktivasi ke sekolah itu lalu buka <a href="{{ route('wali.web.activate.form') }}">aktivasi</a> dengan password akun ini.</div>
        </div></div>
    @endif
    <div class="row">
        @foreach ($anak as $a)
            <div class="col-md-6 col-lg-4">
                <div class="card wali-anak">
                    <div class="card-body">
                        <h6 class="mb-0"><a href="{{ route('wali.web.child', $a['id']) }}">{{ $a['name'] }}</a></h6>
                        <div class="text-muted small mb-3">{{ $a['school']['name'] ?? '' }}@if ($a['class']) &middot; Kelas {{ $a['class'] }}@endif</div>
                        @if ($a['locked'])
                            <div class="alert alert-warning small mb-0"><i class="fas fa-lock"></i> {{ $a['lock_message'] }}</div>
                        @else
                            @php $h = $a['hari_ini']['attendance'] ?? null; @endphp
                            <div class="small text-muted">Absen hari ini</div>
                            @if ($h)
                                <div>@include('pages.wali._status', ['s' => $h['status']])
                                    @if ($h['late_minutes'] > 0) <span class="text-warning small">terlambat {{ $h['late_minutes'] }} menit</span>@endif</div>
                                <div class="small mt-1">Masuk <b>{{ $h['check_in'] ?? '-' }}</b> &middot; Pulang <b>{{ $h['check_out'] ?? '-' }}</b></div>
                            @else
                                <div class="text-muted">{{ $a['hari_ini']['note'] ?? 'Belum ada catatan absen hari ini.' }}</div>
                            @endif
                            <div class="mt-3">
                                <a href="{{ route('wali.web.child', $a['id']) }}" class="btn btn-sm btn-light">Kehadiran</a>
                                <a href="{{ route('wali.web.child.points', $a['id']) }}" class="btn btn-sm btn-light">Poin</a>
                                <a href="{{ route('wali.web.child.leaves', $a['id']) }}" class="btn btn-sm btn-primary">Ajukan izin</a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-header"><h4>Pengumuman terbaru @if ($belumDibaca)<span class="badge badge-warning">{{ $belumDibaca }} belum dibaca</span>@endif</h4>
            <div class="card-header-action"><a href="{{ route('wali.web.announcements') }}" class="btn btn-sm btn-light">Semua</a></div></div>
        <div class="card-body">
            @forelse ($pengumuman as $p)
                <div class="mb-2"><b>{{ $p['title'] }}</b> <span class="text-muted small">&middot; {{ $p['school']['name'] ?? '' }}</span>
                    @if (! $p['is_read']) <span class="badge badge-warning">Baru</span>@endif</div>
            @empty
                <div class="text-muted">Belum ada pengumuman.</div>
            @endforelse
        </div>
    </div>
@endsection
