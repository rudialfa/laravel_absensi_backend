@extends('layouts.app')

@section('title', 'Kesiapan Wajah')

@section('main')
    {{-- C19b: siapa yang masih memakai aplikasi lama (wajah dicocokkan di HP) sebelum FACE_LEGACY_EMBEDDING=false --}}
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Kesiapan Wajah</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Kesiapan Wajah</div>
                </div>
            </div>
            <div class="section-body">
                <div class="card">
                    <div class="card-body">
                        <p class="mb-2">Aplikasi lama (sebelum 1.1.1+38) mencocokkan wajah di HP, jadi server masih mengirim data wajah karyawan / santri ke HP HR dan ustadz.
                            Aplikasi baru mencocokkan wajah di server. Halaman ini mencatat HP mana yang masih memakai aplikasi lama saat membuka daftar absen atau menandai absen.</p>
                        <p class="mb-0">Setelan sekarang: <b>FACE_LEGACY_EMBEDDING={{ $legacy ? 'true' : 'false' }}</b>
                            ({{ $legacy ? 'aplikasi lama masih dilayani' : 'aplikasi lama sudah ditolak; data wajah tidak pernah dikirim ke HP' }}).</p>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-icon bg-danger"><i class="fas fa-mobile-alt"></i></div><div class="card-wrap"><div class="card-header"><h4>Masih aplikasi lama ({{ $hari }} hari)</h4></div><div class="card-body">{{ $hitung['lama'] }}</div></div></div></div>
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-icon bg-success"><i class="fas fa-check"></i></div><div class="card-wrap"><div class="card-header"><h4>Sudah aplikasi baru</h4></div><div class="card-body">{{ $hitung['baru'] }}</div></div></div></div>
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-icon bg-secondary"><i class="fas fa-question"></i></div><div class="card-wrap"><div class="card-header"><h4>Belum terlihat</h4></div><div class="card-body">{{ $hitung['belum'] }}</div></div></div></div>
                </div>

                @if (! $legacy)
                    <div class="alert alert-light">Aplikasi lama sudah dimatikan. Daftar di bawah hanya catatan.</div>
                @elseif ($siap)
                    <div class="alert alert-success mb-4">
                        <b>Siap dimatikan.</b> {{ $hitung['baru'] }} petugas sudah memakai aplikasi baru dan tidak ada pemakaian aplikasi lama dalam {{ $hari }} hari terakhir.
                        Di server: ubah <code>FACE_LEGACY_EMBEDDING=false</code> di .env, lalu <code>sudo -u www-data php artisan config:cache</code>.
                        @if ($hitung['belum'])<br>Catatan: {{ $hitung['belum'] }} petugas belum pernah terlihat (mungkin tidak memakai absen wajah); setelah dimatikan, bila mereka memakai aplikasi lama akan diminta memperbarui aplikasi.@endif
                    </div>
                @else
                    <div class="alert alert-warning mb-4">
                        <b>Belum siap.</b> {{ $hitung['lama'] }} petugas masih memakai aplikasi lama dalam {{ $hari }} hari terakhir. Minta mereka memperbarui aplikasi dari Play Store,
                        lalu buka menu absen sekali supaya tercatat. Jangan ubah FACE_LEGACY_EMBEDDING dulu.
                    </div>
                @endif

                <div class="card">
                    <div class="card-header"><h4>HR (perusahaan) & ustadz (pondok/TPQ)</h4></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Status</th><th>Nama</th><th>Peran</th><th>Lembaga</th><th>Aplikasi baru terakhir</th><th>Aplikasi lama terakhir</th></tr></thead>
                                <tbody>
                                    @forelse ($baris as $b)
                                        <tr>
                                            <td>
                                                @if ($b->status === 'lama')<span class="badge badge-danger">Masih aplikasi lama</span>
                                                @elseif ($b->status === 'baru')<span class="badge badge-success">Aplikasi baru</span>
                                                @else<span class="badge badge-secondary">Belum terlihat</span>@endif
                                            </td>
                                            <td>{{ $b->user->name }}@if (! $b->user->is_active) <small class="text-muted">(nonaktif)</small>@endif</td>
                                            <td>{{ $b->user->role === 'hr' ? 'HR' : 'Ustadz' }}</td>
                                            <td>{{ $b->lembaga->name }} <small class="text-muted">{{ $b->lembaga->type === 'company' ? 'perusahaan' : 'pondok/TPQ' }}</small></td>
                                            <td>{{ $b->baru ? $b->baru->timezone(config('app.timezone'))->format('d/m/Y H:i') : '-' }}</td>
                                            <td>{{ $b->lama ? $b->lama->timezone(config('app.timezone'))->format('d/m/Y H:i') : '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center text-muted">Belum ada HR / ustadz.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <p class="text-muted small">Dicatat paling sering sekali per 10 menit per orang, mulai sejak tahap C19b dipasang. Satu orang bisa tercatat di dua kolom bila memakai dua HP.</p>
            </div>
        </section>
    </div>
@endsection
