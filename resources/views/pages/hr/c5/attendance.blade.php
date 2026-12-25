{{-- C5: lokasi kantor, radius & jam absen (web HR) --}}
@extends('layouts.tenant')
@section('title', 'Lokasi & Jam Absen')
@php
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '';
@endphp
@push('style')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    <style>#peta{height:320px;border-radius:6px;border:1px solid #dfe3e8}</style>
@endpush
@section('main')
    <div class="card">
        <div class="card-header"><h4>Titik kantor & radius absen</h4></div>
        <div class="card-body">
            <form method="POST" action="{{ route('hr.settings.attendance.update') }}">
                @csrf @method('PUT')
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="text-muted small">Ketuk / klik peta untuk memindah titik kantor. Karyawan hanya bisa absen di dalam lingkaran.</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="lokasiSaya"><i class="fas fa-location-arrow"></i> Pakai lokasi saya</button>
                </div>
                <div id="peta" class="mb-3"></div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Lintang (latitude)</label><input name="latitude" id="lat" class="form-control" required value="{{ old('latitude', $s['latitude'] ?? '') }}"></div>
                    <div class="form-group col-md-4"><label>Bujur (longitude)</label><input name="longitude" id="lng" class="form-control" required value="{{ old('longitude', $s['longitude'] ?? '') }}"></div>
                    <div class="form-group col-md-4"><label>Radius</label>
                        <div class="input-group"><input name="radius_km" id="radius" class="form-control" required value="{{ old('radius_km', $s['radius_km'] ?? '0.1') }}"><div class="input-group-append"><span class="input-group-text">km</span></div></div>
                        <small class="text-muted">0,1 km = 100 meter (maks. 50 km)</small></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Jam masuk (bawaan)</label><input type="time" name="time_in" class="form-control" required value="{{ old('time_in', $jam($s['time_in'] ?? '')) }}"></div>
                    <div class="form-group col-md-4"><label>Jam pulang (bawaan)</label><input type="time" name="time_out" class="form-control" required value="{{ old('time_out', $jam($s['time_out'] ?? '')) }}"></div>
                    <div class="form-group col-md-4 d-flex align-items-end"><small class="text-muted">Karyawan yang punya shift memakai jam shift-nya (<a href="{{ route('hr.shifts.index') }}">Shift & Grup</a>).</small></div>
                </div>
                <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </form>
        </div>
    </div>
    @include('pages.c16.jam-per-hari', ['aksi' => route('hr.settings.workhours.update'), 'c' => auth()->user()->company])
@endsection
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
        (function () {
            if (typeof L === 'undefined') { return; }
            var lat = document.getElementById('lat'), lng = document.getElementById('lng'), rad = document.getElementById('radius');
            var ada = lat.value && lng.value;
            var awal = ada ? [parseFloat(lat.value), parseFloat(lng.value)] : [-2.5, 118];
            var peta = L.map('peta').setView(awal, ada ? 16 : 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; OpenStreetMap'}).addTo(peta);
            var titik = null, lingkar = null;
            function pasang(a, b, geser) {
                lat.value = a.toFixed(7); lng.value = b.toFixed(7);
                var m = (parseFloat(String(rad.value).replace(',', '.')) || 0.1) * 1000;
                if (titik) { titik.setLatLng([a, b]); } else { titik = L.marker([a, b]).addTo(peta); }
                if (lingkar) { lingkar.setLatLng([a, b]).setRadius(m); } else { lingkar = L.circle([a, b], {radius: m}).addTo(peta); }
                if (geser) { peta.setView([a, b], 17); }
            }
            if (ada) { pasang(awal[0], awal[1], false); }
            peta.on('click', function (e) { pasang(e.latlng.lat, e.latlng.lng, false); });
            rad.addEventListener('change', function () { if (lat.value && lng.value) { pasang(parseFloat(lat.value), parseFloat(lng.value), false); } });
            document.getElementById('lokasiSaya').addEventListener('click', function () {
                if (!navigator.geolocation) { alert('Browser tidak mendukung lokasi.'); return; }
                navigator.geolocation.getCurrentPosition(function (p) { pasang(p.coords.latitude, p.coords.longitude, true); },
                    function () { alert('Lokasi tidak bisa dibaca. Izinkan akses lokasi atau klik peta.'); }, {enableHighAccuracy: true, timeout: 15000});
            });
        })();
    </script>
@endpush
