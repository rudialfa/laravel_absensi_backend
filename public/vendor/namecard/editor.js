/* Editor kartu. boot({ design, name, mode, sample, qrMin, save(name, design), upload(file) })
   mode: 'warna' (Gratis: warna saja), 'isi' (Basic: teks, warna, foto, logo; letak tetap), 'bebas' (Premium / superadmin). */
(function () {
  const $ = (s) => document.querySelector(s);
  const clone = (o) => JSON.parse(JSON.stringify(o));
  const r1 = (n) => Math.round(n * 10) / 10;
  const r3 = (n) => Math.round(n * 1000) / 1000;
  const NAMES = { rect: 'Kotak', ellipse: 'Lingkaran', curve: 'Lengkungan', text: 'Teks', photo: 'Foto karyawan', logo: 'Logo', image: 'Gambar', qr: 'QR code' };
  const CURVES = [
    ['Lengkung', () => [[0, 0.75], [0.5, 0.15], [1, 0.75]]],
    ['Cekung', () => [[0, 0.15], [0.5, 0.75], [1, 0.15]]],
    ['Gelombang', () => [[0, 0.45], [0.25, 0.15], [0.75, 0.75], [1, 0.45]]],
    ['Ombak', () => [0, 1, 2, 3, 4, 5, 6].map((i) => [r3(i / 6), i % 2 ? 0.2 : 0.65])],
    ['Miring', () => [[0, 0.85], [1, 0.15]]],
  ];
  const FIELDS = [
    ['Nama karyawan', '{employee.name}'], ['Jabatan', '{employee.position}'], ['Departemen', '{employee.department}'],
    ['ID karyawan', '{employee.code}'], ['Nama perusahaan', '{company.name}'], ['Alamat', '{company.address}'],
    ['Telepon', '{company.phone}'], ['Email', '{company.email}'], ['Website', '{company.website}'], ['Teks bebas', 'Tulis di sini'],
  ];

  window.NameCardEditor = function (o) {
    const mode = o.mode || (o.colorsOnly ? 'warna' : 'bebas'), free = mode === 'bebas';
    let d = clone(o.design), side = 'front', sel = -1, pt = -1, past = [], future = [], saved = JSON.stringify(d), savedName = o.name;
    const stage = $('#nc-stage'), panel = $('#nc-panel'), status = $('#nc-status'), nameInput = $('#nc-name');
    nameInput.value = o.name;
    const els = () => d.sides[side].els;
    const cur = () => els()[sel];
    const dirty = () => JSON.stringify(d) !== saved || nameInput.value !== savedName;
    const say = (t, bad) => { status.textContent = t; status.classList.toggle('bad', !!bad); };

    function snapshot() { past.push(JSON.stringify(d)); if (past.length > 80) past.shift(); future = []; }
    function change(fn) { snapshot(); fn(); draw(); drawPanel(); }
    function travel(from, to) {
      if (!from.length) return;
      to.push(JSON.stringify(d)); d = JSON.parse(from.pop()); sel = pt = -1; draw(); drawPanel();
    }

    /* ---- kanvas ---- */
    function draw(guides) {
      const svg = NameCard.render(d, side, o.sample, { labels: true });
      els().forEach((e, i) => {
        const hit = NameCard.node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, fill: 'transparent', 'data-hit': i }, svg.querySelector(`[data-i="${i}"]`));
        hit.style.cursor = mode === 'warna' ? 'default' : free ? 'move' : 'pointer';
      });
      const e = cur(), u = d.w / 100;
      if (e) {
        NameCard.node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, class: 'nc-sel' }, svg);
        if (free) [['nw', 0, 0], ['ne', 1, 0], ['sw', 0, 1], ['se', 1, 1]].forEach(([k, ax, ay]) => {
          const cx = Math.min(d.w - u, Math.max(u, e.x + e.w * ax)), cy = Math.min(d.h - u, Math.max(u, e.y + e.h * ay));
          NameCard.node('circle', { cx, cy, r: u * 4, fill: 'transparent', 'data-h': k, style: `cursor:${k}-resize` }, svg);
          NameCard.node('circle', { cx, cy, r: u * 1.5, class: 'nc-handle' }, svg);
        });
      }
      if (free && e && e.t === 'curve') e.pts.forEach(([px, py], i) => {
        const cx = Math.min(d.w - u, Math.max(u, e.x + px * e.w)), cy = Math.min(d.h - u, Math.max(u, e.y + py * e.h));
        NameCard.node('circle', { cx, cy, r: u * 4, fill: 'transparent', 'data-pt': i, style: 'cursor:grab' }, svg);
        NameCard.node('circle', { cx, cy, r: u * 1.9, class: 'nc-point' + (i === pt ? ' on' : '') }, svg);
      });
      (guides || []).forEach((g) => NameCard.node('line', { ...g, class: 'nc-guide' }, svg));
      svg.style.aspectRatio = `${d.w}/${d.h}`;
      svg.classList.toggle('wide', d.w > d.h);
      stage.replaceChildren(svg);
      $('#nc-undo').disabled = !past.length; $('#nc-redo').disabled = !future.length;
      say(dirty() ? 'Belum disimpan' : 'Tersimpan');
    }

    function keepQr(e) {
      if (e.t !== 'qr') return;
      e.w = e.h = r1(Math.min(Math.max(e.w, o.qrMin), d.w, d.h));
      e.x = r1(Math.min(Math.max(e.x, 0), d.w - e.w)); e.y = r1(Math.min(Math.max(e.y, 0), d.h - e.h));
    }

    function point(ev) {
      const b = stage.firstChild.getBoundingClientRect();
      return { x: ((ev.clientX - b.left) / b.width) * d.w, y: ((ev.clientY - b.top) / b.height) * d.h };
    }

    /* Tempel ke tepi dan tengah kartu. */
    function snap(e) {
      const g = [], t = 0.8;
      for (const [p, s, max] of [['x', 'w', d.w], ['y', 'h', d.h]]) {
        for (const [pos, line] of [[(max - e[s]) / 2, max / 2], [0, 0], [max - e[s], max]]) {
          if (Math.abs(e[p] - pos) < t) {
            e[p] = r1(pos);
            g.push(p === 'x' ? { x1: line, x2: line, y1: 0, y2: d.h } : { y1: line, y2: line, x1: 0, x2: d.w });
            break;
          }
        }
      }
      return g;
    }

    stage.addEventListener('pointerdown', (ev) => {
      if (mode === 'warna') return;
      const h = ev.target.getAttribute && ev.target.getAttribute('data-h');
      const hit = ev.target.getAttribute && ev.target.getAttribute('data-hit');
      const pk = ev.target.getAttribute && ev.target.getAttribute('data-pt');
      if (pk !== null) { pt = +pk; draw(); drawPanel(); }
      else if (!h && hit === null) { sel = pt = -1; draw(); drawPanel(); return; }
      else if (!h && sel !== +hit) { sel = +hit; pt = -1; draw(); drawPanel(); }
      ev.preventDefault();
      if (!free) return; // paket Basic: pilih saja, tidak bisa digeser
      const start = point(ev), orig = clone(cur()), before = JSON.stringify(d);
      let moved = false;
      const move = (m) => {
        const p = point(m), dx = p.x - start.x, dy = p.y - start.y;
        if (!moved && Math.hypot(dx, dy) < 0.3) return;
        moved = true;
        const e = cur(); let g = [];
        if (pk !== null) {
          // Titik ujung tetap di tepi; titik tengah tidak boleh melewati tetangganya.
          const i = +pk, last = e.pts.length - 1, px = orig.pts[i][0] + dx / orig.w;
          e.pts[i] = [
            i === 0 ? 0 : i === last ? 1 : r3(Math.min(e.pts[i + 1][0] - 0.04, Math.max(e.pts[i - 1][0] + 0.04, px))),
            r3(Math.min(1, Math.max(0, orig.pts[i][1] + dy / orig.h))),
          ];
        } else if (h) {
          let w = Math.max(1, orig.w + (h[1] === 'e' ? dx : -dx)), hh = Math.max(0.3, orig.h + (h[0] === 's' ? dy : -dy));
          if (e.t === 'qr') {
            const ox = h[1] === 'e' ? d.w - orig.x : orig.x + orig.w, oy = h[0] === 's' ? d.h - orig.y : orig.y + orig.h;
            w = hh = Math.min(Math.max(w, hh, o.qrMin), ox, oy);
          } else if (['photo', 'logo', 'image'].includes(e.t)) hh = (w * orig.h) / orig.w;
          e.w = r1(w); e.h = Math.max(0.3, r1(hh));
          if (h[1] === 'w') e.x = r1(orig.x + orig.w - e.w);
          if (h[0] === 'n') e.y = r1(orig.y + orig.h - e.h);
          if (e.t === 'text') e.lines = Math.min(8, Math.max(1, Math.floor(e.h / (e.size * 1.2))));
        } else {
          e.x = r1(orig.x + dx); e.y = r1(orig.y + dy); g = snap(e);
        }
        keepQr(e); draw(g);
      };
      const up = () => {
        removeEventListener('pointermove', move); removeEventListener('pointerup', up); removeEventListener('pointercancel', up);
        if (moved) { past.push(before); future = []; draw(); drawPanel(); }
      };
      addEventListener('pointermove', move); addEventListener('pointerup', up); addEventListener('pointercancel', up);
    });

    /* ---- panel properti ---- */
    function h(tag, props, ...kids) {
      const n = document.createElement(tag);
      for (const k in props || {}) k in n ? (n[k] = props[k]) : n.setAttribute(k, props[k]);
      n.append(...kids);
      return n;
    }
    const field = (label, input) => h('label', { className: 'f' }, h('span', {}, label), input);

    function number(label, key, min, max, step) {
      const e = cur();
      return field(label, h('input', { type: 'number', value: e[key], min, max, step: step || 0.5, onchange: (ev) => {
        const v = parseFloat(ev.target.value);
        if (isNaN(v)) return drawPanel();
        change(() => { e[key] = Math.min(max, Math.max(min, v)); if (e.t === 'qr' && key === 'w') e.h = e.w; keepQr(e); });
      } }));
    }

    /* Geser pemilih warna berkali-kali tetap dihitung satu langkah undo. */
    function picker(value, label, set) {
      let open = false;
      return h('input', { type: 'color', value, title: label, 'aria-label': label,
        oninput: (ev) => { if (!open) { snapshot(); open = true; } set(ev.target.value); draw(); },
        onchange: () => { open = false; drawPanel(); } });
    }

    function colors(label, obj, key) {
      const row = h('div', { className: 'sw' });
      for (const [k, t] of [['primary', 'Warna utama'], ['accent', 'Warna aksen'], ['text', 'Warna teks']]) {
        row.append(h('button', { type: 'button', title: t, 'aria-label': t, className: obj[key] === '$' + k ? 'on' : '', style: `background:${d.theme[k]}`, onclick: () => change(() => { obj[key] = '$' + k; }) }));
      }
      row.append(h('button', { type: 'button', title: 'Putih', 'aria-label': 'Putih', className: obj[key] === '#ffffff' ? 'on' : '', style: 'background:#ffffff', onclick: () => change(() => { obj[key] = '#ffffff'; }) }));
      row.append(picker(NameCard.color(obj[key], d.theme), 'Warna lain', (v) => { obj[key] = v; }));
      return h('div', { className: 'f' }, h('span', {}, label), row);
    }

    function drawPanel() {
      const e = cur(); panel.replaceChildren();
      if (!e) {
        const theme = h('div', { className: 'theme' });
        for (const [k, t] of [['primary', 'Utama'], ['accent', 'Aksen'], ['text', 'Teks']]) {
          theme.append(h('label', {}, picker(d.theme[k], t, (v) => { d.theme[k] = v; }), t));
        }
        panel.append(h('h2', {}, 'Warna kartu'), theme);
        if (mode === 'warna') return panel.append(h('p', { className: 'hint' }, 'Paket Gratis bisa mengganti warna. Paket Basic: ubah teks, foto, logo. Paket Premium: bebas desain.'));
        panel.append(colors('Latar sisi ini', d.sides[side], 'bg'),
          h('p', { className: 'hint' }, 'Klik komponen di kartu untuk mengubahnya.'));
        return;
      }
      panel.append(h('h2', {}, NAMES[e.t]));
      if (!free) return panelIsi(e);
      if (e.t === 'text') {
        panel.append(field('Isi', h('textarea', { rows: 3, maxLength: 300, value: e.text, onchange: (ev) => change(() => { e.text = ev.target.value; }) })),
          h('p', { className: 'hint' }, 'Bagian dalam {kurung} diganti data asli tiap karyawan.'));
        const pick = (key, opts) => {
          const s = h('select', { onchange: (ev) => change(() => { e[key] = key === 'weight' ? +ev.target.value : ev.target.value; }) });
          opts.forEach(([v, t]) => s.append(h('option', { value: v, selected: e[key] === v }, t)));
          return s;
        };
        panel.append(h('div', { className: 'two' }, number('Ukuran', 'size', 1.2, 20, 0.2), number('Maks. baris', 'lines', 1, 8, 1)),
          h('div', { className: 'two' }, field('Tebal', pick('weight', [[400, 'Biasa'], [600, 'Sedang'], [700, 'Tebal']])),
            field('Rata', pick('align', [['left', 'Kiri'], ['center', 'Tengah'], ['right', 'Kanan']]))));
      }
      if (e.t === 'curve') {
        const list = h('div', { className: 'acts' }), last = e.pts.length - 1;
        CURVES.forEach(([t, make]) => list.append(h('button', { type: 'button', onclick: () => change(() => { e.pts = make(); pt = -1; }) }, t)));
        const mode = h('select', { onchange: (ev) => change(() => { e.mode = ev.target.value; }) });
        [['down', 'Isi ke bawah'], ['up', 'Isi ke atas'], ['line', 'Garis saja']].forEach(([v, t]) => mode.append(h('option', { value: v, selected: e.mode === v }, t)));
        panel.append(h('p', { className: 'hint' }, 'Tarik titik biru di kartu untuk membentuk lengkungan.'),
          h('div', { className: 'f' }, h('span', {}, 'Bentuk awal'), list),
          h('div', { className: 'acts', style: 'margin-bottom:12px' },
            h('button', { type: 'button', disabled: e.pts.length >= 12, onclick: () => change(() => {
              // Titik baru di celah terlebar.
              let at = 1;
              for (let i = 1; i <= last; i++) if (e.pts[i][0] - e.pts[i - 1][0] > e.pts[at][0] - e.pts[at - 1][0] + 0.001) at = i;
              const a = e.pts[at - 1], b = e.pts[at];
              e.pts.splice(at, 0, [r3((a[0] + b[0]) / 2), r3((a[1] + b[1]) / 2)]); pt = at;
            }) }, 'Tambah titik'),
            h('button', { type: 'button', disabled: !(pt > 0 && pt < last), title: 'Pilih titik tengah dulu', onclick: () => change(() => { e.pts.splice(pt, 1); pt = -1; }) }, 'Hapus titik')),
          field('Gaya', mode));
        if (e.mode === 'line') panel.append(number('Tebal garis (mm)', 'thick', 0.2, 10, 0.2));
      }
      if ('fill' in e) panel.append(colors('Warna', e, 'fill'));
      if ('r' in e) panel.append(number('Sudut bulat (mm)', 'r', 0, 100));
      if (e.t === 'qr') panel.append(h('p', { className: 'hint' }, `QR selalu hitam di atas putih dan minimal ${o.qrMin} mm, supaya terbaca kamera absensi.`));
      const min = e.t === 'qr' ? o.qrMin : 0.3;
      panel.append(h('div', { className: 'two' }, number('Posisi X', 'x', -200, 200), number('Posisi Y', 'y', -200, 200)),
        e.t === 'qr' ? number('Ukuran (mm)', 'w', min, 60) : h('div', { className: 'two' }, number('Lebar', 'w', min, 300), number('Tinggi', 'h', min, 300)));
      const swap = (to) => change(() => { const [x] = els().splice(sel, 1); els().splice(to, 0, x); sel = to; });
      const acts = h('div', { className: 'acts' },
        h('button', { type: 'button', disabled: sel === els().length - 1, onclick: () => swap(sel + 1) }, 'Ke depan'),
        h('button', { type: 'button', disabled: sel === 0, onclick: () => swap(sel - 1) }, 'Ke belakang'));
      if (e.t !== 'qr') acts.append(h('button', { type: 'button', onclick: duplicate }, 'Gandakan'));
      acts.append(h('button', { type: 'button', className: 'danger', onclick: remove }, 'Hapus'));
      panel.append(acts);
    }

    /* Paket Basic: isi & warna komponen yang dipilih. Letak, ukuran kotak, dan susunan tetap. */
    function panelIsi(e) {
      const pick = (key, opts) => {
        const s = h('select', { onchange: (ev) => change(() => { e[key] = key === 'weight' ? +ev.target.value : ev.target.value; }) });
        opts.forEach(([v, t]) => s.append(h('option', { value: v, selected: e[key] === v }, t)));
        return s;
      };
      if (e.t === 'text') {
        panel.append(field('Isi', h('textarea', { rows: 3, maxLength: 300, value: e.text, onchange: (ev) => change(() => { e.text = ev.target.value; }) })),
          h('p', { className: 'hint' }, 'Bagian dalam {kurung} diganti data asli tiap karyawan.'),
          number('Ukuran huruf', 'size', 1.2, 20, 0.2),
          h('div', { className: 'two' }, field('Tebal', pick('weight', [[400, 'Biasa'], [600, 'Sedang'], [700, 'Tebal']])),
            field('Rata', pick('align', [['left', 'Kiri'], ['center', 'Tengah'], ['right', 'Kanan']]))));
      }
      if ('fill' in e) panel.append(colors('Warna', e, 'fill'));
      if (e.t === 'photo') panel.append(h('p', { className: 'hint' }, 'Foto diambil otomatis dari profil tiap karyawan.'), number('Sudut bulat (mm)', 'r', 0, 100));
      if (e.t === 'image') panel.append(number('Sudut bulat (mm)', 'r', 0, 100));
      if (e.t === 'logo' || e.t === 'image') {
        if (e.t === 'logo') panel.append(h('p', { className: 'hint' }, 'Logo diambil dari profil perusahaan. Bisa diganti gambar sendiri.'));
        const input = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', hidden: true, onchange: async (ev) => {
          const file = ev.target.files[0]; ev.target.value = '';
          if (!file) return;
          try {
            say('Mengunggah gambar…');
            const src = await o.upload(file), i = sel;
            change(() => { const x = els()[i]; els()[i] = { t: 'image', x: x.x, y: x.y, w: x.w, h: x.h, r: x.r || 0, src }; });
            say('Gambar diganti. Jangan lupa simpan.');
          } catch (err) { say(err.message, true); }
        } });
        panel.append(input, h('div', { className: 'acts' }, h('button', { type: 'button', onclick: () => input.click() }, e.t === 'logo' ? 'Ganti dengan gambar' : 'Ganti gambar')));
      }
      if (e.t === 'qr') panel.append(h('p', { className: 'hint' }, `QR selalu hitam di atas putih dan minimal ${o.qrMin} mm, supaya terbaca scanner absensi.`));
      if (['rect', 'ellipse', 'curve'].includes(e.t) && !('fill' in e)) panel.append(h('p', { className: 'hint' }, 'Komponen ini tidak bisa diubah di paket Basic.'));
    }

    function add(e) { change(() => { els().push(e); sel = els().length - 1; pt = -1; }); }
    function duplicate() { const e = clone(cur()); e.x += 2; e.y += 2; add(e); }
    function remove() {
      if (!cur()) return;
      const qrs = [...d.sides.front.els, ...d.sides.back.els].filter((x) => x.t === 'qr').length;
      if (cur().t === 'qr' && qrs === 1) return say('QR code wajib ada di kartu. Geser atau tambah QR lain dulu.', true);
      change(() => { els().splice(sel, 1); sel = pt = -1; });
    }

    const add$ = $('#nc-add');
    FIELDS.forEach(([label, text]) => add$.append(h('button', { type: 'button', onclick: () => {
      const size = text === '{employee.name}' ? 4.2 : 2.8, lines = text === '{company.address}' ? 3 : 1;
      add({ t: 'text', x: 4, y: r1(d.h / 2), w: r1(d.w - 8), h: r1(size * 1.25 * lines), text, size, weight: 400, align: 'center', lines, upper: false, fill: '$text', opacity: 1 });
    } }, label)));
    const cx = (w) => r1((d.w - w) / 2), cy = (x) => r1((d.h - x) / 2);
    const shapes = {
      photo: () => ({ t: 'photo', x: cx(20), y: cy(25), w: 20, h: 25, r: 1.5 }),
      logo: () => ({ t: 'logo', x: cx(12), y: cy(12), w: 12, h: 12 }),
      qr: () => ({ t: 'qr', x: cx(o.qrMin), y: cy(o.qrMin), w: o.qrMin, h: o.qrMin }),
      rect: () => ({ t: 'rect', x: cx(20), y: cy(10), w: 20, h: 10, r: 0, fill: '$primary', opacity: 1 }),
      ellipse: () => ({ t: 'ellipse', x: cx(16), y: cy(16), w: 16, h: 16, fill: '$accent', opacity: 1 }),
    };
    // Lengkungan baru ditaruh paling belakang supaya tidak menutupi QR dan teks.
    $('#nc-shapes').append(h('button', { type: 'button', onclick: () => change(() => {
      const hh = r1(d.h * 0.16);
      els().unshift({ t: 'curve', x: 0, y: r1(d.h - hh), w: d.w, h: hh, pts: CURVES[2][1](), mode: 'down', thick: 1, fill: '$accent', opacity: 1 });
      sel = 0; pt = -1;
    }) }, NAMES.curve));
    for (const k in shapes) $('#nc-shapes').append(h('button', { type: 'button', onclick: () => add(shapes[k]()) }, NAMES[k]));
    $('#nc-file').onchange = async (ev) => {
      const file = ev.target.files[0]; ev.target.value = '';
      if (!file) return;
      try {
        say('Mengunggah gambar…');
        const src = await o.upload(file);
        const im = new Image();
        im.onload = () => { const k = im.naturalHeight / im.naturalWidth; add({ t: 'image', x: cx(20), y: cy(20 * k), w: 20, h: Math.max(0.3, r1(20 * k)), r: 0, src }); };
        im.onerror = () => say('Gambar tidak bisa dibuka.', true);
        im.src = src;
      } catch (err) { say(err.message, true); }
    };

    document.querySelectorAll('[data-side]').forEach((b) => { b.onclick = () => {
      side = b.dataset.side; sel = pt = -1;
      document.querySelectorAll('[data-side]').forEach((x) => x.setAttribute('aria-pressed', x === b));
      draw(); drawPanel();
    }; });
    $('#nc-undo').onclick = () => travel(past, future);
    $('#nc-redo').onclick = () => travel(future, past);
    nameInput.oninput = () => say(dirty() ? 'Belum disimpan' : 'Tersimpan');

    async function save() {
      const btn = $('#nc-save'), body = JSON.stringify(d), name = nameInput.value.trim();
      if (!name) { say('Nama desain belum diisi.', true); return false; }
      btn.disabled = true; say('Menyimpan…');
      try {
        const res = await o.save(name, JSON.parse(body));
        // Server bisa merapikan desain (mis. paket Gratis/Basic hanya menyimpan bagian yang boleh diubah).
        if (res && res.design) { d = res.design; sel = pt = -1; draw(); drawPanel(); }
        saved = JSON.stringify(d); savedName = nameInput.value = name; say(dirty() ? 'Belum disimpan' : 'Tersimpan'); return true; }
      catch (err) { say(err.message, true); return false; }
      finally { btn.disabled = false; }
    }
    $('#nc-save').onclick = save;
    const print = $('#nc-print');
    if (print) print.onclick = async (ev) => { ev.preventDefault(); if (!dirty() || await save()) location.href = print.href; };

    addEventListener('keydown', (ev) => {
      const k = ev.key.toLowerCase(), mod = ev.ctrlKey || ev.metaKey;
      if (mod && k === 's') { ev.preventDefault(); return save(); }
      if (ev.target.closest('input,textarea,select')) return;
      if (mod && k === 'z') { ev.preventDefault(); return ev.shiftKey ? travel(future, past) : travel(past, future); }
      if (mod && k === 'y') { ev.preventDefault(); return travel(future, past); }
      const e = cur(); if (!e) return;
      if (k === 'escape') { sel = pt = -1; draw(); return drawPanel(); }
      if (!free) return;
      if (k === 'delete' || k === 'backspace') { ev.preventDefault(); return remove(); }
      if (k === 'escape') { sel = pt = -1; draw(); return drawPanel(); }
      const step = ev.shiftKey ? 2 : 0.5, a = { arrowleft: [-step, 0], arrowright: [step, 0], arrowup: [0, -step], arrowdown: [0, step] }[k];
      if (a) { ev.preventDefault(); change(() => { e.x = r1(e.x + a[0]); e.y = r1(e.y + a[1]); keepQr(e); }); }
    });
    addEventListener('beforeunload', (ev) => { if (o.warn !== false && dirty()) ev.preventDefault(); });

    draw(); drawPanel();
    return { design: () => clone(d) };
  };
})();