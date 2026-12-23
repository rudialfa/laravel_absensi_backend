@extends('layouts.app')

@section('title', 'Pesan Masuk')

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Pesan Masuk</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item">Pesan Masuk</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')

            <p class="text-muted">Pesan dari formulir kontak website. Notifikasi email dikirim ke
                <b>{{ $emailAdmin ?? 'belum diatur' }}</b>
                (atur di <a href="{{ route('superadmin.website.content.edit', 'kontak') }}">Konten Halaman &rsaquo; Kontak</a> atau email support di Pengaturan Sistem).</p>

            <div class="card">
                <div class="card-header d-flex flex-wrap" style="gap:8px">
                    <ul class="nav nav-pills mr-auto" style="gap:4px">
                        <li class="nav-item"><a class="nav-link {{ ! $status ? 'active' : '' }}" href="{{ route('superadmin.website.messages.index') }}">Semua</a></li>
                        @foreach (\App\Models\Website\ContactMessage::STATUS as $k => $l)
                            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('superadmin.website.messages.index', ['status' => $k]) }}">{{ $l }}
                                <span class="badge {{ $status === $k ? 'badge-white' : 'badge-' . \App\Models\Website\ContactMessage::WARNA[$k] }}">{{ $hitung[$k] ?? 0 }}</span></a></li>
                        @endforeach
                    </ul>
                    <form class="form-inline" method="GET">
                        @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                        <input type="text" name="q" value="{{ $cari }}" class="form-control form-control-sm mr-1" placeholder="Cari nama, email, HP, lembaga">
                        <button class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                    </form>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead><tr><th>Waktu</th><th>Pengirim</th><th>Keperluan</th><th>Pesan</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse ($pesan as $p)
                                    <tr style="cursor:pointer" onclick="location.href='{{ route('superadmin.website.messages.show', $p) }}'" class="{{ $p->status === 'baru' ? 'font-weight-bold' : '' }}">
                                        <td class="text-nowrap small">{{ $p->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
                                        <td>{{ $p->name }}<div class="small text-muted font-weight-normal">{{ $p->organization ?: ($p->email ?: $p->phone) }}</div></td>
                                        <td class="small">{{ $p->labelTopik() }}</td>
                                        <td class="small text-muted font-weight-normal">{{ \Illuminate\Support\Str::limit($p->message, 80) }}</td>
                                        <td><span class="badge badge-{{ \App\Models\Website\ContactMessage::WARNA[$p->status] ?? 'light' }}">{{ \App\Models\Website\ContactMessage::STATUS[$p->status] ?? $p->status }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-5">Belum ada pesan.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($pesan->hasPages())<div class="card-footer">{{ $pesan->links() }}</div>@endif
            </div>
        </div>
    </section>
</div>
@endsection
