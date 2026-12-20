@extends('layouts.tenant')
@section('title', 'Wali: ' . $g->name)
@section('header-action')
    <a href="{{ route('school.web.guardians.index') }}" class="btn btn-outline-secondary">&laquo; Daftar wali</a>
@endsection
@section('main')
    @if ($kode)
        <div class="alert alert-warning">
            <div class="font-weight-bold mb-1">Kode aktivasi aplikasi wali (hanya tampil sekali)</div>
            <div style="font-size:1.8rem;letter-spacing:.25rem;font-family:monospace">{{ $kode['code'] }}</div>
            <div class="small">Berikan ke wali dengan no. HP {{ $kode['phone'] }}. Wali membuka aplikasi, memasukkan no. HP + kode ini.
                Berlaku {{ $kode['valid_days'] }} hari. Kode sebelumnya otomatis tidak berlaku.</div>
        </div>
    @endif
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Data wali</h4></div>
                @if ($ubah)
                    <form method="POST" action="{{ route('school.web.guardians.update', $g->id) }}">
                        @csrf @method('PUT')
                        <div class="card-body">
                            <div class="form-group">
                                <label>Nama</label>
                                <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="150" required value="{{ old('name', $g->name) }}">
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label>No. HP</label>
                                    <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" maxlength="20" required value="{{ old('phone', $g->phone) }}">
                                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($g->user_id)<small class="text-muted">Wali sudah memakai aplikasi; login aplikasi tetap memakai nomor lamanya.</small>@endif
                                </div>
                                <div class="form-group col-md-6">
                                    <label>Email</label>
                                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" maxlength="255" value="{{ old('email', $g->email) }}">
                                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Pekerjaan</label>
                                <input type="text" name="occupation" class="form-control" maxlength="100" value="{{ old('occupation', $g->occupation) }}">
                            </div>
                            <div class="form-group mb-0">
                                <label>Alamat</label>
                                <input type="text" name="address" class="form-control" maxlength="255" value="{{ old('address', $g->address) }}">
                            </div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
                    </form>
                @else
                    <div class="card-body">
                        <table class="table table-sm mb-0">
                            <tr><th style="width:35%">No. HP</th><td>{{ $g->phone }}</td></tr>
                            <tr><th>Email</th><td>{{ $g->email ?: '–' }}</td></tr>
                            <tr><th>Pekerjaan</th><td>{{ $g->occupation ?: '–' }}</td></tr>
                            <tr><th>Alamat</th><td>{{ $g->address ?: '–' }}</td></tr>
                        </table>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Aplikasi wali</h4></div>
                <div class="card-body">
                    @if ($g->user_id)
                        <p class="mb-0"><span class="badge badge-success">Sudah aktif</span> sejak {{ $g->activated_at?->format('d/m/Y H:i') }}.
                            Wali menerima notifikasi absen anak lewat aplikasi.</p>
                    @else
                        <p class="mb-2">
                            @if ($g->activation_code_expires_at?->isFuture())
                                <span class="badge badge-warning">Kode sudah dibuat</span> berlaku sampai {{ $g->activation_code_expires_at->format('d/m/Y H:i') }}, belum dipakai.
                            @else
                                <span class="badge badge-light">Belum memakai aplikasi</span>
                            @endif
                        </p>
                        @if ($ubah)
                            <form method="POST" action="{{ route('school.web.guardians.code', $g->id) }}" @if ($g->activation_code_expires_at?->isFuture()) onsubmit="return confirm('Kode lama tidak berlaku lagi. Buat kode baru?')" @endif>
                                @csrf
                                <button class="btn btn-warning"><i class="fas fa-key"></i> {{ $g->activation_code_expires_at?->isFuture() ? 'Buat kode baru' : 'Buat kode aktivasi' }}</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Anak</h4></div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Nama</th><th>Kelas</th><th>Hubungan</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($anak as $s)
                            @php $p = $pivot[$s->id] ?? null; @endphp
                            <tr>
                                <td><a href="{{ route('school.web.students.show', $s->id) }}">{{ $s->name }}</a> <span class="small text-muted">{{ $s->nis }}</span></td>
                                <td>{{ $s->currentClass?->name ?? ($s->status !== 'aktif' ? ucfirst($s->status) : '–') }}</td>
                                <td>{{ $p ? ucfirst($p->relationship) : '' }}</td>
                                <td>@if ($p?->is_primary)<span class="badge badge-primary">utama</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Tidak terhubung ke siswa mana pun.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
