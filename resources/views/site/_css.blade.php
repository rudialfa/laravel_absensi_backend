<style>
/* B3: gaya website publik. Warna dari Identitas Aplikasi (variabel --brand-* dari partials.brand-head). */
.ws{--pm:var(--brand-primary,#1E40AF);--pd:var(--brand-primary-dark,#0E2D6B);--pt:var(--brand-primary-mid,#0E5CA9);--ak:var(--brand-accent,#60A5FA);
  --hj:var(--brand-pesantren,#1D9E75);--hjd:var(--brand-pesantren-dark,#0F6E56);--tint:var(--brand-tint,#EEF2FF);--rgb:var(--brand-primary-rgb,30,64,175);
  --bg:#F5F7FB;--kartu:#fff;--garis:#E5EAF3;--teks:#0F172A;--teks2:#5B6B82;--redup:#94A3B8;--sukses:#16A34A;
  --r:18px;--bayang:0 12px 32px -14px rgba(15,23,42,.22);
  margin:0;font-family:"Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--teks);background:var(--bg);line-height:1.65;-webkit-font-smoothing:antialiased}
.ws *{box-sizing:border-box}
.ws a{color:inherit;text-decoration:none}
.ws img{max-width:100%;height:auto}
.ws h1,.ws h2,.ws h3,.ws h4{margin:0;line-height:1.2;letter-spacing:-.02em;color:inherit}
.ws p{margin:0}
html{scroll-behavior:smooth}
.ws-wrap{max-width:1180px;margin:0 auto;padding:0 22px}
.ws .ik{width:20px;height:20px;flex:none}
.ws-lewati{position:absolute;left:-999px;top:0;background:#fff;padding:8px 12px;z-index:100}
.ws-lewati:focus{left:8px}

/* tombol */
.ws-btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:12px 20px;border-radius:12px;font-weight:700;font-size:15px;border:1.5px solid transparent;transition:transform .15s,box-shadow .2s,background .2s,color .2s;white-space:nowrap;cursor:pointer;font-family:inherit;line-height:1.2}
.ws-btn:hover{transform:translateY(-1px)}
.ws-btn .ik{width:18px;height:18px}
.ws .ws-btn-utama{background:var(--pm);color:#fff;box-shadow:0 10px 22px -12px rgba(var(--rgb),.9)}
.ws .ws-btn-utama:hover{background:var(--pt);color:#fff}
.ws .ws-btn-terang{background:#fff;color:var(--pd);box-shadow:0 10px 24px -12px rgba(0,0,0,.45)}
.ws .ws-btn-hantu{border-color:rgba(255,255,255,.4);color:#fff}
.ws .ws-btn-hantu:hover{background:rgba(255,255,255,.1);color:#fff}
.ws .ws-btn-garis{border-color:#CFD8EA;color:var(--pm);background:#fff}
.ws .ws-btn-garis:hover{border-color:var(--pm)}
.ws .ws-btn-wa{background:#25D366;color:#fff}
.ws .ws-btn-wa:hover{background:#1EBE5B;color:#fff}

/* kepala */
.ws-head{position:sticky;top:0;z-index:60;background:var(--pd);transition:box-shadow .2s,background .2s}
.ws-head.padat{box-shadow:0 8px 24px -12px rgba(0,0,0,.5)}
.ws-nav{display:flex;align-items:center;gap:22px;height:68px}
/* B3b: aturan .ws img {height:auto} & .ws a {color:inherit} lebih kuat, jadi logo & nama merek diberi awalan .ws */
.ws .ws-merek{display:flex;align-items:center;gap:10px;color:#fff;font-weight:800;font-size:18px;letter-spacing:-.01em;flex:none}
.ws .ws-merek.gelap{color:var(--teks)}
.ws .ws-logo{height:34px;width:auto;max-width:150px;max-height:34px;object-fit:contain;flex:none}
.ws-menu{display:flex;align-items:center;gap:4px;margin-left:auto}
.ws-menu > a,.ws-turun > button{color:rgba(255,255,255,.82);font-weight:600;font-size:14.5px;padding:8px 12px;border-radius:9px;background:none;border:0;cursor:pointer;font-family:inherit}
.ws-menu > a:hover,.ws-turun > button:hover,.ws-menu > a.on,.ws-turun > button.on{color:#fff;background:rgba(255,255,255,.1)}
.ws-turun{position:relative}
.ws-turun-isi{position:absolute;top:calc(100% + 8px);left:-10px;background:#fff;border-radius:14px;box-shadow:var(--bayang);padding:8px;min-width:240px;display:none}
.ws-turun:hover .ws-turun-isi,.ws-turun.buka .ws-turun-isi{display:block}
.ws-turun:before{content:"";position:absolute;left:0;right:0;top:100%;height:10px}
.ws-turun-isi a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;color:var(--teks);font-weight:600;font-size:14.5px}
.ws-turun-isi a:hover{background:var(--tint);color:var(--pm)}
.ws-turun-isi .ik{color:var(--pm)}
.ws-nav-aksi{display:flex;gap:10px;align-items:center}
.ws-nav-aksi .ws-btn{padding:9px 15px;font-size:14px}
.ws-burger{display:none;background:rgba(255,255,255,.1);border:0;color:#fff;width:42px;height:42px;border-radius:10px;cursor:pointer;align-items:center;justify-content:center}
.ws-menu-hp{display:none}
@media(max-width:1020px){
  .ws-burger{display:inline-flex}
  .ws-nav-aksi .ws-btn{display:none}
  .ws-nav-aksi{margin-left:auto}
  .ws-menu{display:none;position:fixed;inset:68px 0 0 0;background:#fff;flex-direction:column;align-items:stretch;padding:14px 18px 30px;gap:2px;overflow:auto;margin:0}
  .ws-menu.buka{display:flex}
  .ws-menu > a,.ws-turun > button{color:var(--teks);font-size:16px;padding:13px 12px;text-align:left;width:100%}
  .ws-menu > a.on,.ws-menu > a:hover,.ws-turun > button:hover,.ws-turun > button.on{background:var(--tint);color:var(--pm)}
  .ws-turun-isi{position:static;display:block;box-shadow:none;padding:0 0 0 10px;min-width:0}
  .ws-turun > button span{display:none}
  .ws-menu-hp{display:grid;gap:10px;margin-top:16px}
  body.menu-buka{overflow:hidden}
}

/* bagian umum */
.ws-bagian{padding:88px 0}
.ws-bagian.putih{background:#fff}
.ws-kepala-bagian{text-align:center;max-width:740px;margin:0 auto 46px}
.ws-label{display:inline-block;color:var(--pm);font-weight:800;font-size:12.5px;letter-spacing:.12em;text-transform:uppercase}
.ws-kepala-bagian h2,.ws-h2{font-size:clamp(28px,3.6vw,40px);margin:10px 0 12px}
.ws-sub{color:var(--teks2);font-size:17px}
.ws-anim{opacity:0;transform:translateY(16px);transition:opacity .6s ease,transform .6s ease}
.ws-anim.muncul{opacity:1;transform:none}
@media(prefers-reduced-motion:reduce){.ws-anim{opacity:1;transform:none;transition:none}html{scroll-behavior:auto}}

/* hero */
.ws-hero{background:linear-gradient(135deg,var(--pm) 0%,var(--pd) 100%);color:#fff;position:relative;overflow:hidden}
.ws-hero:before{content:"";position:absolute;width:640px;height:640px;border-radius:50%;right:-200px;top:-280px;background:radial-gradient(circle,rgba(255,255,255,.18),transparent 65%)}
.ws-hero:after{content:"";position:absolute;inset:auto 0 -1px 0;height:70px;background:var(--bg);clip-path:ellipse(70% 100% at 50% 100%)}
.ws-hero.pes{background:linear-gradient(135deg,var(--hj) 0%,var(--hjd) 100%)}
.ws-hero-isi{display:grid;grid-template-columns:1.1fr .9fr;gap:40px;align-items:center;padding:72px 0 124px;position:relative;z-index:1}
.ws-hero-isi.tunggal{grid-template-columns:1fr;max-width:820px;padding:64px 0 116px}
.ws-pil{display:inline-flex;gap:8px;align-items:center;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.22);padding:6px 13px;border-radius:999px;font-size:13px;font-weight:600}
.ws-titik{width:7px;height:7px;border-radius:50%;background:var(--ak);box-shadow:0 0 0 4px rgba(255,255,255,.18)}
.ws-hero h1{font-size:clamp(34px,5vw,54px);line-height:1.08;letter-spacing:-.03em;font-weight:800;margin:18px 0 16px}
.ws-hero .ws-lead{font-size:18px;color:rgba(255,255,255,.86);max-width:600px}
.ws-hero-aksi{display:flex;gap:12px;flex-wrap:wrap;margin:28px 0 22px}
.ws-cip{display:flex;flex-wrap:wrap;gap:8px}
.ws-cip span{font-size:13px;font-weight:600;padding:6px 11px;border-radius:999px;background:rgba(255,255,255,.12);color:rgba(255,255,255,.92)}
.ws-remah{font-size:13.5px;color:rgba(255,255,255,.75);margin-bottom:6px}
.ws-remah a:hover{color:#fff}
@media(max-width:900px){.ws-hero-isi{grid-template-columns:1fr;padding:48px 0 104px}.ws-hp-tiruan{display:none}}

/* tiruan HP */
.ws-hp-tiruan{position:relative;height:470px}
.ws-hp{position:absolute;width:236px;height:464px;border-radius:34px;background:#0B1B3D;padding:10px;box-shadow:0 40px 80px -30px rgba(0,0,0,.6)}
.ws-hp .lyr{width:100%;height:100%;border-radius:26px;background:var(--bg);overflow:hidden;color:var(--teks);font-size:10.5px}
.ws-hp.h1{right:150px;top:10px;transform:rotate(-5deg)}
.ws-hp.h2{right:0;top:44px;transform:rotate(5deg)}
.ws-hp .atas{background:linear-gradient(135deg,var(--pm),var(--pd));color:#fff;padding:22px 14px 46px;font-size:11px}
.ws-hp .atas b{display:block;font-size:14px}
.ws-hp .kt{background:#fff;margin:-34px 10px 10px;border-radius:14px;padding:12px;box-shadow:var(--bayang)}
.ws-hp .brs{display:flex;gap:8px}
.ws-hp .absn{flex:1;border:1px solid #EEF1F8;border-radius:10px;padding:7px}
.ws-hp .absn small{color:var(--redup);font-weight:700;font-size:9px;letter-spacing:.05em}
.ws-hp .absn div{font-weight:800;font-size:15px;color:var(--sukses)}
.ws-hp .tb{margin-top:6px;border-radius:7px;padding:5px 2px;text-align:center;font-weight:700;color:#fff;background:var(--pm);font-size:10px}
.ws-hp .tb.o{background:#F59E0B;color:#1A1200}
.ws-hp .ubin{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;padding:0 10px}
.ws-hp .ubin span{background:#fff;border-radius:10px;height:44px;display:flex;flex-direction:column;align-items:center;justify-content:center;font-size:8.5px;font-weight:700;color:var(--pm)}
.ws-hp .ubin i{display:block;width:16px;height:16px;border-radius:5px;background:var(--tint);margin-bottom:3px}
.ws-hp .dft{padding:8px 10px}
.ws-hp .li{background:#fff;border-radius:10px;padding:8px 10px;margin-bottom:6px;display:flex;justify-content:space-between;align-items:center}
.ws-pl{font-size:8.5px;font-weight:700;padding:3px 7px;border-radius:99px}
.ws-pl.h{background:#E5F6EA;color:#2E7D32}.ws-pl.k{background:#FAEEDA;color:#BA7517}.ws-pl.b{background:var(--tint);color:var(--pm)}

/* pita keunggulan */
.ws-pita{margin-top:-48px;position:relative;z-index:2}
.ws-pita-isi{background:#fff;border-radius:var(--r);box-shadow:var(--bayang);display:grid;grid-template-columns:repeat(4,1fr)}
.ws-pita-isi > div{padding:20px 22px;border-right:1px solid #EEF1F8;display:flex;gap:12px;align-items:flex-start}
.ws-pita-isi > div:last-child{border:0}
.ws-pita-isi .ik{color:var(--pm);margin-top:2px}
.ws-pita-isi b{display:block;font-size:15px}
.ws-pita-isi span{color:var(--teks2);font-size:13.5px}
@media(max-width:820px){.ws-pita-isi{grid-template-columns:1fr 1fr}.ws-pita-isi > div:nth-child(2){border-right:0}.ws-pita-isi > div:nth-child(-n+2){border-bottom:1px solid #EEF1F8}}
@media(max-width:480px){.ws-pita-isi{grid-template-columns:1fr}.ws-pita-isi > div{border-right:0;border-bottom:1px solid #EEF1F8}}

/* kartu & kisi */
.ws-kisi{display:grid;gap:18px}
.ws-kisi.k2{grid-template-columns:repeat(2,1fr)}.ws-kisi.k3{grid-template-columns:repeat(3,1fr)}.ws-kisi.k4{grid-template-columns:repeat(4,1fr)}
@media(max-width:960px){.ws-kisi.k4{grid-template-columns:repeat(2,1fr)}.ws-kisi.k3{grid-template-columns:repeat(2,1fr)}}
@media(max-width:640px){.ws-kisi.k2,.ws-kisi.k3,.ws-kisi.k4{grid-template-columns:1fr}}
.ws-kartu{background:#fff;border-radius:var(--r);padding:26px;border:1px solid var(--garis);transition:transform .2s,box-shadow .2s,border-color .2s;display:flex;flex-direction:column}
a.ws-kartu:hover{transform:translateY(-3px);box-shadow:var(--bayang);border-color:transparent}
.ws-kartu h3{font-size:18.5px;margin-bottom:6px}
.ws-kartu p{color:var(--teks2);font-size:14.5px}
.ws-ikon{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,var(--pm),var(--pd));color:#fff;display:flex;align-items:center;justify-content:center;margin-bottom:16px;flex:none}
.ws-ikon.pes{background:linear-gradient(135deg,var(--hj),var(--hjd))}
.ws-ikon.lembut{background:var(--tint);color:var(--pm)}
.ws-ikon .ik{width:24px;height:24px}
.ws-cekl{list-style:none;margin:14px 0 0;padding:0}
.ws-cekl li{font-size:14px;padding:4px 0 4px 26px;position:relative;color:var(--teks)}
.ws-cekl li:before{content:"";position:absolute;left:3px;top:10px;width:10px;height:5px;border-left:2px solid var(--sukses);border-bottom:2px solid var(--sukses);transform:rotate(-45deg)}
.ws-tautan{margin-top:auto;padding-top:16px;color:var(--pm);font-weight:700;font-size:14.5px;display:inline-flex;align-items:center;gap:6px}
.ws-tautan .ik{width:16px;height:16px;transition:transform .2s}
a:hover .ws-tautan .ik,.ws-tautan:hover .ik{transform:translateX(3px)}

/* langkah */
.ws-langkah{counter-reset:l}
.ws-langkah .ws-kartu:before{counter-increment:l;content:counter(l);width:38px;height:38px;border-radius:11px;background:var(--tint);color:var(--pm);display:flex;align-items:center;justify-content:center;font-weight:800;margin-bottom:14px}

/* fitur produk */
.ws-fitur{display:flex;gap:14px;align-items:flex-start;background:#fff;border:1px solid var(--garis);border-radius:16px;padding:18px}
.ws-fitur .ws-ikon{width:42px;height:42px;border-radius:12px;margin:0}
.ws-fitur .ws-ikon .ik{width:20px;height:20px}
.ws-fitur b{display:block;font-size:15.5px;margin-bottom:2px}
.ws-fitur span{color:var(--teks2);font-size:14px}
.ws-peran{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px}
.ws-peran span{background:rgba(255,255,255,.14);border:1px solid rgba(255,255,255,.22);padding:6px 12px;border-radius:10px;font-size:13.5px;font-weight:700}

/* harga */
.ws-tab{display:flex;justify-content:center;gap:8px;flex-wrap:wrap;margin-bottom:28px}
.ws-tab button{border:1.5px solid #CFD8EA;background:#fff;color:var(--pd);padding:10px 18px;border-radius:999px;font-weight:700;font-size:14.5px;cursor:pointer;font-family:inherit}
.ws-tab button[aria-selected=true]{background:var(--pm);border-color:var(--pm);color:#fff}
.ws-paket-grup{display:none}.ws-paket-grup.on{display:grid}
.ws-paket{background:#fff;border-radius:var(--r);padding:28px;border:1.5px solid var(--garis);display:flex;flex-direction:column;position:relative}
.ws-paket.pop{border-color:var(--pm);box-shadow:var(--bayang)}
.ws-paket .lencana{position:absolute;top:-12px;left:24px;background:var(--pm);color:#fff;font-size:11.5px;font-weight:700;padding:4px 11px;border-radius:99px}
.ws-paket h3{font-size:17px}
.ws-paket .harga{font-size:32px;font-weight:800;letter-spacing:-.02em;margin:12px 0 0}
.ws-paket .periode{color:var(--teks2);font-size:14px;font-weight:600}
.ws-paket .setara{color:var(--sukses);font-size:13px;font-weight:700;margin-top:4px;min-height:20px}
.ws-paket p.d{color:var(--teks2);font-size:14px;margin:14px 0 18px;flex:1}
.ws-catatan{text-align:center;color:var(--teks2);font-size:14px;margin-top:22px;max-width:720px;margin-left:auto;margin-right:auto}

/* tentang */
.ws-dua{display:grid;grid-template-columns:1fr 1fr;gap:40px;align-items:center}
@media(max-width:880px){.ws-dua{grid-template-columns:1fr}}
.ws-kotak-biru{background:linear-gradient(135deg,var(--pm),var(--pd));color:#fff;border-radius:24px;padding:36px}
.ws-kotak-biru h3{font-size:23px;margin-bottom:12px}
.ws-kotak-biru p{color:rgba(255,255,255,.88)}
.ws-nilai{background:#fff;border-radius:14px;padding:16px 18px;border:1px solid var(--garis);display:flex;gap:12px}
.ws-nilai .ik{color:var(--pm);margin-top:3px}
.ws-nilai b{display:block}.ws-nilai span{color:var(--teks2);font-size:14px}

/* konten artikel / halaman */
.ws-prosa{font-size:17px;line-height:1.8;color:#1E293B}
.ws-prosa p{margin:0 0 1.1em}
.ws-prosa h2{font-size:26px;margin:1.6em 0 .6em}
.ws-prosa h3{font-size:21px;margin:1.4em 0 .5em}
.ws-prosa h4{font-size:18px;margin:1.2em 0 .5em}
.ws-prosa ul,.ws-prosa ol{padding-left:1.3em;margin:0 0 1.1em}
.ws-prosa li{margin:.3em 0}
.ws-prosa a{color:var(--pm);text-decoration:underline;text-underline-offset:3px}
.ws-prosa blockquote{margin:1.4em 0;padding:4px 0 4px 20px;border-left:4px solid var(--pm);color:#334155;font-style:italic}
.ws-prosa code{background:#EEF2F7;padding:2px 6px;border-radius:6px;font-size:.9em}
.ws-prosa pre{background:#0F172A;color:#E2E8F0;padding:16px;border-radius:12px;overflow:auto}
.ws-prosa figure{margin:1.8em 0}
.ws-prosa figure img{border-radius:14px;display:block;width:100%}
.ws-prosa figcaption{color:var(--teks2);font-size:14px;text-align:center;margin-top:8px}
.ws-prosa .lebar{margin-left:-60px;margin-right:-60px}
@media(max-width:900px){.ws-prosa .lebar{margin-left:0;margin-right:0}}
.ws-galeri{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px}
.ws-galeri a{display:block;border-radius:12px;overflow:hidden;aspect-ratio:4/3;background:#E2E8F0}
.ws-galeri img{width:100%;height:100%;object-fit:cover;transition:transform .3s}
.ws-galeri a:hover img{transform:scale(1.04)}
.ws-kutip{border:0!important;padding:26px 28px!important;background:var(--tint);border-radius:16px;font-style:normal!important}
.ws-kutip p{font-size:20px;font-weight:600;color:var(--pd);margin:0}
.ws-kutip cite{display:block;margin-top:10px;font-size:14px;color:var(--teks2);font-style:normal}
.ws-video{position:relative;aspect-ratio:16/9;border-radius:14px;overflow:hidden;background:#000}
.ws-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}

/* blog */
.ws-artikel{background:#fff;border-radius:var(--r);overflow:hidden;border:1px solid var(--garis);display:flex;flex-direction:column;transition:transform .2s,box-shadow .2s}
.ws-artikel:hover{transform:translateY(-3px);box-shadow:var(--bayang)}
.ws-artikel .smpl{aspect-ratio:16/9;background:linear-gradient(135deg,var(--tint),#fff);display:flex;align-items:center;justify-content:center;color:var(--pm);overflow:hidden}
.ws-artikel .smpl img{width:100%;height:100%;object-fit:cover}
.ws-artikel .smpl .ik{width:40px;height:40px;opacity:.5}
.ws-artikel .isi{padding:20px 22px 22px;display:flex;flex-direction:column;flex:1}
.ws-artikel h3{font-size:18px;margin:8px 0}
.ws-artikel p{color:var(--teks2);font-size:14.5px;flex:1}
.ws-meta{display:flex;gap:10px;flex-wrap:wrap;align-items:center;color:var(--redup);font-size:13px;font-weight:600}
.ws-meta .kat{color:var(--pm);background:var(--tint);padding:3px 10px;border-radius:99px}
.ws-unggulan{display:grid;grid-template-columns:1.2fr 1fr;background:#fff;border-radius:22px;overflow:hidden;border:1px solid var(--garis);margin-bottom:28px}
.ws-unggulan .smpl{min-height:300px;background:linear-gradient(135deg,var(--pm),var(--pd));display:flex;align-items:center;justify-content:center;color:#fff}
.ws-unggulan .smpl img{width:100%;height:100%;object-fit:cover}
.ws-unggulan .isi{padding:34px;display:flex;flex-direction:column;justify-content:center}
.ws-unggulan h2{font-size:28px;margin:12px 0}
.ws-unggulan p{color:var(--teks2)}
@media(max-width:820px){.ws-unggulan{grid-template-columns:1fr}.ws-unggulan .smpl{min-height:200px}}
.ws-saring{display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between;margin-bottom:26px}
.ws-saring nav{display:flex;gap:8px;flex-wrap:wrap}
.ws-saring nav a{padding:8px 15px;border-radius:99px;background:#fff;border:1px solid var(--garis);font-weight:600;font-size:14px;color:var(--teks2)}
.ws-saring nav a.on,.ws-saring nav a:hover{background:var(--pm);border-color:var(--pm);color:#fff}
.ws-cari{display:flex;background:#fff;border:1px solid var(--garis);border-radius:12px;overflow:hidden}
.ws-cari input{border:0;padding:10px 14px;font-family:inherit;font-size:14.5px;outline:0;min-width:200px}
.ws-cari button{border:0;background:var(--pm);color:#fff;padding:0 14px;cursor:pointer}
.ws-halaman{display:flex;gap:6px;justify-content:center;margin-top:34px;flex-wrap:wrap}
.ws-halaman a,.ws-halaman span{min-width:40px;height:40px;padding:0 12px;display:inline-flex;align-items:center;justify-content:center;border-radius:10px;background:#fff;border:1px solid var(--garis);font-weight:700;font-size:14px}
.ws-halaman span.on{background:var(--pm);color:#fff;border-color:var(--pm)}
.ws-halaman span.mati{color:var(--redup)}
.ws-baca{max-width:760px;margin:0 auto}
.ws-sampul-besar{max-width:980px;margin:-70px auto 40px;position:relative;z-index:2;border-radius:22px;overflow:hidden;box-shadow:var(--bayang);aspect-ratio:1200/630;background:#E2E8F0}
.ws-sampul-besar img{width:100%;height:100%;object-fit:cover;display:block}
.ws-bagikan{display:flex;gap:10px;flex-wrap:wrap;align-items:center;border-top:1px solid var(--garis);margin-top:40px;padding-top:22px;color:var(--teks2);font-weight:600;font-size:14px}
.ws-bagikan a{padding:8px 14px;border-radius:10px;background:#fff;border:1px solid var(--garis);color:var(--teks)}
.ws-bagikan a:hover{border-color:var(--pm);color:var(--pm)}
.ws-pratinjau{background:#FEF3C7;color:#92400E;text-align:center;padding:10px;font-weight:700;font-size:14px}

/* FAQ */
.ws-faq{max-width:820px;margin:0 auto;display:grid;gap:10px}
.ws-faq details{background:#fff;border:1px solid var(--garis);border-radius:14px;padding:0 20px}
.ws-faq summary{cursor:pointer;list-style:none;padding:18px 30px 18px 0;font-weight:700;font-size:16px;position:relative}
.ws-faq summary::-webkit-details-marker{display:none}
.ws-faq summary:after{content:"+";position:absolute;right:0;top:14px;font-size:24px;color:var(--pm);font-weight:400;transition:transform .2s}
.ws-faq details[open] summary:after{transform:rotate(45deg)}
.ws-faq details > div{padding:0 0 18px;color:var(--teks2);white-space:pre-line}

/* kontak */
.ws-kontak{display:grid;grid-template-columns:.85fr 1.15fr;gap:28px;align-items:start}
@media(max-width:900px){.ws-kontak{grid-template-columns:1fr}}
.ws-info-kontak{display:grid;gap:12px}
.ws-info-kontak > *{display:flex;gap:14px;align-items:flex-start;background:#fff;border:1px solid var(--garis);border-radius:16px;padding:18px}
.ws-info-kontak b{display:block;font-size:15px}
.ws-info-kontak span{color:var(--teks2);font-size:14.5px;word-break:break-word}
.ws-form{background:#fff;border-radius:22px;padding:30px;border:1px solid var(--garis);box-shadow:var(--bayang)}
.ws-form h2{font-size:24px;margin-bottom:6px}
.ws-isian{display:grid;grid-template-columns:1fr 1fr;gap:14px}
@media(max-width:600px){.ws-isian{grid-template-columns:1fr}}
.ws-isian .penuh{grid-column:1/-1}
.ws-form label{display:block;font-weight:700;font-size:14px;margin-bottom:6px}
.ws-form input,.ws-form select,.ws-form textarea{width:100%;border:1.5px solid #D6DEEB;border-radius:11px;padding:12px 14px;font-family:inherit;font-size:15px;color:var(--teks);background:#fff;outline:0;transition:border-color .15s,box-shadow .15s}
.ws-form input:focus,.ws-form select:focus,.ws-form textarea:focus{border-color:var(--pm);box-shadow:0 0 0 4px rgba(var(--rgb),.12)}
.ws-form textarea{min-height:140px;resize:vertical}
.ws-form .galat{color:#DC2626;font-size:13px;margin-top:4px}
.ws-form .salah{border-color:#F87171}
.ws-jebak{position:absolute!important;left:-9999px!important;width:1px;height:1px;overflow:hidden}
.ws-sukses{background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;border-radius:14px;padding:16px 18px;margin-bottom:18px;font-weight:600}
.ws-peta{border-radius:16px;overflow:hidden}

/* ajakan */
.ws-ajak{background:linear-gradient(135deg,var(--pm),var(--pd));border-radius:28px;color:#fff;padding:52px 44px;display:flex;justify-content:space-between;align-items:center;gap:24px;flex-wrap:wrap;position:relative;overflow:hidden}
.ws-ajak:before{content:"";position:absolute;width:420px;height:420px;border-radius:50%;right:-120px;bottom:-220px;background:radial-gradient(circle,rgba(255,255,255,.16),transparent 65%)}
.ws-ajak > *{position:relative}
.ws-ajak h2{font-size:clamp(26px,3vw,36px);margin-bottom:8px}
.ws-ajak p{color:rgba(255,255,255,.86);max-width:560px}
.ws-ajak .aksi{display:flex;gap:12px;flex-wrap:wrap}

/* kaki */
.ws-kaki{background:#0B1530;color:#AAB6CC;padding:64px 0 0;margin-top:0}
.ws-kaki-grid{display:grid;grid-template-columns:1.4fr 1fr 1fr 1.3fr;gap:30px}
@media(max-width:900px){.ws-kaki-grid{grid-template-columns:1fr 1fr}}
@media(max-width:520px){.ws-kaki-grid{grid-template-columns:1fr}}
.ws .ws-kaki .ws-merek{color:#fff}
.ws-kaki-merek p{margin:14px 0 18px;font-size:14.5px;max-width:300px}
.ws-kaki h4{color:#fff;font-size:15px;margin-bottom:14px}
.ws-kaki-grid > div > a,.ws-kaki-teks{display:flex;gap:8px;align-items:flex-start;padding:5px 0;font-size:14.5px;color:#AAB6CC}
.ws-kaki-grid > div > a:hover{color:#fff}
.ws-kaki .ik{width:16px;height:16px;margin-top:4px}
.ws-gplay{display:inline-flex!important;align-items:center;gap:10px;background:#000;border:1px solid #3A4660;border-radius:12px;padding:8px 16px!important;color:#fff!important}
.ws-gplay .ik{width:22px;height:22px;margin:0;fill:#fff;stroke:none}
.ws-gplay span{font-weight:700;font-size:16px;line-height:1.1}
.ws-gplay small{display:block;font-size:10.5px;font-weight:600;color:#C9D2E3}
.ws-kaki-bawah{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;border-top:1px solid #1E2A47;margin-top:44px;padding:22px;font-size:13.5px}
.ws-kaki-bawah nav{display:flex;gap:18px}
.ws-kaki-bawah a:hover{color:#fff}
.ws-wa-melayang{position:fixed;right:18px;bottom:18px;z-index:55;display:flex;align-items:center;gap:8px;background:#25D366;color:#fff!important;padding:12px 18px;border-radius:99px;font-weight:700;font-size:14.5px;box-shadow:0 12px 30px -10px rgba(0,0,0,.45)}
.ws-wa-melayang:hover{background:#1EBE5B}
@media(max-width:520px){.ws-wa-melayang span{display:none}.ws-wa-melayang{padding:14px}}
.ws-kosong{text-align:center;color:var(--teks2);background:#fff;border:1px dashed #CFD8EA;border-radius:18px;padding:50px 20px}
</style>
