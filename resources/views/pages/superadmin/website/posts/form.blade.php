@extends('layouts.app')

@section('title', $post->exists ? 'Ubah artikel' : 'Tulis artikel')

@push('style')
<style>
    .ar-judul { font-size: 1.4rem !important; font-weight: 700; height: auto !important; padding: 12px 14px !important; }
    .blk { background: #fff; border: 1px solid #e4e6fc; border-radius: 12px; margin-bottom: 14px; }
    .blk-kepala { display: flex; align-items: center; gap: 6px; padding: 8px 12px; border-bottom: 1px solid #eef0f6; background: #fafbfd; border-radius: 12px 12px 0 0; }
    .blk-kepala .jenis { font-weight: 700; font-size: 12px; color: var(--brand-primary); text-transform: uppercase; letter-spacing: .04em; margin-right: auto; }
    .blk-kepala .jenis i { margin-right: 6px; }
    .blk-kepala button { border: 0; background: transparent; width: 30px; height: 28px; border-radius: 6px; color: #6b7280; }
    .blk-kepala button:hover { background: #e9edf7; color: #111827; }
    .blk-isi { padding: 12px; }
    .blk .ap-ed { border: 0; } .blk .ap-ed-bar { border-radius: 0; }
    .gm-kotak { border: 2px dashed #d5dbe6; border-radius: 10px; padding: 16px; text-align: center; background: #fafbfd; cursor: pointer; position: relative; }
    .gm-kotak:hover { border-color: var(--brand-primary); }
    .gm-kotak img { max-width: 100%; max-height: 320px; border-radius: 8px; display: block; margin: 0 auto; }
    .gm-kotak input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    .gl-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 8px; margin-bottom: 8px; }
    .gl-item { position: relative; border-radius: 8px; overflow: hidden; aspect-ratio: 4/3; background: #eef0f6; }
    .gl-item img { width: 100%; height: 100%; object-fit: cover; }
    .gl-item button { position: absolute; top: 4px; right: 4px; border: 0; width: 24px; height: 24px; border-radius: 50%; background: rgba(0,0,0,.6); color: #fff; font-size: 11px; }
    .gl-item .baru { position: absolute; left: 4px; bottom: 4px; background: var(--brand-primary); color: #fff; font-size: 10px; padding: 1px 6px; border-radius: 4px; }
    .tambah-blok { display: flex; flex-wrap: wrap; gap: 6px; padding: 14px; border: 2px dashed #d5dbe6; border-radius: 12px; justify-content: center; background: #fafbfd; }
    .sisip { text-align: center; margin: -8px 0 6px; }
    .sisip .dropdown-toggle { font-size: 11px; padding: 0 10px; border-radius: 10px; color: #9ca3af; background: transparent; border: 0; }
    .sisip .dropdown-toggle:hover { color: var(--brand-primary); }
    .sisip .dropdown-toggle:after { display: none; }
    .cv-pv { border-radius: 10px; overflow: hidden; background: #eef0f6; aspect-ratio: 1200/630; display: flex; align-items: center; justify-content: center; color: #9ca3af; margin-bottom: 8px; }
    .cv-pv img { width: 100%; height: 100%; object-fit: cover; }
    .yt-pv { aspect-ratio: 16/9; border-radius: 8px; overflow: hidden; background: #111; margin-top: 8px; }
    .yt-pv img { width: 100%; height: 100%; object-fit: cover; opacity: .9; }
    .sticky-kanan { position: sticky; top: 90px; }
</style>
@endpush

@section('main')
@php
    $blokAwal = old('blocks') ? (json_decode(old('blocks'), true) ?: []) : ((array) $post->blocks);
    $tglTerbit = old('published_at', $post->published_at ? $post->published_at->timezone($tz)->format('Y-m-d\TH:i') : '');
@endphp
<div class="main-content">
    <section class="section">
        <div class="section-header">
            <h1>{{ $post->exists ? 'Ubah artikel' : 'Tulis artikel' }}</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.index') }}">Website</a></div>
                <div class="breadcrumb-item"><a href="{{ route('superadmin.website.posts.index') }}">Blog</a></div>
                <div class="breadcrumb-item">{{ $post->exists ? 'Ubah' : 'Baru' }}</div>
            </div>
        </div>
        <div class="section-body">
            @include('layouts.alert')
            @include('pages.superadmin.website._nav')
            @include('pages.superadmin.website._editor')

            @if ($errors->any())
                <div class="alert alert-danger"><b>Belum tersimpan:</b>
                    <ul class="mb-0 pl-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                    @if (old('blocks'))<div class="small mt-1">Gambar yang baru dipilih perlu dipilih ulang.</div>@endif
                </div>
            @endif

            <form method="POST" id="form-artikel" enctype="multipart/form-data"
                action="{{ $post->exists ? route('superadmin.website.posts.update', $post) : route('superadmin.website.posts.store') }}">
                @csrf
                @if ($post->exists) @method('PUT') @endif
                <input type="hidden" name="blocks" id="blocks-json">

                <div class="row">
                    <div class="col-lg-8">
                        <div class="form-group">
                            <input type="text" name="title" class="form-control ar-judul" maxlength="200" required placeholder="Judul artikel" value="{{ old('title', $post->title) }}" id="ar-judul">
                        </div>
                        <div class="form-group">
                            <div class="input-group input-group-sm">
                                <div class="input-group-prepend"><span class="input-group-text">{{ url('/blog') }}/</span></div>
                                <input type="text" name="slug" class="form-control" maxlength="200" value="{{ old('slug', $post->slug) }}" placeholder="otomatis dari judul" id="ar-slug">
                            </div>
                        </div>

                        <div id="blok-daftar"></div>

                        <div class="tambah-blok" id="tambah-blok">
                            <span class="text-muted small w-100 text-center mb-1">Tambah blok di akhir artikel</span>
                            @foreach ($jenis as $k => $l)
                                <button type="button" class="btn btn-outline-primary btn-sm" data-tambah="{{ $k }}">+ {{ $l }}</button>
                            @endforeach
                        </div>
                        <p class="small text-muted mt-2">Susun isi seperti: gambar, teks, gambar, teks, galeri, dan seterusnya. Urutan bisa diubah dengan tombol panah di setiap blok.
                            Gambar maks. {{ round($batas['file_kb'] / 1024, 1) }} MB per file; total unggahan sekali simpan maks. {{ round($batas['post_kb'] / 1024) }} MB dan {{ $batas['jumlah'] }} file.</p>
                    </div>

                    <div class="col-lg-4">
                        <div class="sticky-kanan">
                            <div class="card">
                                <div class="card-header"><h4>Publikasi</h4>
                                    @if ($post->exists)<div class="card-header-action"><span class="badge badge-light">{{ $post->labelStatus() }}</span></div>@endif
                                </div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label>Status</label>
                                        <select name="status" class="form-control">
                                            <option value="draft" @selected(old('status', $post->status) === 'draft')>Draf (belum tampil)</option>
                                            <option value="published" @selected(old('status', $post->status) === 'published')>Terbit</option>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label>Tanggal terbit <small class="text-muted">(WIB, opsional)</small></label>
                                        <input type="datetime-local" name="published_at" class="form-control" value="{{ $tglTerbit }}">
                                        <small class="text-muted">Kosong = saat diterbitkan. Isi tanggal ke depan untuk menjadwalkan.</small>
                                    </div>
                                    <div class="form-group mb-0">
                                        <label class="mb-0"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" @checked(old('is_featured', $post->is_featured))> Tampilkan sebagai artikel unggulan</label>
                                    </div>
                                </div>
                                <div class="card-footer d-flex" style="gap:8px">
                                    <button type="submit" class="btn btn-primary flex-fill"><i class="fas fa-save"></i> Simpan</button>
                                    @if ($post->exists && $post->tampil())
                                        <a href="{{ $post->url() }}" target="_blank" class="btn btn-light" title="Lihat di website"><i class="fas fa-external-link-alt"></i></a>
                                    @endif
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header"><h4>Kategori & sampul</h4></div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label>Kategori</label>
                                        <select name="blog_category_id" class="form-control">
                                            <option value="">Tanpa kategori</option>
                                            @foreach ($kategori as $k)
                                                <option value="{{ $k->id }}" @selected((string) old('blog_category_id', $post->blog_category_id) === (string) $k->id)>{{ $k->name }}</option>
                                            @endforeach
                                        </select>
                                        <small><a href="{{ route('superadmin.website.categories.index') }}" target="_blank">Kelola kategori</a></small>
                                    </div>
                                    <div class="form-group mb-0">
                                        <label>Gambar sampul</label>
                                        <div class="cv-pv" id="cv-pv">
                                            @if ($post->cover && is_file(public_path($post->cover)))<img src="{{ asset($post->cover) }}" alt="">@else<span class="small">Kosong = gambar pertama di artikel</span>@endif
                                        </div>
                                        <input type="file" name="cover" accept="image/png,image/jpeg,image/webp" class="form-control-file" id="cv-file">
                                        <small class="text-muted d-block">Disarankan 1200 x 630 px.</small>
                                        @if ($post->cover)<label class="small mt-1 mb-0"><input type="hidden" name="hapus_cover" value="0"><input type="checkbox" name="hapus_cover" value="1"> Hapus sampul</label>@endif
                                    </div>
                                </div>
                            </div>

                            <div class="card">
                                <div class="card-header"><h4>Ringkasan & SEO</h4></div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label>Ringkasan</label>
                                        <textarea name="excerpt" class="form-control" style="height:auto" rows="3" maxlength="400" placeholder="Kosong = diambil dari paragraf pertama">{{ old('excerpt', $post->excerpt) }}</textarea>
                                    </div>
                                    <div class="form-group">
                                        <label>Judul di Google <small class="text-muted">(opsional)</small></label>
                                        <input type="text" name="meta_title" class="form-control" maxlength="200" value="{{ old('meta_title', $post->meta_title) }}">
                                    </div>
                                    <div class="form-group mb-0">
                                        <label>Deskripsi di Google <small class="text-muted">(opsional)</small></label>
                                        <textarea name="meta_description" class="form-control" style="height:auto" rows="2" maxlength="300">{{ old('meta_description', $post->meta_description) }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </section>
</div>

<template id="tpl-sisip">
    <div class="sisip dropdown">
        <button type="button" class="dropdown-toggle" data-toggle="dropdown">+ sisipkan blok di sini</button>
        <div class="dropdown-menu">
            @foreach ($jenis as $k => $l)<a class="dropdown-item" href="#" data-sisip="{{ $k }}">{{ $l }}</a>@endforeach
        </div>
    </div>
</template>
@endsection

@push('scripts')
<script>
(function () {
    var JENIS = @json($jenis);
    var IKON = { text: 'fa-align-left', heading: 'fa-heading', image: 'fa-image', gallery: 'fa-images', quote: 'fa-quote-right', video: 'fab fa-youtube' };
    var ASET = @json(rtrim(asset(''), '/') . '/');
    var BATAS = @json($batas);
    var daftar = document.getElementById('blok-daftar');
    var no = 0;

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function uid() { no++; return 'b' + Date.now().toString(36) + no; }
    function youtube(u) {
        u = (u || '').trim();
        if (/^[A-Za-z0-9_-]{11}$/.test(u)) return u;
        var m = u.match(/^https?:\/\/(www\.|m\.)?(youtube\.com\/(watch\?(.*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i);
        return m ? m[5] : null;
    }
    function cekFile(f) {
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { alert(f.name + ': harus gambar JPG, PNG, atau WEBP.'); return false; }
        if (f.size > BATAS.file_kb * 1024) { alert(f.name + ': terlalu besar (maks. ' + (BATAS.file_kb / 1024).toFixed(1) + ' MB). Kecilkan dulu ukurannya.'); return false; }
        return true;
    }

    function buat(b) {
        b = b || {};
        var id = b.uid || uid(), jenis = b.type;
        var el = document.createElement('div');
        el.className = 'blk'; el.dataset.type = jenis; el.dataset.uid = id;
        var ik = IKON[jenis] || 'fa-square'; if (ik.indexOf('fab') !== 0) ik = 'fas ' + ik;
        var kepala = '<div class="blk-kepala"><span class="jenis"><i class="' + ik + '"></i>' + esc(JENIS[jenis] || jenis) + '</span>'
            + '<button type="button" data-aksi="naik" title="Naikkan"><i class="fas fa-arrow-up"></i></button>'
            + '<button type="button" data-aksi="turun" title="Turunkan"><i class="fas fa-arrow-down"></i></button>'
            + '<button type="button" data-aksi="hapus" title="Hapus blok"><i class="fas fa-trash text-danger"></i></button></div>';
        var isi = '';
        if (jenis === 'text') {
            isi = '<div class="ap-ed" data-placeholder="Tulis paragraf di sini..."><textarea hidden>' + esc(b.html || '') + '</textarea></div>';
        } else if (jenis === 'heading') {
            isi = '<div class="blk-isi d-flex" style="gap:8px"><select class="form-control" data-f="level" style="width:120px"><option value="2"' + (b.level == 3 ? '' : ' selected') + '>Besar</option><option value="3"' + (b.level == 3 ? ' selected' : '') + '>Kecil</option></select>'
                + '<input type="text" class="form-control font-weight-bold" data-f="text" maxlength="160" placeholder="Subjudul" value="' + esc(b.text) + '"></div>';
        } else if (jenis === 'quote') {
            isi = '<div class="blk-isi"><textarea class="form-control mb-2" style="height:auto" rows="2" data-f="text" maxlength="600" placeholder="Isi kutipan">' + esc(b.text) + '</textarea>'
                + '<input type="text" class="form-control" data-f="by" maxlength="120" placeholder="Sumber / nama (opsional)" value="' + esc(b.by) + '"></div>';
        } else if (jenis === 'video') {
            isi = '<div class="blk-isi"><input type="url" class="form-control mb-2" data-f="url" placeholder="Tautan YouTube, mis. https://youtu.be/xxxxxxxxxxx" value="' + esc(b.youtube ? 'https://youtu.be/' + b.youtube : (b.url || '')) + '">'
                + '<input type="text" class="form-control" data-f="caption" maxlength="200" placeholder="Keterangan (opsional)" value="' + esc(b.caption) + '"><div class="yt-pv" hidden><img alt=""></div></div>';
        } else if (jenis === 'image') {
            isi = '<div class="blk-isi"><label class="gm-kotak d-block mb-2">' + (b.src ? '<img src="' + esc(ASET + b.src) + '" alt="">' : '<span class="text-muted"><i class="fas fa-cloud-upload-alt fa-2x d-block mb-2"></i>Klik untuk memilih gambar</span>')
                + '<input type="file" name="gambar[' + id + ']" accept="image/png,image/jpeg,image/webp"></label>'
                + '<input type="hidden" data-f="src" value="' + esc(b.src || '') + '">'
                + '<div class="form-row"><div class="col-md-7"><input type="text" class="form-control form-control-sm" data-f="caption" maxlength="200" placeholder="Keterangan di bawah gambar (opsional)" value="' + esc(b.caption) + '"></div>'
                + '<div class="col-md-5"><input type="text" class="form-control form-control-sm" data-f="alt" maxlength="160" placeholder="Teks alternatif (SEO)" value="' + esc(b.alt) + '"></div></div>'
                + '<label class="small mt-2 mb-0"><input type="checkbox" data-f="wide"' + (b.wide ? ' checked' : '') + '> Tampilkan lebar penuh</label></div>';
        } else if (jenis === 'gallery') {
            var lama = (b.items || []).filter(function (g) { return g && g.src; });
            isi = '<div class="blk-isi"><div class="gl-grid">' + lama.map(function (g) {
                    return '<div class="gl-item" data-src="' + esc(g.src) + '"><img src="' + esc(ASET + g.src) + '" alt=""><button type="button" data-aksi="gl-hapus" title="Buang dari galeri"><i class="fas fa-times"></i></button></div>';
                }).join('') + '</div>'
                + '<label class="gm-kotak d-block mb-2 py-3"><span class="text-muted"><i class="fas fa-images mr-1"></i> Tambah gambar ke galeri (bisa pilih beberapa)</span>'
                + '<input type="file" name="galeri[' + id + '][]" accept="image/png,image/jpeg,image/webp" multiple></label>'
                + '<input type="text" class="form-control form-control-sm" data-f="caption" maxlength="200" placeholder="Keterangan galeri (opsional)" value="' + esc(b.caption) + '"></div>';
        }
        el.innerHTML = kepala + isi;
        pasangAksi(el);
        return el;
    }

    function pasangAksi(el) {
        el.querySelector('[data-aksi=naik]').onclick = function () { var s = el.previousElementSibling; while (s && !s.classList.contains('blk')) s = s.previousElementSibling; if (s) { daftar.insertBefore(el, s); rapikan(); } };
        el.querySelector('[data-aksi=turun]').onclick = function () { var s = el.nextElementSibling; while (s && !s.classList.contains('blk')) s = s.nextElementSibling; if (s) { daftar.insertBefore(s, el); rapikan(); } };
        el.querySelector('[data-aksi=hapus]').onclick = function () {
            var adaIsi = el.dataset.type === 'text' ? (el.querySelector('textarea').value || '').replace(/<[^>]*>/g, '').trim() : true;
            if (adaIsi && !confirm('Hapus blok ' + (JENIS[el.dataset.type] || '') + ' ini?')) return;
            el.remove(); rapikan();
        };
        var ed = el.querySelector('.ap-ed'); if (ed && window.ApEditor) window.ApEditor.pasang(ed);
        var f = el.querySelector('input[type=file]');
        if (f && el.dataset.type === 'image') f.onchange = function () {
            if (!f.files[0]) return;
            if (!cekFile(f.files[0])) { f.value = ''; return; }
            var k = el.querySelector('.gm-kotak'); var lamaImg = k.querySelector('img,span'); if (lamaImg) lamaImg.remove();
            var img = document.createElement('img'); img.src = URL.createObjectURL(f.files[0]); k.insertBefore(img, f);
        };
        if (f && el.dataset.type === 'gallery') f.onchange = function () {
            var grid = el.querySelector('.gl-grid');
            grid.querySelectorAll('.gl-item.pilihan').forEach(function (x) { x.remove(); });
            var ok = Array.prototype.every.call(f.files, cekFile);
            if (!ok) { f.value = ''; return; }
            Array.prototype.forEach.call(f.files, function (x) {
                var d = document.createElement('div'); d.className = 'gl-item pilihan';
                d.innerHTML = '<img alt=""><span class="baru">baru</span>'; d.querySelector('img').src = URL.createObjectURL(x); grid.appendChild(d);
            });
        };
        el.querySelectorAll('[data-aksi=gl-hapus]').forEach(function (b) { b.onclick = function () { b.closest('.gl-item').remove(); }; });
        var yt = el.querySelector('[data-f=url]');
        if (yt) { var pv = function () { var id = youtube(yt.value), box = el.querySelector('.yt-pv'); box.hidden = !id; if (id) box.querySelector('img').src = 'https://img.youtube.com/vi/' + id + '/hqdefault.jpg'; }; yt.oninput = pv; pv(); }
    }

    function sisipan() {
        var t = document.getElementById('tpl-sisip').content.firstElementChild.cloneNode(true);
        t.querySelectorAll('[data-sisip]').forEach(function (a) {
            a.onclick = function (e) { e.preventDefault(); var b = buat({ type: a.dataset.sisip }); daftar.insertBefore(b, t.nextElementSibling); rapikan(); fokus(b); };
        });
        return t;
    }
    // pasang tombol "sisipkan" di sela-sela blok
    function rapikan() {
        daftar.querySelectorAll('.sisip').forEach(function (x) { x.remove(); });
        daftar.querySelectorAll('.blk').forEach(function (b) { daftar.insertBefore(sisipan(), b); });
    }
    function fokus(b) { var i = b.querySelector('.ap-ed-isi, input[type=text], input[type=url], textarea:not([hidden])'); if (i) i.focus(); b.scrollIntoView({ behavior: 'smooth', block: 'center' }); }

    (@json(array_values($blokAwal))).forEach(function (b) { if (b && JENIS[b.type]) daftar.appendChild(buat(b)); });
    if (!daftar.children.length) daftar.appendChild(buat({ type: 'text' }));
    rapikan();
    document.querySelectorAll('[data-tambah]').forEach(function (t) {
        t.onclick = function () { var b = buat({ type: t.dataset.tambah }); daftar.appendChild(b); rapikan(); fokus(b); };
    });

    // judul -> alamat otomatis (selama alamat belum diisi sendiri)
    var judul = document.getElementById('ar-judul'), slug = document.getElementById('ar-slug'), slugSendiri = !!slug.value;
    slug.oninput = function () { slugSendiri = !!slug.value; };
    judul.oninput = function () { if (!slugSendiri) slug.placeholder = judul.value.toLowerCase().normalize('NFKD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 180) || 'otomatis dari judul'; };

    var cv = document.getElementById('cv-file');
    cv.onchange = function () { if (!cv.files[0]) return; if (!cekFile(cv.files[0])) { cv.value = ''; return; } document.getElementById('cv-pv').innerHTML = '<img alt="">'; document.querySelector('#cv-pv img').src = URL.createObjectURL(cv.files[0]); };

    document.getElementById('form-artikel').addEventListener('submit', function (e) {
        var blok = [], total = 0, jumlah = 0;
        daftar.querySelectorAll('.blk').forEach(function (el) {
            var b = { uid: el.dataset.uid, type: el.dataset.type };
            if (b.type === 'text') { var ed = el.querySelector('.ap-ed'); if (ed && ed.apTulis) ed.apTulis(); b.html = el.querySelector('textarea').value; }
            el.querySelectorAll('[data-f]').forEach(function (i) { b[i.dataset.f] = i.type === 'checkbox' ? i.checked : i.value; });
            if (b.type === 'gallery') b.items = Array.prototype.map.call(el.querySelectorAll('.gl-item[data-src]'), function (g) { return { src: g.dataset.src }; });
            el.querySelectorAll('input[type=file]').forEach(function (f) { Array.prototype.forEach.call(f.files, function (x) { total += x.size; jumlah++; }); });
            blok.push(b);
        });
        if (cv.files[0]) { total += cv.files[0].size; jumlah++; }
        if (jumlah > BATAS.jumlah) { e.preventDefault(); alert('Terlalu banyak gambar baru sekaligus (' + jumlah + ', maks. ' + BATAS.jumlah + '). Simpan sebagian dulu, lalu tambahkan sisanya.'); return; }
        if (total > BATAS.post_kb * 1024 * 0.9) { e.preventDefault(); alert('Total ukuran gambar baru terlalu besar (' + (total / 1048576).toFixed(1) + ' MB). Simpan sebagian dulu, lalu tambahkan sisanya.'); return; }
        document.getElementById('blocks-json').value = JSON.stringify(blok);
    });
})();
</script>
@endpush
