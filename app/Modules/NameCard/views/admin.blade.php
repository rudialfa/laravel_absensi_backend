<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Kelola template kartu nama</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_nav')
@php($packages = config('namecard.packages'))
<div class="nc-wrap">
  <div class="nc-top"><h1>Kelola template</h1><a class="btn" href="{{ route('superadmin.namecard.index') }}">Paket per perusahaan</a></div>

  @if (session('template_ok'))<p class="nc-note" role="status">{{ session('template_ok') }}</p>@endif
  @if ($errors->any())<p class="nc-note bad" role="alert">{{ $errors->first() }}</p>@endif

  <p class="nc-note">
    Template terbit: Gratis <strong>{{ $counts['free'] }}</strong>, Basic <strong>{{ $counts['basic'] }}</strong>, total (Premium) <strong>{{ $counts['premium'] }}</strong>.
    Paket Basic membuka template Gratis + Basic; paket Premium membuka semua.
  </p>
  @foreach ($packages as $tier => $pack)
    @if ($counts[$tier] < $pack['templates'])
      <p class="nc-note bad">Paket {{ $pack['name'] }} menjanjikan {{ $pack['templates'] }} template, tetapi baru {{ $counts[$tier] }} yang terbit.</p>
    @endif
  @endforeach

  <form class="nc-new" method="post" action="{{ route('namecard.admin.store') }}">
    @csrf
    <label class="f"><span>Nama template baru</span><input name="name" required maxlength="100" value="{{ old('name') }}"></label>
    <label class="f"><span>Paket</span><select name="tier">
      @foreach ($packages as $tier => $pack)<option value="{{ $tier }}" @selected(old('tier', 'premium') === $tier)>{{ $pack['name'] }}</option>@endforeach
    </select></label>
    <label class="f"><span>Mulai dari</span><select name="source">
      <option value="portrait">Kosong, tegak</option><option value="landscape">Kosong, mendatar</option>
      @foreach ($templates as $t)<option value="{{ $t->id }}">Salin {{ $t->name }}</option>@endforeach
    </select></label>
    <button class="main">Buat dan desain</button>
  </form>

  <h2>Daftar template ({{ $templates->count() }})</h2>
  <div class="nc-grid wide">
    @forelse ($templates as $t)
      <div class="nc-item{{ $t->is_active ? '' : ' nc-off' }}">
        <div class="nc-thumb" data-design="{{ json_encode($t->design) }}"></div>
        <div class="nc-info">
          <form class="nc-form" method="post" action="{{ route('namecard.admin.update', $t->id) }}">
            @csrf @method('PUT')
            <label class="f"><span>Nama</span><input name="name" required maxlength="100" value="{{ $t->name }}"></label>
            <div class="two">
              <label class="f"><span>Paket</span><select name="tier">
                @foreach ($packages as $tier => $pack)<option value="{{ $tier }}" @selected($t->tier === $tier)>{{ $pack['name'] }}</option>@endforeach
              </select></label>
              <label class="f"><span>Urutan</span><input type="number" name="sort" min="0" max="100000" required value="{{ $t->sort }}"></label>
            </div>
            <label class="ck"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> Terbit (tampil ke pelanggan)</label>
            <div class="nc-row"><button class="main">Simpan</button><a class="btn" href="{{ route('namecard.admin.edit', $t->id) }}">Edit desain</a></div>
          </form>
          <form method="post" action="{{ route('namecard.admin.destroy', $t->id) }}" onsubmit="return confirm('Hapus template ini? Desain yang sudah dibuat pelanggan tetap aman.')">
            @csrf @method('DELETE')
            <div class="nc-row" style="align-items:center"><button class="danger">Hapus</button><small>Dipakai di {{ $used[$t->id] ?? 0 }} desain</small></div>
          </form>
        </div>
      </div>
    @empty
      <p>Belum ada template. Buat yang pertama lewat formulir di atas.</p>
    @endforelse
  </div>
</div>
@include('namecard::_thumbs')
</body>
</html>
