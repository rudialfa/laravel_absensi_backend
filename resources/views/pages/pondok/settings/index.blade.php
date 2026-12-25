@extends('layouts.tenant')
@section('title', 'Pengaturan Pondok')
@section('main')
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Profil pondok</h4></div>
                <form method="POST" action="{{ route('pondok.web.settings.update') }}">@csrf @method('PUT')
                    <div class="card-body">
                        <div class="form-group"><label>Nama</label><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required value="{{ old('name', $c->name) }}"></div>
                        <div class="form-group"><label>Email</label><input type="email" name="email" class="form-control @error('email') is-invalid @enderror" maxlength="255" required value="{{ old('email', $c->email) }}">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="form-group"><label>Alamat</label><input type="text" name="address" class="form-control" maxlength="500" required value="{{ old('address', $c->address) }}"></div>
                        <div class="form-row">
                            <div class="form-group col-md-6"><label>Kota (untuk jadwal sholat)</label><input type="text" name="city" class="form-control" maxlength="100" value="{{ old('city', $c->city) }}"></div>
                            <div class="form-group col-md-6"><label>Zona waktu</label><select name="timezone" class="form-control">
                                @foreach ($zona as $z)<option value="{{ $z }}" @selected(old('timezone', $c->timezone ?: 'Asia/Jakarta') === $z)>{{ $z }}</option>@endforeach</select></div>
                        </div>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary">Simpan profil</button></div>
                </form>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Lokasi & jam absen</h4></div>
                <form method="POST" action="{{ route('pondok.web.settings.attendance') }}">@csrf @method('PUT')
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label>Latitude</label><input type="text" name="latitude" class="form-control @error('latitude') is-invalid @enderror" required value="{{ old('latitude', $c->latitude) }}"></div>
                            <div class="form-group col-md-6"><label>Longitude</label><input type="text" name="longitude" class="form-control @error('longitude') is-invalid @enderror" required value="{{ old('longitude', $c->longitude) }}"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-4"><label>Radius (km)</label><input type="number" name="radius_km" class="form-control @error('radius_km') is-invalid @enderror" step="0.01" min="0.01" max="50" required value="{{ old('radius_km', $c->radius_km) }}">
                                @error('radius_km')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="form-group col-md-4"><label>Jam masuk</label><input type="time" name="time_in" class="form-control" value="{{ old('time_in', substr((string) $c->time_in, 0, 5)) }}"></div>
                            <div class="form-group col-md-4"><label>Jam pulang</label><input type="time" name="time_out" class="form-control" value="{{ old('time_out', substr((string) $c->time_out, 0, 5)) }}"></div>
                        </div>
                        <small class="text-muted">Dipakai saat santri & ustadz absen di aplikasi HP (harus di dalam radius; lewat jam masuk = terlambat).</small>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary">Simpan lokasi & jam</button></div>
                </form>
            </div>
            <div class="card">
                <div class="card-header"><h4>Hari kerja</h4></div>
                <form method="POST" action="{{ route('pondok.web.settings.workdays') }}">@csrf @method('PUT')
                    <div class="card-body">
                        @foreach (\App\Support\CompanySettings::DAY_LABELS as $n => $lbl)
                            <div class="custom-control custom-checkbox custom-control-inline">
                                <input type="checkbox" class="custom-control-input" id="h{{ $n }}" name="hari[]" value="{{ $n }}" @checked(in_array($n, $hari, true))>
                                <label class="custom-control-label" for="h{{ $n }}">{{ $lbl }}</label></div>
                        @endforeach
                        <small class="text-muted d-block mt-2">Hari di luar hari kerja tampil "Libur" di absensi santri dan tidak dihitung tidak hadir.</small>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary">Simpan hari kerja</button></div>
                </form>
            </div>
            @include('pages.c16.jam-per-hari', ['aksi' => route('pondok.web.settings.workhours'), 'c' => $c])
        </div>
    </div>
@endsection
