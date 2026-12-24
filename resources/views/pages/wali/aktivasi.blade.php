{{-- C11: aktivasi akun wali murid (nomor HP + kode dari sekolah), sama dengan aplikasi HP --}}
@extends('layouts.auth')
@section('title', 'Aktivasi Akun Wali')
@section('main')
    <div class="card card-primary">
        <div class="card-header"><h4>Aktivasi Akun Wali</h4></div>
        <div class="card-body">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <p class="text-muted small">Masukkan nomor HP yang didaftarkan di sekolah dan kode aktivasi 8 huruf dari sekolah (berlaku 7 hari).
                Kalau nomor ini sudah punya akun wali (anak lain di sekolah lain), isi dengan <b>password akun yang sudah ada</b>.</p>
            <form method="POST" action="{{ route('wali.web.activate') }}">
                @csrf
                <div class="form-group">
                    <label for="phone">Nomor HP</label>
                    <input id="phone" type="tel" inputmode="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}" placeholder="0812xxxxxxxx" required>
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="code">Kode aktivasi</label>
                    <input id="code" type="text" name="code" class="form-control text-uppercase @error('code') is-invalid @enderror" value="{{ old('code') }}" maxlength="20" autocomplete="off" required>
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="password">Password <small class="text-muted">(minimal 8 karakter)</small></label>
                    <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="password_confirmation">Ulangi password <small class="text-muted">(untuk akun baru)</small></label>
                    <input id="password_confirmation" type="password" name="password_confirmation" class="form-control">
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Aktifkan &amp; masuk</button>
            </form>
        </div>
    </div>
    <div class="text-muted mt-4 text-center small">Sudah punya akun? <a href="{{ route('wali.web.login.form') }}">Masuk dengan nomor HP</a></div>
@endsection
