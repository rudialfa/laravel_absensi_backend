@extends('layouts.tenant')
@section('title', $u ? 'Ubah Karyawan' : 'Tambah Karyawan')
@section('header-action')
    <a href="{{ $u ? route('hr.employees.show', $u->id) : route('hr.employees.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    <div class="card" style="max-width:720px">
        <form method="POST" action="{{ $u ? route('hr.employees.update', $u->id) : route('hr.employees.store') }}">
            @csrf
            @if ($u) @method('PUT') @endif
            <div class="card-body">
                <div class="form-group">
                    <label>Nama lengkap <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $u?->name) }}" required maxlength="120">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Email (untuk masuk aplikasi) <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $u?->email) }}" required maxlength="180">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-6">
                        <label>No. HP</label>
                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $u?->phone) }}" maxlength="30">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Jabatan</label>
                        <input type="text" name="position" class="form-control" value="{{ old('position', $u?->position) }}" maxlength="120">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Departemen</label>
                        <input type="text" name="department" class="form-control" value="{{ old('department', $u?->department) }}" maxlength="120">
                    </div>
                </div>
                <div class="form-group">
                    <label>{{ $u ? 'Password baru (kosongkan bila tidak diganti)' : 'Password awal' }} @unless ($u)<span class="text-danger">*</span>@endunless</label>
                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" minlength="6" autocomplete="new-password" @unless ($u) required @endunless>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <small class="text-muted">Minimal 6 karakter. Sampaikan langsung ke karyawan; karyawan bisa menggantinya di aplikasi.</small>
                </div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
@endsection
