<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Absen scan kartu</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
  <style>
    .sc-key{font:600 16px/1.4 ui-monospace,Consolas,monospace;background:#fff;border:2px dashed var(--ac);border-radius:8px;padding:10px 12px;word-break:break-all;margin:8px 0}
    .sc-sum{display:flex;gap:12px;flex-wrap:wrap;margin:10px 0}.sc-sum div{background:#fff;border:1px solid var(--line);border-radius:8px;padding:10px 16px}.sc-sum b{font-size:22px;display:block}
    .sc-ok{color:#0f6b57;font-weight:600}.sc-bad{color:var(--bad);font-weight:600}.sc-mut{color:var(--mut)}
    .nc-table td form{margin:0}.nc-table input[type=text]{min-width:140px}
  </style>
</head>
<body class="nc">
@includeIf('namecard::_nav')
@php($label = \App\Models\CompanyScan\ScanLog::RESULT_LABEL)
@php($alasan = \App\Services\CompanyScan\ScanService::ALASAN)
<div class="nc-wrap">
  <h1>Absen scan kartu nama</h1>
  <p class="hint" style="margin-top:8px">Karyawan absen di kantor dengan memindai QR kartu namanya di stasiun scan. Scan pertama hari itu = masuk, scan berikutnya = pulang.
    Aturan telat, shift, dan izin sama dengan absen HP, dan hasilnya masuk ke data absen yang sama.</p>
  @if ($errors->any())<p class="nc-note bad" role="alert">{{ $errors->first() }}</p>@endif

  @if ($newKey)
    <div class="nc-note">
      <strong>Kunci stasiun "{{ $newKeyStation }}"</strong> — hanya tampil sekali, simpan sekarang:
      <div class="sc-key" id="kunci">{{ $newKey }}</div>
      <div class="nc-row">
        <a class="btn main" href="{{ route('company.scan.kiosk') }}#k={{ $newKey }}" target="_blank" rel="noopener">Buka kios di PC ini</a>
        <button type="button" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('kunci').textContent.trim())">Salin kunci</button>
      </div>
      <p class="hint" style="margin:8px 0 0">Di PC kios lain: buka <code>{{ route('company.scan.kiosk') }}</code>, lalu tempel kunci ini.</p>
    </div>
  @endif

  <h2>Pengaturan</h2>
  <form class="nc-new" method="post" action="{{ route('company.scan.settings') }}">
    @csrf @method('PUT')
    <label class="f" style="flex-basis:100%"><span>Status</span>
      <span><label><input type="checkbox" name="enabled" value="1" style="width:auto" @checked($setting->enabled)> Aktifkan absen scan kartu</label></span></label>
    <label class="f"><span>Absen lewat HP saat absen scan aktif</span><select name="phone_mode">
      @foreach (\App\Models\CompanyScan\ScanSetting::PHONE_MODES as $k => $v)<option value="{{ $k }}" @selected($setting->phone_mode === $k)>{{ $v }}</option>@endforeach
    </select></label>
    <label class="f"><span>Jeda minimal masuk → pulang (menit)</span><input type="number" name="min_out_minutes" min="1" max="720" required value="{{ $setting->min_out_minutes }}"></label>
    <label class="f"><span>QR yang diterima</span><select name="qr_mode">{{-- C17 --}}
      @foreach (\App\Models\CompanyScan\ScanSetting::QR_MODES as $k => $v)<option value="{{ $k }}" @selected(($setting->qr_mode ?: 'kartu_dan_aplikasi') === $k)>{{ $v }}</option>@endforeach
    </select></label>
    <label class="f"><span>Peringatan alat</span>{{-- C18 --}}
      <span><label><input type="checkbox" name="alert_enabled" value="1" style="width:auto" @checked($setting->alert_enabled !== false)> Kirim notifikasi ke HR bila alat offline 15 menit di jam kerja atau baterai di bawah 20%</label></span></label>
    <label class="f"><span>Foto di kios</span>
      <span><label><input type="checkbox" name="kiosk_photo" value="1" style="width:auto" @checked($setting->kiosk_photo)> Kios memotret karyawan saat scan (webcam)</label></span></label>
    <button class="main">Simpan pengaturan</button>
  </form>
  <p class="hint" style="margin-top:8px">QR di aplikasi karyawan berganti tiap 30 detik (QR dinamis aplikasi). "Hanya QR aplikasi": kartu cetak tetap kartu nama, tetapi tidak bisa dipakai absen, jadi foto / fotokopi kartu orang lain ditolak.</p>
  <p class="hint" style="margin-top:8px">Selama absen scan mati, absen HP berjalan seperti biasa. "HP hanya untuk dinas luar": karyawan tetap bisa absen di HP bila izin dinas luarnya sudah disetujui.</p>

  <h2>Stasiun scan ({{ $stations->count() }})</h2>
  @if ($stations->isEmpty())
    <p class="hint">Belum ada stasiun. Buat kios di bawah, lalu buka di PC/tablet kantor yang tersambung scanner USB.</p>
  @else
    <table class="nc-table">
      <thead><tr><th>Nama</th><th>Jenis</th><th>Kunci</th><th>Terhubung / kondisi alat</th><th></th></tr></thead>
      <tbody>
      @foreach ($stations as $st)
        <tr>
          <td>
            <form method="post" action="{{ route('company.scan.stations.update', $st->id) }}" class="nc-row" style="align-items:center">
              @csrf @method('PUT')
              <input type="text" name="name" value="{{ $st->name }}" maxlength="100" required style="width:180px">
              <label><input type="checkbox" name="is_active" value="1" style="width:auto" @checked($st->is_active)> aktif</label>
              @if ($st->kind === 'device')<select name="lamp_mode" style="width:auto" title="Lampu flash alat">{{-- C19 --}}@foreach (\App\Support\LampuAlat::MODES as $k => $v)<option value="{{ $k }}" @selected(($st->lamp_mode ?: 'mati') === $k)>Lampu: {{ $v }}</option>@endforeach</select>@endif
              <button>Simpan</button>
            </form>
          </td>
          <td>{{ $st->kind === 'kiosk' ? 'Kios web' : 'Alat ' . ($st->device->code ?? '') }}</td>
          <td><code>{{ $st->key_hint }}…</code></td>
          <td class="sc-mut">{{ $st->last_seen_at ? $st->last_seen_at->diffForHumans() : 'belum pernah' }}@include('pages.c17.status-alat', ['st' => $st])</td>
          <td>
            @if ($st->kind === 'kiosk')
              <form method="post" action="{{ route('company.scan.stations.key', $st->id) }}" onsubmit="return confirm('Ganti kunci? Kios yang memakai kunci lama harus dimasukkan kunci baru.')">@csrf <button>Kunci baru</button></form>
            @endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  @endif
  <form class="nc-new" method="post" action="{{ route('company.scan.stations.store') }}">
    @csrf
    <label class="f"><span>Nama kios baru (mis. Lobi lantai 1)</span><input name="name" required maxlength="100"></label>
    <button class="main">Buat kios</button>
  </form>
  <p class="hint" style="margin-top:8px">Kios: PC/tablet dengan browser Chrome, scanner barcode USB, dan (bila foto aktif) webcam. Kamera hanya bisa dipakai bila situs dibuka lewat https.
    Alat scanner khusus dipasang oleh admin Absen Pintar.</p>

  <div class="nc-top" style="margin-top:34px">
    <h2 style="margin:0">Riwayat scan {{ $tanggal->translatedFormat('d M Y') }}</h2>
    <form method="get" class="nc-row" style="align-items:center"><input type="date" name="tanggal" value="{{ $tanggal->toDateString() }}" max="{{ now()->toDateString() }}" style="width:auto"><button>Lihat</button></form>
  </div>
  <div class="sc-sum">
    <div><b>{{ $ringkas['masuk'] }}</b>absen masuk lewat scan</div>
    <div><b>{{ $ringkas['pulang'] }}</b>absen pulang lewat scan</div>
    <div><b>{{ $ringkas['ditolak'] }}</b>scan ditolak</div>
  </div>
  @if ($logs->isEmpty())
    <p class="hint">Belum ada scan di tanggal ini.</p>
  @else
    <table class="nc-table">
      <thead><tr><th>Jam</th><th>Karyawan</th><th>Hasil</th><th>Keterangan</th><th>Stasiun</th><th>Foto</th></tr></thead>
      <tbody>
      @foreach ($logs as $l)
        <tr>
          <td>{{ $l->scanned_at->format('H:i:s') }}</td>
          <td>{{ $l->user->name ?? '—' }}</td>
          <td class="{{ in_array($l->result, ['masuk', 'pulang'], true) ? 'sc-ok' : ($l->result === 'ditolak' ? 'sc-bad' : 'sc-mut') }}">{{ $label[$l->result] ?? $l->result }}</td>
          <td class="sc-mut">{{ $l->reason ? ($alasan[$l->reason] ?? $l->reason) : '' }}</td>
          <td>{{ $l->station->name ?? '—' }}</td>
          <td>@if ($l->photo)<a href="{{ asset($l->photo) }}" target="_blank" rel="noopener">lihat</a>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  @endif
</div>
</body>
</html>
