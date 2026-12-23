@extends('layouts.tenant')
@section('title', $u ? 'Ubah ' . $u->name : 'Tambah Santri')
@section('header-action')
    <a href="{{ $u ? route('pondok.web.santri.show', $u->id) : route('pondok.web.santri.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    <form method="POST" action="{{ $u ? route('pondok.web.santri.update', $u->id) : route('pondok.web.santri.store') }}" style="max-width:720px">
        @csrf @if ($u) @method('PUT') @endif
        <div class="card">
            <div class="card-body">
                <div class="form-group"><label>Nama <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="120" required value="{{ old('name', $u?->name) }}">
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-group"><label>Email (untuk masuk aplikasi) <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" maxlength="180" required value="{{ old('email', $u?->email) }}">
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-group"><label>No. HP</label><input type="text" name="phone" class="form-control" maxlength="30" value="{{ old('phone', $u?->phone) }}"></div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Kelas / angkatan</label>
                        <input type="text" name="department" class="form-control" maxlength="120" list="daftar-kelas" value="{{ old('department', $u?->department) }}">
                        <datalist id="daftar-kelas">@foreach ($kelas as $k)<option value="{{ $k }}">@endforeach</datalist></div>
                    <div class="form-group col-md-6"><label>Kamar</label>
                        <input type="text" name="position" class="form-control" maxlength="120" list="daftar-kamar" value="{{ old('position', $u?->position) }}">
                        <datalist id="daftar-kamar">@foreach ($kamar as $k)<option value="{{ $k }}">@endforeach</datalist></div>
                </div>
                @unless ($u)<small class="text-muted">Password awal dibuat otomatis dan ditampilkan sekali setelah disimpan.</small>@endunless
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
        </div>
    </form>
@endsection
