{{-- C10c: ustadz menandai absen santri lewat web (foto santri + lokasi ustadz + alasan; tanpa cocok wajah) --}}
@extends('layouts.tenant')
@section('title', 'Tandai Absen Santri')
@php $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '–'; @endphp
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Tandai absen · {{ now()->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('pondok.web.mark.store') }}" enctype="multipart/form-data" id="formTandai">
                        @csrf
                        <div class="form-group"><label>Santri</label>
                            <select name="santri_id" class="form-control" required>
                                <option value="">Pilih santri…</option>
                                @foreach ($santri as $s)<option value="{{ $s->id }}" @selected((int) old('santri_id', $pilih) === (int) $s->id)>{{ $s->name }}{{ $s->department ? ' · ' . $s->department : '' }}</option>@endforeach
                            </select></div>
                        <div class="form-group">
                            <label class="mr-3"><input type="radio" name="aksi" value="masuk" @checked(old('aksi', $aksi) === 'masuk')> Absen masuk</label>
                            <label><input type="radio" name="aksi" value="pulang" @checked(old('aksi', $aksi) === 'pulang')> Absen pulang</label>
                        </div>
                        <div class="form-group"><label>Foto santri <small class="text-muted">(wajib, maks 5 MB)</small></label><input type="file" name="foto" accept="image/*" capture="environment" class="form-control-file" required></div>
                        <div class="form-group"><label>Alasan</label><input name="alasan" class="form-control" minlength="5" maxlength="300" value="{{ old('alasan') }}" placeholder="mis. HP santri tertinggal di rumah" required></div>
                        <input type="hidden" name="latitude" id="lat"><input type="hidden" name="longitude" id="lng">
                        <div class="small mb-3" id="statusLokasi"><i class="fas fa-spinner fa-spin"></i> Membaca lokasi Anda…</div>
                        <button class="btn btn-primary btn-block" id="kirim" disabled><i class="fas fa-check"></i> Simpan absen</button>
                    </form>
                    <p class="small text-muted mt-3 mb-0">Wajah santri tidak dicocokkan di web, jadi absen ini tercatat <b>"ditandai ustadz lewat web (tanpa cocok wajah)"</b> beserta foto & alasan. Anda harus berada di dalam radius pondok ({{ $radiusM }} m).</p>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card"><div class="card-header"><h4>Santri hari ini</h4></div><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Masuk</th><th>Pulang</th><th></th></tr></thead>
                    @forelse ($santri as $s)
                        @php $x = $absen->get($s->id); @endphp
                        <tr>
                            <td>{{ $s->name }}<div class="small text-muted">{{ trim($s->department . ($s->position ? ' · ' . $s->position : '')) }}</div></td>
                            <td>{{ $jam($x?->time_in) }}@if ($x && $x->late_minutes) <span class="small text-warning">+{{ $x->late_minutes }}m</span> @endif</td>
                            <td>{{ $jam($x?->time_out) }}</td>
                            <td class="text-right">
                                @if (! $x?->time_in)<a href="{{ route('pondok.web.mark', ['santri' => $s->id, 'aksi' => 'masuk']) }}" class="btn btn-sm btn-outline-primary">Masuk</a>
                                @elseif (! $x->time_out)<a href="{{ route('pondok.web.mark', ['santri' => $s->id, 'aksi' => 'pulang']) }}" class="btn btn-sm btn-outline-secondary">Pulang</a>
                                @else<span class="small text-success"><i class="fas fa-check"></i></span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada santri.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var lat = document.getElementById('lat'), lng = document.getElementById('lng'), st = document.getElementById('statusLokasi'), kirim = document.getElementById('kirim');
            if (!navigator.geolocation) { st.innerHTML = '<span class="text-danger">Browser tidak mendukung lokasi.</span>'; return; }
            navigator.geolocation.watchPosition(function (p) {
                lat.value = p.coords.latitude.toFixed(7); lng.value = p.coords.longitude.toFixed(7);
                st.innerHTML = '<span class="text-success"><i class="fas fa-map-marker-alt"></i> Lokasi terbaca (akurasi ± ' + Math.round(p.coords.accuracy) + ' m)</span>';
                kirim.disabled = false;
            }, function () {
                st.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle"></i> Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser lalu muat ulang halaman.</span>';
            }, {enableHighAccuracy: true, timeout: 20000, maximumAge: 10000});
            document.getElementById('formTandai').addEventListener('submit', function () { kirim.disabled = true; kirim.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyimpan…'; });
        })();
    </script>
@endpush
