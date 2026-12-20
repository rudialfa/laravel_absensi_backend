<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Kios absen scan</title>
  <style>
    *{box-sizing:border-box}html,body{height:100%}
    body{margin:0;font:18px/1.4 "Segoe UI",Roboto,Arial,sans-serif;background:#10231e;color:#f2f6f4;display:grid;grid-template-rows:auto 1fr auto}
    header{display:flex;justify-content:space-between;align-items:center;padding:14px 24px;background:#0b1a16}
    header b{font-size:20px}#jam{font-size:28px;font-variant-numeric:tabular-nums}
    main{display:grid;place-items:center;padding:24px;text-align:center}
    .kartu{width:min(720px,94vw);border-radius:18px;padding:36px 28px;background:#173a31;transition:background .2s}
    .kartu.masuk,.kartu.pulang{background:#11734f}.kartu.ulang{background:#8a6514}.kartu.ditolak{background:#8f2622}.kartu.antre{background:#3c4a8a}
    .kartu h1{margin:0 0 6px;font-size:44px;line-height:1.15}.kartu p{margin:6px 0 0;font-size:24px}.kecil{font-size:16px!important;opacity:.85}
    footer{display:flex;justify-content:space-between;gap:12px;padding:10px 24px;font-size:14px;color:#b8c9c2;background:#0b1a16}
    #scan{position:fixed;left:-9999px;top:0;opacity:0}
    #kamera{position:fixed;right:16px;bottom:52px;width:200px;border-radius:10px;border:2px solid #2b5c4f;background:#000;display:none}
    form.setel{display:grid;gap:12px;width:min(560px,94vw);text-align:left}
    form.setel input{font:inherit;padding:12px;border-radius:8px;border:1px solid #2b5c4f;background:#fff;color:#111}
    form.setel button,.tombol{font:inherit;padding:12px 18px;border-radius:8px;border:0;background:#2fb38a;color:#06231a;font-weight:700;cursor:pointer}
    .tombol{background:transparent;color:#b8c9c2;border:1px solid #2b5c4f;padding:4px 10px;font-size:13px;font-weight:400}
  </style>
</head>
<body>
<header><b id="judul">Absen scan kartu</b><span id="jam">--:--</span></header>
<main id="isi">
  <div class="kartu" id="kartu"><h1>Memuat…</h1></div>
</main>
<footer><span id="status">Menghubungkan…</span><span><span id="antre"></span> <button class="tombol" id="ganti" type="button">Ganti kunci</button></span></footer>
<input id="scan" autocomplete="off" aria-label="Hasil scan">
<video id="kamera" autoplay muted playsinline></video>
<script>
(function () {
  const API = @json(url('/api/company/scan/v1'));
  const K_KEY = 'absenpintar.scan.key', K_Q = 'absenpintar.scan.queue';
  const $ = (id) => document.getElementById(id);
  const simpan = { get: (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } },
                   set: (k, v) => { try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k, v); } catch (e) {} } };
  let kunci = null, fotoAktif = false, video = $('kamera'), timer = null, sibuk = false;

  const m = location.hash.match(/k=([A-Za-z0-9_]+)/);
  if (m) { simpan.set(K_KEY, m[1]); history.replaceState(null, '', location.pathname); }
  kunci = simpan.get(K_KEY);

  function antrean() { try { return JSON.parse(simpan.get(K_Q) || '[]'); } catch (e) { return []; } }
  function setAntrean(a) { simpan.set(K_Q, a.length ? JSON.stringify(a.slice(-500)) : null); $('antre').textContent = a.length ? a.length + ' scan menunggu dikirim' : ''; }

  function tampil(kelas, judul, teks, kecil) {
    const k = $('kartu'); k.className = 'kartu ' + (kelas || '');
    k.replaceChildren();
    const h = document.createElement('h1'); h.textContent = judul; k.append(h);
    if (teks) { const p = document.createElement('p'); p.textContent = teks; k.append(p); }
    if (kecil) { const p = document.createElement('p'); p.className = 'kecil'; p.textContent = kecil; k.append(p); }
    clearTimeout(timer);
    if (kelas) timer = setTimeout(siap, 5000);
  }
  function siap() { tampil('', 'Silakan scan kartu', 'Arahkan QR kartu nama ke scanner'); fokus(); }
  function fokus() { const s = $('scan'); if (kunci && document.activeElement !== s) s.focus(); }

  function bunyi(baik) {
    try {
      const a = new (window.AudioContext || window.webkitAudioContext)(), o = a.createOscillator(), g = a.createGain();
      o.frequency.value = baik ? 880 : 220; g.gain.value = 0.12; o.connect(g); g.connect(a.destination); o.start(); o.stop(a.currentTime + (baik ? 0.15 : 0.4));
    } catch (e) {}
  }

  async function panggil(path, cara, isi) {
    const r = await fetch(API + path, { method: cara, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Station-Key': kunci }, body: isi ? JSON.stringify(isi) : undefined });
    let j = {}; try { j = await r.json(); } catch (e) {}
    return { kode: r.status, data: j };
  }

  function minta() {
    kunci = null; clearTimeout(timer);
    $('kartu').className = 'kartu';
    const f = document.createElement('form'); f.className = 'setel';
    f.innerHTML = '<h1 style="margin:0">Pasang kios</h1><label>Tempel kunci stasiun dari halaman Absen scan (HR):</label>';
    const i = document.createElement('input'); i.required = true; i.placeholder = 'scn_…'; i.autocomplete = 'off';
    const b = document.createElement('button'); b.textContent = 'Simpan';
    f.append(i, b);
    f.onsubmit = (e) => { e.preventDefault(); kunci = i.value.trim(); simpan.set(K_KEY, kunci); mulai(); };
    $('kartu').replaceChildren(f); i.focus();
  }

  async function ping() {
    try {
      const r = await panggil('/ping', 'GET');
      if (r.kode === 401) { simpan.set(K_KEY, null); minta(); $('status').textContent = 'Kunci tidak berlaku.'; return false; }
      if (r.kode !== 200) { $('status').textContent = 'Server menjawab ' + r.kode; return true; }
      const d = r.data;
      $('judul').textContent = (d.company || 'Absen scan') + ' — ' + (d.station ? d.station.name : '');
      $('status').textContent = d.accepting ? 'Terhubung. ' + d.message : 'TIDAK MENERIMA SCAN: ' + d.message;
      if (d.settings && d.settings.kiosk_photo && !fotoAktif) kamera();
      return true;
    } catch (e) { $('status').textContent = 'Offline — scan disimpan dan dikirim otomatis saat online.'; return true; }
  }

  async function kamera() {
    fotoAktif = true;
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { $('status').textContent += ' (Kamera tidak tersedia: buka lewat https.)'; return; }
    try { video.srcObject = await navigator.mediaDevices.getUserMedia({ video: { width: 640, height: 480 }, audio: false }); video.style.display = 'block'; }
    catch (e) { $('status').textContent += ' (Izin kamera ditolak.)'; }
  }
  function foto() {
    if (!fotoAktif || !video.videoWidth) return null;
    const c = document.createElement('canvas'); c.width = 320; c.height = Math.round(320 * video.videoHeight / video.videoWidth);
    c.getContext('2d').drawImage(video, 0, 0, c.width, c.height);
    return c.toDataURL('image/jpeg', 0.7);
  }

  async function kirim(qr) {
    if (sibuk) return; sibuk = true;
    const item = { qr, scanned_at: new Date().toISOString(), client_ref: Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10) };
    tampil('', 'Memproses…', '');
    try {
      const r = await panggil('/scan', 'POST', Object.assign({ photo: foto() }, item));
      if (r.kode === 401) { simpan.set(K_KEY, null); minta(); return; }
      if (r.kode === 429) { tampil('ulang', 'Tunggu sebentar', 'Terlalu banyak scan. Coba lagi beberapa detik.'); bunyi(false); return; }
      if (r.kode >= 500 || r.kode === 0) throw new Error('server');
      if (r.kode !== 200) { tampil('ditolak', 'Scan tidak terbaca', 'Ulangi scan kartu.'); bunyi(false); return; }
      const d = r.data, nama = d.employee ? d.employee.name : '';
      tampil(d.result, nama || (d.ok ? 'Berhasil' : 'Ditolak'), d.message, d.employee && d.employee.position ? d.employee.position : '');
      bunyi(d.result === 'masuk' || d.result === 'pulang');
    } catch (e) {
      const a = antrean(); a.push(item); setAntrean(a);
      tampil('antre', 'Tersimpan', 'Koneksi terputus. Absen dikirim otomatis saat online.'); bunyi(true);
    } finally { sibuk = false; }
  }

  async function kirimAntrean() {
    const a = antrean(); if (!a.length || !kunci) return;
    try {
      const r = await panggil('/batch', 'POST', { scans: a.slice(0, 100) });
      if (r.kode === 200) { setAntrean(antrean().slice(Math.min(100, a.length))); }
      else if (r.kode === 422) { setAntrean(antrean().slice(1)); } // data rusak: buang yang terdepan
    } catch (e) {}
  }

  $('scan').addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const v = e.target.value.trim(); e.target.value = '';
    if (v) kirim(v);
  });
  document.addEventListener('click', fokus);
  setInterval(fokus, 1500);
  $('ganti').onclick = () => { if (confirm('Hapus kunci kios ini dan masukkan kunci lain?')) { simpan.set(K_KEY, null); minta(); } };
  setInterval(() => { const d = new Date(); $('jam').textContent = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }, 1000);

  async function mulai() {
    if (!kunci) return minta();
    if (await ping() && kunci) { siap(); setAntrean(antrean()); }
  }
  setInterval(() => { if (kunci) ping(); }, 60000);
  setInterval(kirimAntrean, 30000);
  mulai();
})();
</script>
</body>
</html>
