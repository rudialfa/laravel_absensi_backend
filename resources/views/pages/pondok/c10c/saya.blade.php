{{-- C10c: absen masuk / pulang ustadz lewat web (selfie + GPS; aturan radius & jam dari API ustadz yang sama dengan aplikasi) --}}
@extends('layouts.tenant')
@section('title', 'Absen Saya')
@php
    $a = (array) ($status['attendance'] ?? []);
    $masuk = empty($status['is_checkin']);
    $selesai = ! empty($status['is_checkout']);
    $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–';
    $label = ['on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'absent' => 'Tidak hadir'];
@endphp
@section('main')
    <div class="row">
        <div class="col-lg-6">
            @if ($selesai)
                <div class="card"><div class="card-body text-center py-5">
                    <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                    <h5>Absen hari ini sudah lengkap</h5>
                    <p class="text-muted mb-0">Masuk {{ $jam($a['time_in'] ?? null) }} · Pulang {{ $jam($a['time_out'] ?? null) }}</p>
                </div></div>
            @else
                <div class="card">
                    <div class="card-header"><h4>{{ $masuk ? 'Absen masuk' : 'Absen pulang' }} · {{ now()->format('H:i') }}</h4></div>
                    <div class="card-body">
                        @if (! $masuk)<p class="small">Masuk tadi pukul <b>{{ $jam($a['time_in'] ?? null) }}</b>@if ((int) ($a['late_minutes'] ?? 0) > 0) (terlambat {{ (int) $a['late_minutes'] }} menit) @endif</p>@endif
                        <div class="position-relative mb-2" style="background:#000;border-radius:8px;overflow:hidden;aspect-ratio:3/4;max-height:60vh">
                            <video id="kamera" autoplay playsinline muted style="width:100%;height:100%;object-fit:cover;transform:scaleX(-1)"></video>
                            <img id="hasil" alt="Foto selfie" style="display:none;position:absolute;inset:0;width:100%;height:100%;object-fit:cover">
                        </div>
                        <div class="d-flex mb-3">
                            <button type="button" class="btn btn-outline-primary flex-fill mr-2" id="jepret"><i class="fas fa-camera"></i> Ambil foto</button>
                            <button type="button" class="btn btn-light" id="ulang" style="display:none"><i class="fas fa-redo"></i> Ulang</button>
                            <label class="btn btn-light mb-0 ml-2" title="Pilih / ambil foto dengan kamera HP"><i class="fas fa-image"></i><input type="file" accept="image/*" capture="user" hidden id="berkas"></label>
                        </div>
                        <form method="POST" action="{{ route('pondok.web.absen.self.store') }}" id="formAbsen">
                            @csrf
                            <input type="hidden" name="aksi" value="{{ $masuk ? 'masuk' : 'pulang' }}">
                            <input type="hidden" name="photo" id="foto">
                            <input type="hidden" name="latitude" id="lat"><input type="hidden" name="longitude" id="lng">
                            <div class="small mb-3" id="statusLokasi"><i class="fas fa-spinner fa-spin"></i> Membaca lokasi…</div>
                            <button class="btn btn-primary btn-lg btn-block" id="kirim" disabled><i class="fas fa-check"></i> {{ $masuk ? 'Absen masuk' : 'Absen pulang' }}</button>
                        </form>
                        <p class="small text-muted mt-3 mb-0">Lokasi harus di dalam radius pondok ({{ (int) round((float) $c->radius_km * 1000) }} m). Jam masuk {{ $jam($c->time_in) }}, pulang {{ $jam($c->time_out) }} — sama dengan aplikasi HP.</p>
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-6">
            <div class="card"><div class="card-header"><h4>{{ $ringkas['label'] ?? 'Bulan ini' }}</h4></div><div class="card-body"><div class="row text-center">
                @foreach (['hadir' => 'Hadir', 'on_time' => 'Tepat waktu', 'late' => 'Terlambat', 'total_late_minutes' => 'Menit telat'] as $k => $v)
                    <div class="col-3"><div class="h5 mb-0">{{ $ringkas[$k] ?? 0 }}</div><div class="small text-muted">{{ $v }}</div></div>
                @endforeach
            </div></div></div>
            <div class="card"><div class="card-header"><h4>Riwayat bulan ini</h4></div><div class="card-body p-0"><table class="table table-sm table-striped mb-0">
                @forelse ($riwayat as $r)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($r['date'])->timezone(config('app.timezone'))->format('d/m/Y') }}</td><td>{{ $jam($r['time_in'] ?? null) }} – {{ $jam($r['time_out'] ?? null) }}</td>
                        <td class="small">{{ $label[$r['status'] ?? ''] ?? ($r['status'] ?? '') }}@if ((int) ($r['late_minutes'] ?? 0) > 0) ({{ (int) $r['late_minutes'] }} mnt) @endif</td></tr>
                @empty
                    <tr><td class="text-center text-muted py-4">Belum ada absen bulan ini.</td></tr>
                @endforelse
            </table></div></div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var video = document.getElementById('kamera');
            if (!video) { return; }
            var hasil = document.getElementById('hasil'), foto = document.getElementById('foto'), kirim = document.getElementById('kirim');
            var lat = document.getElementById('lat'), lng = document.getElementById('lng'), st = document.getElementById('statusLokasi');
            var ulang = document.getElementById('ulang'), jepret = document.getElementById('jepret');
            var siap = function () { kirim.disabled = !(foto.value && lat.value && lng.value); };
            var simpan = function (sumber, w, h, cermin) {
                var maks = 720, s = Math.min(1, maks / Math.max(w, h));
                var c = document.createElement('canvas'); c.width = Math.round(w * s); c.height = Math.round(h * s);
                var x = c.getContext('2d');
                if (cermin) { x.translate(c.width, 0); x.scale(-1, 1); }
                x.drawImage(sumber, 0, 0, c.width, c.height);
                foto.value = c.toDataURL('image/jpeg', 0.8);
                hasil.src = foto.value; hasil.style.display = 'block'; ulang.style.display = ''; jepret.style.display = 'none';
                siap();
            };
            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                navigator.mediaDevices.getUserMedia({video: {facingMode: 'user'}, audio: false})
                    .then(function (s) { video.srcObject = s; })
                    .catch(function () { jepret.disabled = true; jepret.innerHTML = 'Kamera tidak bisa dibuka — pakai tombol gambar'; });
            } else { jepret.disabled = true; }
            jepret.addEventListener('click', function () { if (video.videoWidth) { simpan(video, video.videoWidth, video.videoHeight, true); } });
            ulang.addEventListener('click', function () { foto.value = ''; hasil.style.display = 'none'; ulang.style.display = 'none'; jepret.style.display = ''; siap(); });
            document.getElementById('berkas').addEventListener('change', function (e) {
                var f = e.target.files && e.target.files[0]; if (!f) { return; }
                var img = new Image(); img.onload = function () { simpan(img, img.naturalWidth, img.naturalHeight, false); URL.revokeObjectURL(img.src); };
                img.src = URL.createObjectURL(f);
            });
            if (!navigator.geolocation) { st.innerHTML = '<span class="text-danger">Browser tidak mendukung lokasi.</span>'; return; }
            navigator.geolocation.watchPosition(function (p) {
                lat.value = p.coords.latitude.toFixed(7); lng.value = p.coords.longitude.toFixed(7);
                st.innerHTML = '<span class="text-success"><i class="fas fa-map-marker-alt"></i> Lokasi terbaca (akurasi ± ' + Math.round(p.coords.accuracy) + ' m)</span>';
                siap();
            }, function () {
                st.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle"></i> Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser lalu muat ulang halaman.</span>';
            }, {enableHighAccuracy: true, timeout: 20000, maximumAge: 10000});
            document.getElementById('formAbsen').addEventListener('submit', function () { kirim.disabled = true; kirim.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan…'; });
        })();
    </script>
@endpush
