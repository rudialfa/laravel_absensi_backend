@php($pesan = ['warna' => 'Paket Gratis: Anda bisa mengganti warna kartu.', 'isi' => 'Paket Basic: klik komponen di kartu untuk mengubah teks, warna, foto, atau mengganti logo dengan gambar. Letak komponen tetap.', 'bebas' => null][$mode])
<div class="nc-ed{{ $mode === 'bebas' ? '' : ' lite' }}">
  <header class="nc-bar">
    <a class="btn" href="{{ $urls['back'] }}">Kembali</a>
    <input id="nc-name" aria-label="Nama desain" maxlength="100">
    <button type="button" data-side="front" aria-pressed="true">Depan</button>
    <button type="button" data-side="back" aria-pressed="false">Belakang</button>
    <button type="button" id="nc-undo">Urungkan</button>
    <button type="button" id="nc-redo">Ulangi</button>
    <span id="nc-status" role="status"></span>
    @if ($urls['print'])<a class="btn" id="nc-print" href="{{ $urls['print'] }}">Cetak</a>@endif
    <button type="button" class="main" id="nc-save">Simpan</button>
  </header>
  <aside class="nc-side">
    <h2>Tambah komponen</h2>
    <div class="nc-list" id="nc-shapes"></div>
    <div class="nc-list"><label class="btn">Unggah gambar<input type="file" id="nc-file" accept="image/png,image/jpeg,image/webp"></label></div>
    <h2>Tambah teks</h2>
    <div class="nc-list" id="nc-add"></div>
  </aside>
  <div id="nc-stage"></div>
  <aside class="nc-side" id="nc-panel"></aside>
</div>
@if ($pesan)
  <p class="nc-mode">{{ $pesan }} @if (! empty($urls['packages']))<a href="{{ $urls['packages'] }}">Lihat paket</a>@endif</p>
@endif
