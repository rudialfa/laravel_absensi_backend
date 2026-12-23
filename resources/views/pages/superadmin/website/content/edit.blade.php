@extends('layouts.app')

@section('title', 'Website: ' . $judul)

@push('style')
<style>
    .rp-row { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 8px; }
    .rp-row .rp-isi { flex: 1; display: flex; flex-direction: column; gap: 6px; }
    .rp-row .rp-aksi { display: flex; flex-direction: column; gap: 2px; }
    .rp-row .rp-aksi button { padding: 2px 8px; }
    .rp-row.kartu { background: #fafbfd; border: 1px solid #eef0f6; border-radius: 10px; padding: 10px; }
    .gm-pv { width: 160px; height: 100px; border-radius: 10px; border: 1px dashed #cdd3d8; display: flex; align-items: center; justify-content: center; overflow: hidden; background: #fafbfd; flex: none; }
    .gm-pv img { max-width: 100%; max-height: 100%; object-fit: cover; }
    .bagian-lain a { display: block; padding: 8px 12px; border-radius: 8px; color: #4b5563; }
    .bagian-lain a.on, .bagian-lain a:hover { background: var(--brand-tint); color: var(--brand-primary); text-decoration: none; font-weight: 600; }
    .label-bawaan { font-size: 11px; color: #9ca3af; font-weight: 400; }
</style>
@endpush

@section('main')
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>{{ $judul }}</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item">{{ $judul }}</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')
            @include('pages.superadmin.website._editor')

            @if ($errors->any())
                <div class="alert alert-danger"><b>Belum tersimpan:</b>
                    <ul class="mb-0 pl-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="row">
                <div class="col-lg-3 d-none d-lg-block">
                    <div class="card"><div class="card-body p-2 bagian-lain">
                        @foreach ($semua as $k => [$j, $ik])
                            <a href="{{ route('superadmin.website.content.edit', $k) }}" class="{{ $k === $kunci ? 'on' : '' }}"><i class="fas {{ $ik }} mr-2" style="width:16px"></i>{{ $j }}</a>
                        @endforeach
                    </div></div>
                </div>
                <div class="col-lg-9">
                    <form method="POST" action="{{ route('superadmin.website.content.update', $kunci) }}" enctype="multipart/form-data" id="form-konten">
                        @csrf
                        @method('PUT')
                        <div class="card">
                            <div class="card-header"><h4><i class="fas {{ $ikon }} mr-2"></i>{{ $judul }}</h4></div>
                            <div class="card-body">
                                @foreach ($skema as $k => $d)
                                    @php
                                        [$jenis, $label] = $d;
                                        $nilai = old("f.$k", $simpan[$k] ?? null);
                                        $bawaanK = $bawaan[$k] ?? null;
                                        $err = $errors->first("f.$k");
                                    @endphp
                                    <div class="form-group">
                                        <label class="d-block">{{ $label }}
                                            @if (in_array($jenis, ['text', 'textarea', 'html', 'list', 'items', 'faq'], true) && $bawaanK !== null && ($simpan[$k] ?? null) === null)
                                                <span class="label-bawaan">· sekarang memakai isi bawaan</span>
                                            @endif
                                        </label>

                                        @if ($jenis === 'text' || $jenis === 'url')
                                            <input type="{{ $jenis === 'url' ? 'url' : 'text' }}" name="f[{{ $k }}]" class="form-control {{ $err ? 'is-invalid' : '' }}"
                                                value="{{ is_string($nilai) ? $nilai : '' }}" @isset($d[2]) maxlength="{{ $d[2] }}" @endisset
                                                placeholder="{{ is_string($bawaanK) ? $bawaanK : '' }}">
                                        @elseif ($jenis === 'textarea')
                                            <textarea name="f[{{ $k }}]" class="form-control {{ $err ? 'is-invalid' : '' }}" style="height:auto" rows="3" maxlength="{{ $d[2] }}"
                                                placeholder="{{ is_string($bawaanK) ? $bawaanK : '' }}">{{ is_string($nilai) ? $nilai : '' }}</textarea>
                                        @elseif ($jenis === 'html')
                                            <div class="ap-ed" data-placeholder="{{ $bawaanK ? 'Kosong = isi bawaan' : 'Tulis di sini...' }}">
                                                <textarea name="f[{{ $k }}]" hidden>{{ is_string($nilai) ? $nilai : (is_string($bawaanK) && ($simpan[$k] ?? null) === null ? $bawaanK : '') }}</textarea>
                                            </div>
                                            @if ($bawaanK)<small class="text-muted">Isi awal di editor adalah isi bawaan; ubah sesuka hati lalu simpan.</small>@endif
                                        @elseif ($jenis === 'list')
                                            @php $baris = is_array($nilai) ? $nilai : (is_array($bawaanK) ? $bawaanK : []); @endphp
                                            <div class="rp" data-maks="{{ $d[3] }}" data-pola="list" data-nama="{{ $k }}" data-panjang="{{ $d[2] }}">
                                                @foreach ($baris as $x)
                                                    <div class="rp-row"><div class="rp-isi"><input type="text" class="form-control" name="f[{{ $k }}][]" value="{{ $x }}" maxlength="{{ $d[2] }}"></div>
                                                        <div class="rp-aksi"><button type="button" class="btn btn-light btn-sm rp-naik" title="Naikkan"><i class="fas fa-arrow-up"></i></button><button type="button" class="btn btn-light btn-sm rp-hapus" title="Hapus"><i class="fas fa-times text-danger"></i></button></div></div>
                                                @endforeach
                                            </div>
                                            <button type="button" class="btn btn-outline-primary btn-sm rp-tambah"><i class="fas fa-plus"></i> Tambah baris</button>
                                        @elseif ($jenis === 'items' || $jenis === 'faq')
                                            @php
                                                [$a, $b, $la, $lb] = $jenis === 'faq' ? ['tanya', 'jawab', 'Pertanyaan', 'Jawaban'] : ['judul', 'isi', 'Judul', 'Penjelasan singkat'];
                                                $baris = [];
                                                if (is_array($nilai) && isset($nilai[$a]) && is_array($nilai[$a])) {
                                                    foreach ($nilai[$a] as $i => $x) { $baris[] = [$a => $x, $b => $nilai[$b][$i] ?? null]; }
                                                } else {
                                                    $baris = is_array($nilai) ? $nilai : (is_array($bawaanK) ? $bawaanK : []);
                                                }
                                            @endphp
                                            <div class="rp" data-maks="{{ $d[2] }}" data-pola="{{ $jenis }}" data-nama="{{ $k }}">
                                                @foreach ($baris as $x)
                                                    <div class="rp-row kartu"><div class="rp-isi">
                                                        <input type="text" class="form-control" name="f[{{ $k }}][{{ $a }}][]" value="{{ $x[$a] ?? '' }}" placeholder="{{ $la }}" maxlength="{{ $jenis === 'faq' ? 200 : 120 }}">
                                                        <textarea class="form-control" style="height:auto" rows="2" name="f[{{ $k }}][{{ $b }}][]" placeholder="{{ $lb }}" maxlength="{{ $jenis === 'faq' ? 1500 : 400 }}">{{ $x[$b] ?? '' }}</textarea>
                                                    </div><div class="rp-aksi"><button type="button" class="btn btn-light btn-sm rp-naik" title="Naikkan"><i class="fas fa-arrow-up"></i></button><button type="button" class="btn btn-light btn-sm rp-hapus" title="Hapus"><i class="fas fa-times text-danger"></i></button></div></div>
                                                @endforeach
                                            </div>
                                            <button type="button" class="btn btn-outline-primary btn-sm rp-tambah"><i class="fas fa-plus"></i> Tambah {{ $jenis === 'faq' ? 'pertanyaan' : 'baris' }}</button>
                                        @elseif ($jenis === 'image')
                                            @php $url = \App\Support\Web\SiteContent::gambar($kunci, $k); @endphp
                                            <div class="d-flex align-items-center" style="gap:14px">
                                                <div class="gm-pv">@if ($url)<img src="{{ $url }}" alt="">@else<span class="text-muted small">Belum ada</span>@endif</div>
                                                <div>
                                                    <input type="file" name="gambar[{{ $k }}]" accept="image/png,image/jpeg,image/webp" class="form-control-file gm-file">
                                                    <small class="text-muted d-block">JPG, PNG, atau WEBP, maksimal 3 MB.</small>
                                                    @if ($url)
                                                        <label class="mt-1 mb-0 small"><input type="checkbox" name="hapus[]" value="{{ $k }}"> Hapus gambar ini</label>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                        @if ($err)<div class="text-danger small mt-1">{{ $err }}</div>@endif
                                    </div>
                                @endforeach
                            </div>
                            <div class="card-footer d-flex justify-content-between flex-wrap" style="gap:8px">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                                @if (! empty($simpan))
                                    <button type="submit" form="form-reset" class="btn btn-outline-danger"><i class="fas fa-undo"></i> Kembalikan ke isi bawaan</button>
                                @endif
                            </div>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('superadmin.website.content.reset', $kunci) }}" id="form-reset"
                        onsubmit="return confirm('Semua isian bagian {{ $judul }} dikembalikan ke isi bawaan dan gambar yang diunggah dihapus. Lanjutkan?')">@csrf</form>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    function aksi(baris) {
        baris.querySelector('.rp-hapus').addEventListener('click', function () { baris.remove(); });
        baris.querySelector('.rp-naik').addEventListener('click', function () {
            var s = baris.previousElementSibling; if (s) baris.parentNode.insertBefore(baris, s);
        });
    }
    document.querySelectorAll('.rp').forEach(function (rp) {
        rp.querySelectorAll('.rp-row').forEach(aksi);
        var tambah = rp.nextElementSibling;
        tambah.addEventListener('click', function () {
            var maks = +rp.dataset.maks;
            if (rp.querySelectorAll('.rp-row').length >= maks) { alert('Maksimal ' + maks + ' baris.'); return; }
            var n = rp.dataset.nama, pola = rp.dataset.pola, d = document.createElement('div');
            var tombol = '<div class="rp-aksi"><button type="button" class="btn btn-light btn-sm rp-naik" title="Naikkan"><i class="fas fa-arrow-up"></i></button><button type="button" class="btn btn-light btn-sm rp-hapus" title="Hapus"><i class="fas fa-times text-danger"></i></button></div>';
            if (pola === 'list') {
                d.className = 'rp-row';
                d.innerHTML = '<div class="rp-isi"><input type="text" class="form-control" name="f[' + n + '][]" maxlength="' + rp.dataset.panjang + '"></div>' + tombol;
            } else {
                var faq = pola === 'faq', a = faq ? 'tanya' : 'judul', b = faq ? 'jawab' : 'isi';
                d.className = 'rp-row kartu';
                d.innerHTML = '<div class="rp-isi"><input type="text" class="form-control" name="f[' + n + '][' + a + '][]" placeholder="' + (faq ? 'Pertanyaan' : 'Judul') + '" maxlength="' + (faq ? 200 : 120) + '">'
                    + '<textarea class="form-control" style="height:auto" rows="2" name="f[' + n + '][' + b + '][]" placeholder="' + (faq ? 'Jawaban' : 'Penjelasan singkat') + '" maxlength="' + (faq ? 1500 : 400) + '"></textarea></div>' + tombol;
            }
            rp.appendChild(d); aksi(d); d.querySelector('input').focus();
        });
    });
    document.querySelectorAll('.gm-file').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var f = inp.files[0], pv = inp.closest('.d-flex').querySelector('.gm-pv');
            if (!f) return;
            if (f.size > 3 * 1024 * 1024) { alert('Gambar maksimal 3 MB.'); inp.value = ''; return; }
            pv.innerHTML = '<img alt="">'; pv.querySelector('img').src = URL.createObjectURL(f);
        });
    });
})();
</script>
@endpush
