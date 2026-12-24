{{-- C5: tandai absen manual oleh HR (foto karyawan + lokasi HR di dalam radius) --}}
@extends('layouts.tenant')
@section('title', 'Tandai Absen Manual')
@section('main')
    <div class="alert alert-light small">
        <i class="fas fa-info-circle"></i> Untuk karyawan yang tidak bisa absen sendiri (HP rusak, lupa bawa HP, dll). Anda harus berada di kantor
        (dalam radius {{ number_format($radiusM, 0, ',', '.') }} m), memotret karyawan, dan menulis alasannya. Absen tercatat
        <b>"ditandai HR lewat web (tanpa cocok wajah)"</b>; jam, shift, izin & keterlambatan dihitung sama seperti absen di aplikasi.
    </div>
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Tandai absen · {{ $tanggal->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('hr.attendance.mark.store') }}" enctype="multipart/form-data" id="formTandai">
                        @csrf
                        <div class="form-group"><label>Karyawan</label>
                            <select name="employee_id" class="form-control" required>
                                <option value="">— pilih karyawan —</option>
                                @foreach ($karyawan as $k)
                                    <option value="{{ $k->id }}" @selected((int) old('employee_id', $pilih) === (int) $k->id)>{{ $k->name }}{{ $k->department ? ' · ' . $k->department : '' }}</option>
                                @endforeach
                            </select></div>
                        <div class="form-group"><label class="d-block">Absen</label>
                            <div class="custom-control custom-radio custom-control-inline"><input type="radio" id="aksiMasuk" name="aksi" value="masuk" class="custom-control-input" @checked(old('aksi', 'masuk') === 'masuk')><label class="custom-control-label" for="aksiMasuk">Masuk</label></div>
                            <div class="custom-control custom-radio custom-control-inline"><input type="radio" id="aksiPulang" name="aksi" value="pulang" class="custom-control-input" @checked(old('aksi') === 'pulang')><label class="custom-control-label" for="aksiPulang">Pulang</label></div>
                        </div>
                        <div class="form-group"><label>Foto karyawan</label>
                            <input type="file" name="foto" accept="image/*" capture="user" class="form-control-file" required id="foto">
                            <img id="pratinjau" alt="" style="display:none;max-width:100%;max-height:200px;margin-top:8px;border-radius:6px">
                            <small class="text-muted d-block">Di HP kamera langsung terbuka; di laptop pilih foto / pakai webcam.</small></div>
                        <div class="form-group"><label>Alasan</label><input name="alasan" class="form-control" maxlength="300" required placeholder="mis. HP karyawan rusak" value="{{ old('alasan') }}"></div>
                        <input type="hidden" name="latitude" id="lat"><input type="hidden" name="longitude" id="lng">
                        <div class="small mb-3" id="statusLokasi"><i class="fas fa-spinner fa-spin"></i> Membaca lokasi Anda…</div>
                        <button class="btn btn-primary btn-block" id="tombol" disabled><i class="fas fa-check"></i> Simpan absen</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Absen karyawan hari ini</h4></div>
                <div class="card-body p-0"><div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 tw-table">
                        <thead><tr><th>Nama</th><th>Masuk</th><th>Pulang</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        @forelse ($karyawan as $k)
                            @php $a = $absen[$k->id] ?? null; @endphp
                            <tr>
                                <td><a href="{{ route('hr.attendance.mark', ['karyawan' => $k->id]) }}">{{ $k->name }}</a></td>
                                <td>{{ $a?->time_in ? substr($a->time_in, 0, 5) : '–' }}@if ($a?->in_method === 'hr_web') <span class="badge badge-light">HR</span>@endif</td>
                                <td>{{ $a?->time_out ? substr($a->time_out, 0, 5) : '–' }}@if ($a?->out_method === 'hr_web') <span class="badge badge-light">HR</span>@endif</td>
                                <td class="wrap small">{{ $a?->status === 'late' ? 'Terlambat ' . (int) $a->late_minutes . ' mnt' : ($a?->time_in ? 'Tepat waktu' : 'Belum absen') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada karyawan aktif.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var st = document.getElementById('statusLokasi'), tombol = document.getElementById('tombol');
            document.getElementById('foto').addEventListener('change', function (e) {
                var f = e.target.files && e.target.files[0], img = document.getElementById('pratinjau');
                if (f) { img.src = URL.createObjectURL(f); img.style.display = 'block'; }
            });
            if (!navigator.geolocation) { st.innerHTML = '<span class="text-danger">Browser tidak mendukung lokasi.</span>'; return; }
            navigator.geolocation.getCurrentPosition(function (p) {
                document.getElementById('lat').value = p.coords.latitude.toFixed(7);
                document.getElementById('lng').value = p.coords.longitude.toFixed(7);
                st.innerHTML = '<span class="text-success"><i class="fas fa-map-marker-alt"></i> Lokasi terbaca (akurasi ± ' + Math.round(p.coords.accuracy) + ' m)</span>';
                tombol.disabled = false;
            }, function () {
                st.innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle"></i> Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser lalu muat ulang halaman.</span>';
            }, {enableHighAccuracy: true, timeout: 20000});
        })();
    </script>
@endpush
