/* Halaman cetak. Sisi belakang dicerminkan per baris supaya pas saat cetak bolak-balik. */
window.NameCardPrint = function (o) {
  const $ = (s) => document.querySelector(s), d = o.design;
  const picked = new Set(o.employees.map((e) => e.id));
  const cols = Math.floor((206 + 4) / (d.w + 4)), rows = Math.floor((292 + 4) / (d.h + 4)), per = cols * rows;

  function sheet(cls, list, side, columns) {
    const s = document.createElement('div');
    s.className = 'nc-sheet ' + cls;
    s.style.gridTemplateColumns = `repeat(${columns}, ${d.w}mm)`;
    list.forEach((e) => {
      const c = document.createElement('div');
      c.className = e ? 'nc-cell' : ''; c.style.width = d.w + 'mm'; c.style.height = d.h + 'mm';
      if (e) c.append(NameCard.render(d, side, { company: o.company, employee: e, token: e.token }));
      s.append(c);
    });
    $('#out').append(s);
  }

  function draw() {
    const list = o.employees.filter((e) => picked.has(e.id)), one = $('#mode').value === 'one';
    $('#out').replaceChildren();
    $('#page').textContent = one ? `@page{size:${d.w}mm ${d.h}mm;margin:0}` : '@page{size:A4 portrait;margin:0}';
    if (one) list.forEach((e) => { sheet('one', [e], 'front', 1); sheet('one', [e], 'back', 1); });
    else for (let i = 0; i < list.length; i += per) {
      const page = list.slice(i, i + per);
      while (page.length % cols) page.push(null);
      const back = [];
      for (let r = 0; r < page.length; r += cols) back.push(...page.slice(r, r + cols).reverse());
      sheet('a4', page, 'front', cols); sheet('a4', back, 'back', cols);
    }
    $('#go').disabled = !list.length; $('#go').textContent = `Cetak ${list.length} kartu`;
  }

  function names() {
    $('#emps').replaceChildren(...o.employees.map((e) => {
      const row = document.createElement('div'), label = document.createElement('label'), box = document.createElement('input'), b = document.createElement('button');
      row.className = 'nc-emp'; box.type = 'checkbox'; box.checked = picked.has(e.id);
      box.onchange = () => { box.checked ? picked.add(e.id) : picked.delete(e.id); draw(); };
      label.append(box, e.name || '(tanpa nama)');
      b.textContent = 'Ganti QR'; b.title = 'Untuk kartu hilang: QR lama langsung tidak berlaku';
      b.onclick = async () => {
        if (!confirm(`Ganti QR ${e.name}? Kartu lama langsung tidak bisa dipakai absen.`)) return;
        b.disabled = true;
        try { e.token = await o.replaceQr(e.id); $('#msg').textContent = `QR ${e.name} sudah diganti. Cetak ulang kartunya.`; draw(); }
        catch (err) { $('#msg').textContent = err.message; }
        b.disabled = false;
      };
      row.append(label, b); return row;
    }));
    if (!o.employees.length) $('#emps').textContent = 'Belum ada karyawan.';
  }

  $('#mode').onchange = draw;
  $('#all').onclick = () => { o.employees.forEach((e) => picked.add(e.id)); names(); draw(); };
  $('#none').onclick = () => { picked.clear(); names(); draw(); };
  $('#go').onclick = async () => {
    // Tunggu foto dan logo selesai dimuat supaya tidak tercetak kosong.
    const urls = [...new Set([...document.querySelectorAll('#out image')].map((i) => i.getAttribute('href')))];
    const bad = (await Promise.all(urls.map((u) => new Promise((r) => { const i = new Image(); i.onload = () => r(0); i.onerror = () => r(1); i.src = u; })))).reduce((a, b) => a + b, 0);
    if (bad && !confirm(`${bad} foto/logo gagal dimuat. Tetap cetak?`)) return;
    window.print();
  };
  names(); draw();
};