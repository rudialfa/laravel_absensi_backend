/* Menggambar kartu dari JSON desain. Dipakai editor, pratinjau, dan cetak,
   jadi hasil cetak selalu sama dengan yang terlihat di editor. Satuan: mm. */
(function () {
  const NS = 'http://www.w3.org/2000/svg';
  const FONT = '"Segoe UI", "Helvetica Neue", Roboto, Arial, sans-serif';
  const QUIET = 4; // tepi putih wajib di sekeliling QR (modul)
  const ctx = document.createElement('canvas').getContext('2d');
  let uid = 0;

  function node(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }

  const color = (c, theme) => (c && c[0] === '$' ? theme[c.slice(1)] : c);

  /* Token {company.x} / {employee.x}. Bila semua data token kosong, teks tidak dicetak. */
  function fillText(text, data, labels) {
    let tokens = 0, filled = 0;
    const out = text.replace(/\{(company|employee)\.(\w+)\}/g, (m, g, k) => {
      tokens++;
      const v = data[g] && data[g][k];
      if (v) { filled++; return v; }
      return labels ? m : '';
    });
    return tokens && !filled && !labels ? '' : out.trim();
  }

  function measure(s, size, weight) {
    ctx.font = `${weight} 100px ${FONT}`;
    return (ctx.measureText(s).width / 100) * size;
  }

  function wrap(text, w, size, weight) {
    const lines = [];
    for (const para of text.split('\n')) {
      let cur = '';
      for (const word of para.split(/\s+/)) {
        const next = cur ? cur + ' ' + word : word;
        if (cur && measure(next, size, weight) > w) { lines.push(cur); cur = word; } else cur = next;
      }
      lines.push(cur);
    }
    return lines;
  }

  /* Nama panjang dikecilkan sampai 60%, setelah itu dipotong dengan "…". */
  function fit(text, e) {
    let size = e.size, lines;
    for (;;) {
      lines = wrap(text, e.w, size, e.weight);
      const ok = lines.length <= e.lines && lines.every((l) => measure(l, size, e.weight) <= e.w + 0.01);
      if (ok || size <= e.size * 0.6) break;
      size = Math.max(e.size * 0.6, size * 0.96);
    }
    const cut = lines.length > e.lines;
    lines = lines.slice(0, e.lines).map((l, i, a) => {
      let s = l, dots = cut && i === a.length - 1;
      while (s.length > 1 && measure(s + (dots ? '…' : ''), size, e.weight) > e.w + 0.01) { s = s.slice(0, -1); dots = true; }
      return s + (dots ? '…' : '');
    });
    return { size, lines };
  }

  function picture(g, e, href, meet) {
    const id = 'nc' + ++uid;
    const clip = node('clipPath', { id }, g);
    const r = Math.min(e.r || 0, e.w / 2, e.h / 2);
    node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: r }, clip);
    const img = node('image', {
      x: e.x, y: e.y, width: e.w, height: e.h, 'clip-path': `url(#${id})`,
      preserveAspectRatio: meet ? 'xMidYMid meet' : 'xMidYMid slice',
    }, g);
    img.setAttribute('href', href);
  }

  function initials(name) {
    return (name || '?').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
  }

  function drawQr(g, e, token) {
    const qr = window.qrcode(0, 'Q');
    qr.addData(token, 'Alphanumeric');
    qr.make();
    const n = qr.getModuleCount(), s = e.w / (n + QUIET * 2);
    node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, fill: '#ffffff' }, g);
    let d = '';
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) {
      let len = 1;
      while (c + len < n && qr.isDark(r, c + len)) len++;
      d += `M${(e.x + (c + QUIET) * s).toFixed(3)} ${(e.y + (r + QUIET) * s).toFixed(3)}h${(len * s).toFixed(3)}v${s.toFixed(3)}h${(-len * s).toFixed(3)}z`;
      c += len - 1;
    }
    node('path', { d, fill: '#000000', 'shape-rendering': 'crispEdges' }, g);
  }

  /* Kurva halus lewat semua titik (monotone cubic), tidak pernah keluar dari kotaknya.
     pts: [[x, y], ...] dengan nilai 0..1 terhadap lebar dan tinggi komponen. */
  function curvePath(e) {
    const p = e.pts.map(([x, y]) => [e.x + x * e.w, e.y + y * e.h]), n = p.length, f = (v) => v.toFixed(3);
    const dx = [], s = [], t = [];
    for (let i = 0; i < n - 1; i++) { dx[i] = p[i + 1][0] - p[i][0]; s[i] = (p[i + 1][1] - p[i][1]) / dx[i]; }
    for (let i = 1; i < n - 1; i++) {
      const m = (s[i - 1] * dx[i] + s[i] * dx[i - 1]) / (dx[i - 1] + dx[i]);
      t[i] = s[i - 1] * s[i] <= 0 ? 0 : Math.sign(s[i]) * Math.min(Math.abs(s[i - 1]), Math.abs(s[i]), Math.abs(m) / 2) * 2;
    }
    t[0] = n > 2 ? (3 * s[0] - t[1]) / 2 : s[0];
    t[n - 1] = n > 2 ? (3 * s[n - 2] - t[n - 2]) / 2 : s[0];
    let d = `M${f(p[0][0])} ${f(p[0][1])}`;
    for (let i = 0; i < n - 1; i++) {
      const k = dx[i] / 3;
      d += `C${f(p[i][0] + k)} ${f(p[i][1] + k * t[i])} ${f(p[i + 1][0] - k)} ${f(p[i + 1][1] - k * t[i + 1])} ${f(p[i + 1][0])} ${f(p[i + 1][1])}`;
    }
    if (e.mode === 'line') return d;
    const edge = f(e.mode === 'up' ? e.y : e.y + e.h);
    return d + `L${f(e.x + e.w)} ${edge}L${f(e.x)} ${edge}Z`;
  }

  function drawElement(g, e, design, data, labels) {
    const th = design.theme;
    if (e.t === 'rect') {
      node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: Math.min(e.r || 0, e.w / 2, e.h / 2), fill: color(e.fill, th), opacity: e.opacity }, g);
    } else if (e.t === 'ellipse') {
      node('ellipse', { cx: e.x + e.w / 2, cy: e.y + e.h / 2, rx: e.w / 2, ry: e.h / 2, fill: color(e.fill, th), opacity: e.opacity }, g);
    } else if (e.t === 'curve') {
      const c = color(e.fill, th), line = e.mode === 'line';
      node('path', { d: curvePath(e), fill: line ? 'none' : c, stroke: line ? c : 'none', 'stroke-width': e.thick, opacity: e.opacity }, g);
    } else if (e.t === 'text') {
      let text = fillText(e.text, data, labels);
      if (!text) return;
      if (e.upper) text = text.toUpperCase();
      const f = fit(text, e);
      const x = e.align === 'center' ? e.x + e.w / 2 : e.align === 'right' ? e.x + e.w : e.x;
      const t = node('text', {
        fill: color(e.fill, th), opacity: e.opacity, 'font-family': FONT, 'font-size': f.size, 'font-weight': e.weight,
        'text-anchor': { left: 'start', center: 'middle', right: 'end' }[e.align],
      }, g);
      f.lines.forEach((l, i) => { node('tspan', { x, y: e.y + e.size * 0.95 + i * f.size * 1.25 }, t).textContent = l; });
    } else if (e.t === 'photo') {
      const src = data.employee && data.employee.photo;
      if (src) return picture(g, e, src);
      const r = Math.min(e.r || 0, e.w / 2, e.h / 2);
      node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: r, fill: '#dfe4e2' }, g);
      const s = Math.min(e.w, e.h) * 0.36;
      node('text', { x: e.x + e.w / 2, y: e.y + e.h / 2 + s * 0.36, fill: '#6c7a75', 'font-family': FONT, 'font-size': s, 'font-weight': 600, 'text-anchor': 'middle' }, g)
        .textContent = initials(data.employee && data.employee.name);
    } else if (e.t === 'logo') {
      const src = data.company && data.company.logo;
      if (src) return picture(g, e, src, true);
      if (labels) {
        node('rect', { x: e.x, y: e.y, width: e.w, height: e.h, rx: 1, fill: '#ffffff', opacity: 0.85 }, g);
        node('text', { x: e.x + e.w / 2, y: e.y + e.h / 2 + 0.8, fill: '#44504c', 'font-family': FONT, 'font-size': 2.4, 'font-weight': 600, 'text-anchor': 'middle' }, g).textContent = 'LOGO';
      }
    } else if (e.t === 'image') {
      picture(g, e, e.src, true);
    } else if (e.t === 'qr') {
      drawQr(g, e, data.token);
    }
  }

  /** data = { company, employee, token }. opts.labels: tampilkan placeholder untuk data kosong. */
  function render(design, side, data, opts) {
    opts = opts || {};
    const s = design.sides[side];
    const svg = node('svg', { viewBox: `0 0 ${design.w} ${design.h}`, class: 'nc-card', role: 'img' });
    svg.setAttribute('aria-label', side === 'front' ? 'Kartu sisi depan' : 'Kartu sisi belakang');
    node('rect', { x: 0, y: 0, width: design.w, height: design.h, fill: color(s.bg, design.theme) }, svg);
    s.els.forEach((e, i) => drawElement(node('g', { 'data-i': i }, svg), e, design, data, opts.labels));
    return svg;
  }

  window.NameCard = { render, node, color };
})();