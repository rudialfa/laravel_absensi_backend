{{-- C5: profil & logo perusahaan (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Profil Perusahaan')
@php
    $logo = ! empty($c['image_url']) ? asset($c['image_url']) : null;
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Data perusahaan</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('hr.settings.company.update') }}">
                        @csrf @method('PUT')
                        <div class="form-group"><label>Nama perusahaan</label><input name="name" class="form-control" maxlength="255" required value="{{ old('name', $c['name'] ?? '') }}"></div>
                        <div class="form-group"><label>Email perusahaan</label><input type="email" name="email" class="form-control" maxlength="255" required value="{{ old('email', $c['email'] ?? '') }}"></div>
                        <div class="form-group"><label>Alamat</label><textarea name="address" class="form-control" rows="2" maxlength="500" required>{{ old('address', $c['address'] ?? '') }}</textarea></div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label>Kota</label><input name="city" class="form-control" maxlength="100" value="{{ old('city', $c['city'] ?? '') }}"><small class="text-muted">Tampil di kop PDF.</small></div>
                            <div class="form-group col-md-6"><label>Zona waktu</label>
                                <select name="timezone" class="form-control">
                                    @foreach ($zona as $k => $v)<option value="{{ $k }}" @selected(old('timezone', $c['timezone'] ?? 'Asia/Jakarta') === $k)>{{ $v }}</option>@endforeach
                                </select></div>
                        </div>
                        <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Logo</h4></div>
                <div class="card-body text-center">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="Logo perusahaan" style="max-width:180px;max-height:140px;object-fit:contain" class="mb-3">
                    @else
                        <div class="text-muted mb-3"><i class="fas fa-image fa-3x"></i><div class="small mt-2">Belum ada logo</div></div>
                    @endif
                    <form method="POST" action="{{ route('hr.settings.company.logo') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="form-control-file mb-2" required>
                        <small class="d-block text-muted mb-2">JPG / PNG / WEBP, maks. 2 MB. Dipakai di kop PDF & aplikasi.</small>
                        <button class="btn btn-outline-primary btn-block"><i class="fas fa-upload"></i> Ganti logo</button>
                    </form>
                </div>
            </div>
            <div class="card"><div class="card-body small">
                <a href="{{ route('hr.settings.attendance') }}"><i class="fas fa-map-marker-alt"></i> Lokasi & jam absen</a><br>
                <a href="{{ route('hr.settings.notifications') }}"><i class="fas fa-bell"></i> Hari kerja & notifikasi</a>
            </div></div>
        </div>
    </div>
@endsection
