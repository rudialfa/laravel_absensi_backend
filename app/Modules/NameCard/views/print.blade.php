<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Cetak {{ $design->name }}</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
  <style id="page"></style>
</head>
<body class="nc">
<div class="nc-pr">
  <aside>
    <p><a class="btn" href="{{ route('namecard.index') }}">Kembali</a></p>
    <h1>Cetak kartu</h1>
    <p class="hint">Di dialog cetak pilih skala 100%. Untuk file, pilih "Simpan sebagai PDF".</p>
    <label class="f"><span>Format</span>
      <select id="mode"><option value="a4">Kertas A4, beberapa kartu</option><option value="one">Satu kartu per halaman (printer ID card)</option></select></label>
    <p class="nc-row"><button class="main" id="go">Cetak</button><button id="all">Pilih semua</button><button id="none">Kosongkan</button></p>
    <div id="emps"></div>
    <p id="msg" role="status"></p>
  </aside>
  <main id="out"></main>
</div>
<script src="{{ asset('vendor/namecard/qrcode.js') }}"></script>
<script src="{{ asset('vendor/namecard/render.js') }}"></script>
<script src="{{ asset('vendor/namecard/print.js') }}"></script>
<script>
  NameCardPrint({
    design: @json($design->design), company: @json($company), employees: @json($employees),
    replaceQr: async (id) => {
      const res = await fetch(@json(route("namecard.replace-qr", 0)).replace("/0/", `/${id}/`), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) } });
      if (!res.ok) throw new Error('QR gagal diganti. Coba lagi.');
      return (await res.json()).data.token;
    },
  });
</script>
</body>
</html>