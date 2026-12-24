{{-- C6: profil & password akun (semua peran) --}}
@extends('layouts.tenant')
@section('title', 'Profil Saya')
@php
    $foto = $u->image_url ? (\Illuminate\Support\Str::startsWith($u->image_url, ['http://', 'https://']) ? $u->image_url : asset($u->image_url)) : asset('backend/asset/img/avatar/avatar-1.png');
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Data diri</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('akun.profile.update') }}" enctype="multipart/form-data">
                        @csrf @method('PUT')
                        <div class="d-flex align-items-center mb-3">
                            <img src="{{ $foto }}" alt="Foto profil" class="rounded-circle mr-3" width="72" height="72" style="object-fit:cover">
                            <div><input type="file" name="image" accept="image/png,image/jpeg" class="form-control-file"><small class="text-muted">JPG / PNG, maks. 2 MB</small></div>
                        </div>
                        <div class="form-group"><label>Nama</label><input name="name" class="form-control" maxlength="255" required value="{{ old('name', $u->name) }}"></div>
                        <div class="form-group"><label>Email (untuk login)</label><input type="email" name="email" class="form-control" maxlength="255" required value="{{ old('email', $u->email) }}"></div>
                        <div class="form-group"><label>Nomor HP</label><input name="phone" class="form-control" maxlength="20" value="{{ old('phone', $u->phone) }}"></div>
                        <div class="small text-muted mb-3">{{ $u->company?->name }} @if ($u->position)· {{ $u->position }}@endif @if ($u->department)· {{ $u->department }}@endif</div>
                        <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Ganti password</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('akun.password') }}">
                        @csrf
                        <div class="form-group"><label>Password lama</label><input type="password" name="current_password" class="form-control" required autocomplete="current-password"></div>
                        <div class="form-group"><label>Password baru</label><input type="password" name="new_password" class="form-control" minlength="6" required autocomplete="new-password"></div>
                        <div class="form-group"><label>Ulangi password baru</label><input type="password" name="new_password_confirmation" class="form-control" minlength="6" required autocomplete="new-password"></div>
                        <button class="btn btn-outline-primary btn-block"><i class="fas fa-key"></i> Ganti password</button>
                    </form>
                </div>
            </div>
            <div class="card"><div class="card-body small">
                <a href="{{ route('akun.notifications') }}"><i class="fas fa-bell"></i> Notifikasi</a><br>
                <a href="{{ route('akun.chat') }}"><i class="fas fa-comments"></i> Chat</a><br>
                <a href="{{ route('akun.help') }}"><i class="fas fa-life-ring"></i> Bantuan & tiket</a>
            </div></div>
        </div>
    </div>
@endsection
