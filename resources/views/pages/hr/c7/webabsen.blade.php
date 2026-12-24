{{-- C7: HR menyalakan absen lewat web (selfie + GPS) --}}
@extends('layouts.tenant')
@section('title', 'Absen Lewat Web')
@section('main')
    <div class="card" style="max-width:820px">
        <div class="card-body">
            <p class="text-muted small">Karyawan yang HP-nya tidak bisa memasang aplikasi bisa absen dari browser (HP / laptop) dengan <b>selfie + lokasi GPS</b>. Aturannya sama dengan aplikasi: radius kantor, dinas luar, shift, izin, telat & pulang cepat. Bila absen scan kartu diwajibkan, absen web juga mengikuti aturan itu. Di riwayat absen tercatat cara "web".</p>
            <form method="POST" action="{{ route('hr.settings.webabsen.update') }}">
                @csrf @method('PUT')
                @foreach ($pilihan as $k => $l)
                    <div class="custom-control custom-radio mb-2">
                        <input type="radio" id="mode_{{ $k }}" name="mode" value="{{ $k }}" class="custom-control-input pilih-mode" @checked(old('mode', $mode) === $k)>
                        <label class="custom-control-label" for="mode_{{ $k }}">{{ $l }}</label>
                    </div>
                @endforeach
                <div id="daftarKaryawan" class="border rounded p-3 my-3" style="{{ old('mode', $mode) === 'selected' ? '' : 'display:none' }}">
                    <div class="d-flex justify-content-between mb-2"><b>Pilih karyawan</b><input type="search" id="cari" class="form-control form-control-sm" style="max-width:220px" placeholder="Cari nama"></div>
                    <div style="max-height:320px;overflow:auto">
                        @forelse ($karyawan as $k)
                            <div class="custom-control custom-checkbox baris" data-nama="{{ mb_strtolower($k->name) }}">
                                <input type="checkbox" class="custom-control-input" id="k{{ $k->id }}" name="karyawan[]" value="{{ $k->id }}" @checked(in_array($k->id, old('karyawan', $terpilih)))>
                                <label class="custom-control-label" for="k{{ $k->id }}">{{ $k->name }} <span class="text-muted small">{{ $k->department }}</span></label>
                            </div>
                        @empty
                            <div class="text-muted">Belum ada karyawan aktif.</div>
                        @endforelse
                    </div>
                </div>
                <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
            </form>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        document.querySelectorAll('.pilih-mode').forEach(function (r) { r.addEventListener('change', function () { document.getElementById('daftarKaryawan').style.display = r.value === 'selected' && r.checked ? '' : 'none'; }); });
        var cari = document.getElementById('cari');
        if (cari) { cari.addEventListener('input', function () { var q = cari.value.toLowerCase(); document.querySelectorAll('.baris').forEach(function (b) { b.style.display = b.getAttribute('data-nama').indexOf(q) >= 0 ? '' : 'none'; }); }); }
    </script>
@endpush
