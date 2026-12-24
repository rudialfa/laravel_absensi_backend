{{-- C4: daftar lembaga baru lewat web (sama dengan daftar di aplikasi HP) --}}
@extends('layouts.auth')
@section('title', 'Daftar Lembaga')
@push('style')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    <style>#peta{height:230px;border-radius:6px;border:1px solid #dfe3e8} .jenis-pilih label{cursor:pointer} .situs{position:absolute;left:-9999px}</style>
@endpush
@section('main')
    <div class="card card-primary my-4">
        <div class="card-header"><h4>Daftarkan Lembaga Anda</h4></div>
        <div class="card-body">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0 pl-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
            <form method="POST" action="{{ route('daftar.store') }}" id="formDaftar">
                @csrf
                <input type="text" name="situs_web" class="situs" tabindex="-1" autocomplete="off">
                <div class="form-group jenis-pilih">
                    <label class="d-block">Jenis lembaga</label>
                    @foreach ($jenis as $k => $v)
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" id="jenis_{{ $k }}" name="type" value="{{ $k }}" class="custom-control-input" @checked(old('type', $pilih) === $k)>
                            <label class="custom-control-label" for="jenis_{{ $k }}">{{ $v }}</label>
                        </div>
                    @endforeach
                </div>
                <div class="form-group" id="kotakAsrama" style="display:none">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="is_boarding" name="is_boarding" value="1" @checked(old('is_boarding'))>
                        <label class="custom-control-label" for="is_boarding">Sekolah berasrama (boarding / pondok)</label>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Nama lembaga</label><input name="org_name" class="form-control" value="{{ old('org_name') }}" maxlength="150" required></div>
                    <div class="form-group col-md-6"><label>Email lembaga</label><input type="email" name="org_email" class="form-control" value="{{ old('org_email') }}" maxlength="150" required></div>
                </div>
                <div class="form-group"><label>Alamat</label><input name="address" class="form-control" value="{{ old('address') }}" maxlength="255" required></div>
                <div class="form-group">
                    <label class="d-flex justify-content-between align-items-center">Lokasi absen (ketuk peta)
                        <button type="button" class="btn btn-sm btn-outline-primary" id="lokasiSaya"><i class="fas fa-location-arrow"></i> Pakai lokasi saya</button></label>
                    <div id="peta"></div>
                    <div class="form-row mt-2">
                        <div class="col-4"><input name="latitude" id="lat" class="form-control form-control-sm" placeholder="Lintang" value="{{ old('latitude') }}" required></div>
                        <div class="col-4"><input name="longitude" id="lng" class="form-control form-control-sm" placeholder="Bujur" value="{{ old('longitude') }}" required></div>
                        <div class="col-4"><div class="input-group input-group-sm"><input name="radius_km" id="radius" class="form-control" value="{{ old('radius_km', '0.1') }}" required><div class="input-group-append"><span class="input-group-text">km</span></div></div></div>
                    </div>
                    <small class="text-muted">Radius = jarak maksimal dari titik ini untuk absen (0,1 km = 100 meter). Bisa diubah nanti di pengaturan.</small>
                </div>
                <div class="form-row">
                    <div class="form-group col-6"><label>Jam masuk</label><input type="time" name="time_in" class="form-control" value="{{ old('time_in', '08:00') }}" required></div>
                    <div class="form-group col-6"><label>Jam pulang</label><input type="time" name="time_out" class="form-control" value="{{ old('time_out', '16:00') }}" required></div>
                </div>
                <hr>
                <h6 class="mb-3" id="judulAdmin">Akun pengelola</h6>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Nama Anda</label><input name="admin_name" class="form-control" value="{{ old('admin_name') }}" maxlength="100" required></div>
                    <div class="form-group col-md-6"><label>Email untuk login</label><input type="email" name="admin_email" class="form-control" value="{{ old('admin_email') }}" maxlength="150" required></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Password</label><input type="password" name="password" class="form-control" minlength="8" required></div>
                    <div class="form-group col-md-6"><label>Ulangi password</label><input type="password" name="password_confirmation" class="form-control" minlength="8" required></div>
                </div>
                <div class="form-group">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="setuju" name="setuju" value="1" @checked(old('setuju'))>
                        <label class="custom-control-label" for="setuju">Saya menyetujui
                            @if (\Illuminate\Support\Facades\Route::has('web.policy'))<a href="{{ route('web.policy', 'syarat') }}" target="_blank">syarat</a> &amp; <a href="{{ route('web.policy', 'privasi') }}" target="_blank">kebijakan privasi</a>@else syarat &amp; kebijakan privasi @endif</label>
                    </div>
                </div>
                <button class="btn btn-primary btn-lg btn-block">Daftar &amp; lanjut pilih paket</button>
                <p class="text-center text-muted mt-3 mb-0">Sudah punya akun? <a href="{{ route('login.form') }}">Masuk</a></p>
            </form>
        </div>
    </div>
@endsection
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        (function () {
            var lat = document.getElementById('lat'), lng = document.getElementById('lng'), rad = document.getElementById('radius');
            var peran = {company: 'Akun HR (pengelola perusahaan)', school: 'Akun admin sekolah', pesantren: 'Akun ustadz pengelola'};
            function jenis() {
                var v = (document.querySelector('input[name=type]:checked') || {}).value || 'company';
                document.getElementById('kotakAsrama').style.display = v === 'school' ? '' : 'none';
                document.getElementById('judulAdmin').textContent = peran[v] || 'Akun pengelola';
            }
            document.querySelectorAll('input[name=type]').forEach(function (r) { r.addEventListener('change', jenis); });
            jenis();
            if (typeof L === 'undefined') { return; }
            var awal = (lat.value && lng.value) ? [parseFloat(lat.value), parseFloat(lng.value)] : [-2.5, 118];
            var peta = L.map('peta').setView(awal, (lat.value && lng.value) ? 16 : 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(peta);
            var titik = null, lingkar = null;
            function pasang(a, b, geser) {
                lat.value = a.toFixed(7); lng.value = b.toFixed(7);
                if (titik) { titik.setLatLng([a, b]); } else { titik = L.marker([a, b]).addTo(peta); }
                var m = (parseFloat(String(rad.value).replace(',', '.')) || 0.1) * 1000;
                if (lingkar) { lingkar.setLatLng([a, b]).setRadius(m); } else { lingkar = L.circle([a, b], {radius: m}).addTo(peta); }
                if (geser) { peta.setView([a, b], 17); }
            }
            if (lat.value && lng.value) { pasang(awal[0], awal[1], false); }
            peta.on('click', function (e) { pasang(e.latlng.lat, e.latlng.lng, false); });
            rad.addEventListener('change', function () { if (lat.value && lng.value) { pasang(parseFloat(lat.value), parseFloat(lng.value), false); } });
            document.getElementById('lokasiSaya').addEventListener('click', function () {
                if (!navigator.geolocation) { alert('Browser tidak mendukung lokasi. Ketuk peta saja.'); return; }
                navigator.geolocation.getCurrentPosition(function (p) { pasang(p.coords.latitude, p.coords.longitude, true); },
                    function () { alert('Lokasi tidak bisa dibaca. Izinkan akses lokasi atau ketuk peta.'); }, {enableHighAccuracy: true, timeout: 15000});
            });
        })();
    </script>
@endpush
