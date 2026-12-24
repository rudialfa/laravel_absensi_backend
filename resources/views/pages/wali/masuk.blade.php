{{-- C11: masuk wali murid (nomor HP + password, sama dengan aplikasi HP) --}}
@extends('layouts.auth')
@section('title', 'Masuk Wali Murid')
@section('main')
    <div class="card card-primary">
        <div class="card-header"><h4>Masuk Wali Murid</h4></div>
        <div class="card-body">
            @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <form method="POST" action="{{ route('wali.web.login') }}">
                @csrf
                <div class="form-group">
                    <label for="phone">Nomor HP</label>
                    <input id="phone" type="tel" inputmode="tel" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}" placeholder="0812xxxxxxxx" required autofocus>
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <div class="custom-checkbox custom-control">
                        <input type="checkbox" name="remember" value="1" class="custom-control-input" id="remember">
                        <label class="custom-control-label" for="remember">Ingat saya di perangkat ini</label>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block">Masuk</button>
            </form>
            <hr>
            <p class="text-muted small mb-1">Baru pertama kali? Minta <b>kode aktivasi</b> ke sekolah, lalu:</p>
            <a href="{{ route('wali.web.activate.form') }}" class="btn btn-outline-primary btn-block">Aktivasi akun wali</a>
        </div>
    </div>
    <div class="text-muted mt-4 text-center small">Admin, guru, HR, ustadz, karyawan, atau santri? <a href="{{ route('login.form') }}">Masuk dengan email</a></div>
@endsection
