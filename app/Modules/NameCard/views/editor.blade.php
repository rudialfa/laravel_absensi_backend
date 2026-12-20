<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Edit {{ $title }}</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_editor')
<script src="{{ asset('vendor/namecard/qrcode.js') }}"></script>
<script src="{{ asset('vendor/namecard/render.js') }}"></script>
<script src="{{ asset('vendor/namecard/editor.js') }}"></script>
<script>
  async function send(url, method, body) {
    const json = !(body instanceof FormData);
    const res = await fetch(url, {
      method, body: json ? JSON.stringify(body) : body,
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()), ...(json ? { 'Content-Type': 'application/json' } : {}) },
    });
    const out = await res.json().catch(() => ({}));
    if (res.status === 419 || res.status === 401) throw new Error('Sesi habis. Login ulang di tab lain, lalu simpan lagi.');
    if (!res.ok) throw new Error(out.errors ? Object.values(out.errors)[0][0] : (out.message || 'Gagal. Coba lagi.'));
    return out.data;
  }
  NameCardEditor({
    design: @json($design), name: @json($title), mode: @json($mode), sample: @json($sample), qrMin: @json(config('namecard.qr_min_mm')),
    save: (name, design) => send(@json($urls['save']), 'PUT', { name, design }),
    upload: async (file) => { const f = new FormData(); f.append('image', file); return (await send(@json($urls['upload']), 'POST', f)).url; },
  });
</script>
</body>
</html>
