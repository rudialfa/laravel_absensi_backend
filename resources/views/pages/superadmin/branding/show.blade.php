@extends('layouts.app')

@section('title', 'Identitas Aplikasi')

@push('style')
<style>
    .bp-wrap { position: sticky; top: 90px; }
    .bp { border: 1px solid #e4e6fc; border-radius: 14px; overflow: hidden; background: #f5f7fb; }
    .bp-top { padding: 16px 18px; color: #fff; display: flex; align-items: center; gap: 12px; background: linear-gradient(135deg, var(--pv-primary), var(--pv-dark)); }
    .bp-top img { height: 34px; max-width: 150px; object-fit: contain; }
    .bp-top b { font-size: 16px; display: block; }
    .bp-top small { opacity: .8; }
    .bp-body { padding: 16px 18px; }
    .bp-menu { background: #fff; border-radius: 10px; padding: 6px; margin-bottom: 12px; }
    .bp-menu div { padding: 8px 10px; border-radius: 8px; font-size: 13px; color: #6c757d; }
    .bp-menu div.on { background: var(--pv-tint); color: var(--pv-primary); font-weight: 700; }
    .bp-btn { display: inline-block; padding: 8px 14px; border-radius: 8px; color: #fff; font-weight: 700; font-size: 13px; background: var(--pv-primary); margin-right: 6px; }
    .bp-btn.o { background: #fff; color: var(--pv-primary); border: 1.5px solid var(--pv-primary); }
    .bp-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: var(--pv-accent); margin-right: 6px; }
    .bp-pes { margin-top: 12px; border-radius: 10px; padding: 10px 12px; color: #fff; font-size: 13px; background: linear-gradient(135deg, var(--pv-pes), var(--pv-pesd)); }
    .bp-phone { width: 170px; margin: 14px auto 0; border-radius: 22px; background: #0b1b3d; padding: 7px; }
    .bp-phone .s { border-radius: 16px; overflow: hidden; background: #f5f7fb; }
    .bp-phone .h { padding: 14px 10px 26px; color: #fff; font-size: 10px; background: linear-gradient(135deg, var(--pv-primary), var(--pv-dark)); }
    .bp-phone .c { margin: -16px 8px 8px; background: #fff; border-radius: 10px; padding: 8px; font-size: 10px; }
    .bp-phone .c span { display: block; margin-top: 5px; text-align: center; color: #fff; border-radius: 6px; padding: 4px; background: var(--pv-primary); font-weight: 700; }
    .gb { display: flex; gap: 14px; align-items: center; }
    .gb .pv { width: 96px; height: 64px; border-radius: 10px; border: 1px dashed #cdd3d8; display: flex; align-items: center; justify-content: center; overflow: hidden; flex: none; background: #fafbfd; }
    .gb .pv.gelap { background: linear-gradient(135deg, var(--pv-primary), var(--pv-dark)); border: 0; }
    .gb .pv img { max-width: 88%; max-height: 80%; object-fit: contain; }
    .warna-row { display: flex; align-items: center; gap: 10px; }
    .warna-row input[type=color] { width: 46px; height: 38px; padding: 2px; border-radius: 8px; flex: none; cursor: pointer; }
</style>
@endpush

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>Identitas Aplikasi</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item">Identitas Aplikasi</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            <p class="text-muted">Nama, logo, dan warna di sini dipakai <b>semua web</b> (superadmin, HR, sekolah, pondok, website) dan <b>aplikasi HP</b>.
                Web langsung berubah setelah disimpan; aplikasi HP mengikuti saat dibuka berikutnya. Ikon & nama di layar utama HP baru berubah setelah build/rilis aplikasi berikutnya.</p>
            @if ($last)
                <p class="small text-muted mb-3">Terakhir diubah {{ $last->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} oleh {{ $last->user->name ?? 'sistem' }}.</p>
            @endif

            <form id="form-brand" method="POST" action="{{ route('superadmin.branding.update') }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="row">
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><h4>Nama & tagline</h4></div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label>Nama aplikasi</label>
                                    <input type="text" name="app_name" id="in-name" maxlength="100" class="form-control" value="{{ old('app_name', $b['app_name']) }}" placeholder="{{ \App\Support\Brand::NAMA_BAWAAN }}">
                                    <small class="text-muted">Sama dengan "Nama aplikasi" di Pengaturan Sistem. Kosong = {{ \App\Support\Brand::NAMA_BAWAAN }}.</small>
                                </div>
                                <div class="form-group mb-0">
                                    <label>Tagline</label>
                                    <input type="text" name="brand_tagline" id="in-tag" maxlength="160" class="form-control" value="{{ old('brand_tagline', $b['brand_tagline']) }}" placeholder="{{ \App\Support\Brand::TAGLINE_BAWAAN }}">
                                    <small class="text-muted">Tampil di halaman login, website, dan layar pembuka aplikasi.</small>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header"><h4>Logo & ikon</h4></div>
                            <div class="card-body">
                                @foreach ($gambar as $k => $g)
                                    <div class="form-group {{ $loop->last ? 'mb-0' : '' }}">
                                        <label>{{ $g[0] }}</label>
                                        <div class="gb">
                                            <div class="pv {{ $k === 'brand_logo_white' ? 'gelap' : '' }}">
                                                @php($src = \App\Support\Brand::image($k))
                                                @if ($src)<img id="pv-{{ $k }}" src="{{ $src }}" alt="">@else<img id="pv-{{ $k }}" src="" alt="" style="display:none"><span class="small text-muted" id="kosong-{{ $k }}">belum ada</span>@endif
                                            </div>
                                            <div class="flex-fill">
                                                <input type="file" name="{{ $k }}" class="form-control-file pilih-gambar" data-k="{{ $k }}" accept="{{ in_array($k, ['brand_icon', 'brand_favicon']) ? 'image/png' : 'image/png,image/jpeg,image/webp' }}">
                                                <small class="text-muted d-block">{{ $g[1] }}{{ \App\Support\Brand::uploaded($k) ? '' : ' · sekarang memakai bawaan' }}</small>
                                                @if (\App\Support\Brand::uploaded($k))
                                                    <div class="custom-control custom-checkbox mt-1">
                                                        <input type="checkbox" class="custom-control-input" id="hapus-{{ $k }}" name="hapus[]" value="{{ $k }}">
                                                        <label class="custom-control-label small" for="hapus-{{ $k }}">Hapus, kembali ke bawaan</label>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header">
                                <h4>Warna</h4>
                                <div class="card-header-action">
                                    <button type="submit" form="form-reset" class="btn btn-sm btn-outline-secondary" onclick="return confirm('Kembalikan semua warna ke bawaan?')"><i class="fas fa-undo"></i> Warna bawaan</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    @foreach ($warna as $k => $w)
                                        <div class="col-md-6 form-group">
                                            <label>{{ $w[1] }}</label>
                                            <div class="warna-row">
                                                <input type="color" class="form-control warna-pick" data-k="{{ $k }}" value="{{ old($k, $b[$k]) }}">
                                                <input type="text" name="{{ $k }}" id="w-{{ $k }}" class="form-control warna-teks" data-k="{{ $k }}" maxlength="7" value="{{ old($k, $b[$k]) }}" pattern="#[0-9A-Fa-f]{6}" required>
                                            </div>
                                            <small class="text-muted">{{ $w[2] }} · bawaan {{ $w[0] }}</small>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <button class="btn btn-primary btn-lg"><i class="fas fa-save"></i> Simpan identitas</button>
                    </div>

                    <div class="col-lg-5">
                        <div class="bp-wrap">
                            <div class="card">
                                <div class="card-header"><h4>Pratinjau</h4></div>
                                <div class="card-body">
                                    <div class="bp" id="bp">
                                        <div class="bp-top">
                                            <img id="bp-logo" src="{{ \App\Support\Brand::logoWhite() }}" alt="">
                                            <div><b id="bp-name">{{ $name }}</b><small id="bp-tag">{{ \App\Support\Brand::tagline() }}</small></div>
                                        </div>
                                        <div class="bp-body">
                                            <div class="bp-menu"><div class="on">Dashboard</div><div>Absensi</div><div>Laporan</div></div>
                                            <span class="bp-btn">Simpan</span><span class="bp-btn o">Batal</span>
                                            <div class="mt-3 small"><span class="bp-dot"></span>Aksen: titik & progres</div>
                                            <div class="bp-pes">Tema pesantren &amp; santri</div>
                                            <div class="bp-phone"><div class="s"><div class="h">Selamat datang<br><b id="bp-name2">{{ $name }}</b></div><div class="c">Check in 07:52<span>Check In</span></div></div></div>
                                        </div>
                                    </div>
                                    <p class="small text-muted mt-3 mb-0">API untuk aplikasi HP: <code>{{ url('/api/public/branding') }}</code></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            <form id="form-reset" method="POST" action="{{ route('superadmin.branding.reset-colors') }}" class="d-none">@csrf</form>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var bp = document.getElementById('form-brand'); // variabel warna berlaku untuk pratinjau & kotak logo
    var peta = { color_primary: '--pv-primary', color_primary_dark: '--pv-dark', color_accent: '--pv-accent', color_pesantren: '--pv-pes', color_pesantren_dark: '--pv-pesd' };
    function tint(hex) {
        var h = hex.replace('#', ''), out = '#';
        for (var i = 0; i < 6; i += 2) { var c = parseInt(h.substr(i, 2), 16); out += ('0' + Math.round(c + (255 - c) * .9).toString(16)).slice(-2); }
        return out;
    }
    function pakai(k, v) {
        if (!/^#[0-9A-Fa-f]{6}$/.test(v)) return;
        if (peta[k]) bp.style.setProperty(peta[k], v);
        if (k === 'color_primary') bp.style.setProperty('--pv-tint', tint(v));
    }
    document.querySelectorAll('.warna-teks').forEach(function (t) { pakai(t.dataset.k, t.value); });
    document.querySelectorAll('.warna-pick').forEach(function (p) {
        p.addEventListener('input', function () { var t = document.getElementById('w-' + p.dataset.k); t.value = p.value.toUpperCase(); pakai(p.dataset.k, p.value); });
    });
    document.querySelectorAll('.warna-teks').forEach(function (t) {
        t.addEventListener('input', function () { if (/^#[0-9A-Fa-f]{6}$/.test(t.value)) { document.querySelector('.warna-pick[data-k="' + t.dataset.k + '"]').value = t.value; pakai(t.dataset.k, t.value); } });
    });
    var nama = document.getElementById('in-name'), tag = document.getElementById('in-tag');
    function teks() {
        var n = nama.value.trim() || nama.placeholder; document.getElementById('bp-name').textContent = n; document.getElementById('bp-name2').textContent = n;
        document.getElementById('bp-tag').textContent = tag.value.trim() || tag.placeholder;
    }
    nama.addEventListener('input', teks); tag.addEventListener('input', teks);
    document.querySelectorAll('.pilih-gambar').forEach(function (f) {
        f.addEventListener('change', function () {
            if (!f.files[0]) return;
            var url = URL.createObjectURL(f.files[0]), img = document.getElementById('pv-' + f.dataset.k), kosong = document.getElementById('kosong-' + f.dataset.k);
            img.src = url; img.style.display = ''; if (kosong) kosong.style.display = 'none';
            if (f.dataset.k === 'brand_logo_white') document.getElementById('bp-logo').src = url;
        });
    });
})();
</script>
@endpush
