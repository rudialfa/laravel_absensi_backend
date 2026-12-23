@extends('layouts.tenant')
@section('title', $u->name)
@php $sandi = session('sandi_sekali'); @endphp
@section('header-action')
    <a href="{{ route('pondok.web.santri.index') }}" class="btn btn-outline-secondary">&laquo; Data santri</a>
    <a href="{{ route('pondok.web.santri.edit', $u->id) }}" class="btn btn-primary">Ubah</a>
@endsection
@section('main')
    @if ($sandi)
        <div class="alert alert-warning">
            <div class="font-weight-bold">{{ $sandi['judul'] }} untuk {{ $sandi['email'] }} (hanya ditampilkan sekali):</div>
            <div style="font-size:1.6rem;letter-spacing:.15rem;font-family:monospace">{{ $sandi['sandi'] }}</div>
            <small>Catat dan berikan kepada santri. Setelah halaman ini ditutup, password tidak bisa dilihat lagi.</small>
        </div>
    @endif
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><th>Email</th><td class="small">{{ $u->email }}</td></tr>
                        <tr><th>No. HP</th><td>{{ $u->phone }}</td></tr>
                        <tr><th>Kelas</th><td>{{ $u->department }}</td></tr>
                        <tr><th>Kamar</th><td>{{ $u->position }}</td></tr>
                        <tr><th>Wajah</th><td>{{ $u->face_embedding ? 'sudah didaftarkan' : 'belum didaftarkan' }}</td></tr>
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Akun</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('pondok.web.santri.reset-password', $u->id) }}" onsubmit="return confirm('Buat password baru untuk {{ addslashes($u->name) }}? Santri harus masuk ulang di aplikasi.')">@csrf
                        <button class="btn btn-outline-warning btn-block mb-3">Reset password</button></form>
                    <form method="POST" action="{{ route('pondok.web.santri.destroy', $u->id) }}" onsubmit="return confirm('Hapus permanen? Tidak bisa dibatalkan.')">@csrf @method('DELETE')
                        <label class="small text-danger mb-1">Hapus permanen (sama seperti aplikasi HP). Ketik nama santri:</label>
                        <input type="text" name="konfirmasi" class="form-control form-control-sm mb-2" placeholder="{{ $u->name }}" autocomplete="off">
                        <button class="btn btn-outline-danger btn-block btn-sm">Hapus santri</button></form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Absensi {{ now()->translatedFormat('F Y') }}</h4>
                    <div class="card-header-action"><a href="{{ route('pondok.web.santri.attendance', $u->id) }}" class="btn btn-sm btn-outline-primary">Riwayat harian</a></div></div>
                <div class="card-body">
                    @if ($rekap)
                        Hadir {{ $rekap['hadir'] }} &middot; terlambat {{ $rekap['terlambat'] }} ({{ $rekap['menit_telat'] }} mnt) &middot; izin {{ $rekap['izin'] }} &middot; tanpa keterangan {{ $rekap['tanpa_keterangan'] }}
                    @else <span class="text-muted">Santri nonaktif tidak dihitung.</span> @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Ngaji</h4>
                    <div class="card-header-action">
                        <a href="{{ route('pondok.web.mutabaah.create', ['santri' => $u->id]) }}" class="btn btn-sm btn-primary">Catat ngaji</a>
                        <a href="{{ route('pondok.web.mutabaah.card', $u->id) }}" class="btn btn-sm btn-outline-primary">Kartu ngaji</a></div></div>
                <div class="card-body">
                    @foreach ($progress as $kitab => $p)
                        <div>{{ ucfirst($kitab) }}: @if ($p) <b>{{ $p->label_posisi }}</b> ({{ $p->keterangan }}, {{ $p->tanggal->format('d/m/Y') }}) @else <span class="text-muted">belum ada</span> @endif</div>
                    @endforeach
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        @foreach ($ngaji as $m)
                            <tr><td>{{ $m->tanggal->format('d/m/Y') }} {{ $m->label_sesi }}</td><td>{{ $m->label_posisi }}</td><td>{{ $m->keterangan }}</td><td class="small">{{ $m->ustadz?->name }}</td></tr>
                        @endforeach
                    </table>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Izin terakhir</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        @forelse ($izin as $p)
                            <tr><td>{{ \Carbon\Carbon::parse($p->date_permission)->format('d/m/Y') }}</td><td class="wrap small">{{ $p->reason }}</td>
                                <td>@include('pages.pondok.permissions._status', ['v' => $p->is_approved])</td></tr>
                        @empty
                            <tr><td class="text-center text-muted py-3">Belum ada izin.</td></tr>
                        @endforelse
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
