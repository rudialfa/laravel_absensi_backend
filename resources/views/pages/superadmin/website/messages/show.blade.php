@extends('layouts.app')

@section('title', 'Pesan dari ' . $p->name)

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Pesan dari {{ $p->name }}</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.messages.index') }}">Pesan Masuk</a></div>
                <div class="breadcrumb-item">#{{ $p->id }}</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')

            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h4>{{ $p->labelTopik() }}</h4>
                            <div class="card-header-action"><span class="badge badge-{{ \App\Models\Website\ContactMessage::WARNA[$p->status] ?? 'light' }}">{{ \App\Models\Website\ContactMessage::STATUS[$p->status] ?? $p->status }}</span></div>
                        </div>
                        <div class="card-body">
                            <div style="white-space:pre-line;line-height:1.7;font-size:15px">{{ $p->message }}</div>
                            <hr>
                            <div class="d-flex flex-wrap" style="gap:8px">
                                @if ($p->nomorWa())
                                    <a class="btn btn-success" target="_blank" rel="noopener"
                                        href="https://wa.me/{{ $p->nomorWa() }}?text={{ rawurlencode('Halo ' . $p->name . ', terima kasih sudah menghubungi ' . \App\Support\Brand::name() . '. ') }}"><i class="fab fa-whatsapp"></i> Balas lewat WhatsApp</a>
                                @endif
                                @if ($p->email)
                                    <a class="btn btn-primary" href="mailto:{{ $p->email }}?subject={{ rawurlencode('Re: pesan Anda ke ' . \App\Support\Brand::name()) }}"><i class="fas fa-envelope"></i> Balas lewat email</a>
                                @endif
                            </div>
                            <small class="text-muted d-block mt-2">Setelah membalas, ubah status menjadi "Sudah dibalas" supaya tim lain tahu.</small>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h4>Pengirim</h4></div>
                        <div class="card-body">
                            <table class="table table-sm table-borderless mb-0 small">
                                <tr><td class="text-muted">Nama</td><td><b>{{ $p->name }}</b></td></tr>
                                <tr><td class="text-muted">Lembaga</td><td>{{ $p->organization ?: '-' }}</td></tr>
                                <tr><td class="text-muted">Email</td><td>{{ $p->email ?: '-' }}</td></tr>
                                <tr><td class="text-muted">WhatsApp</td><td>{{ $p->phone ?: '-' }}</td></tr>
                                <tr><td class="text-muted">Dikirim</td><td>{{ $p->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td></tr>
                                <tr><td class="text-muted">Email admin</td><td>{{ $p->email_sent ? 'terkirim' : 'tidak terkirim' }}</td></tr>
                                @if ($p->handled_at)
                                    <tr><td class="text-muted">Ditangani</td><td>{{ $p->handler->name ?? '-' }}, {{ $p->handled_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td></tr>
                                @endif
                            </table>
                        </div>
                    </div>
                    <div class="card">
                        <div class="card-header"><h4>Tindak lanjut</h4></div>
                        <form method="POST" action="{{ route('superadmin.website.messages.update', $p) }}">
                            @csrf @method('PUT')
                            <div class="card-body">
                                <div class="form-group">
                                    <label>Status</label>
                                    <select name="status" class="form-control">
                                        @foreach (\App\Models\Website\ContactMessage::STATUS as $k => $l)
                                            <option value="{{ $k }}" @selected($p->status === $k)>{{ $l }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group mb-0">
                                    <label>Catatan internal</label>
                                    <textarea name="admin_note" class="form-control" style="height:auto" rows="3" maxlength="2000" placeholder="mis. sudah ditelepon, minta demo Senin">{{ old('admin_note', $p->admin_note) }}</textarea>
                                </div>
                            </div>
                            <div class="card-footer"><button class="btn btn-primary btn-block">Simpan</button></div>
                        </form>
                    </div>
                    <form method="POST" action="{{ route('superadmin.website.messages.destroy', $p) }}" onsubmit="return confirm('Hapus pesan ini permanen?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-link text-danger"><i class="fas fa-trash"></i> Hapus pesan</button>
                    </form>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
