<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Kartu nama</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_nav')
@php($packs = config('namecard.packages'))
<div class="nc-wrap">
  <div class="nc-top">
    <h1>Kartu nama {{ $sample['company']['name'] }}</h1>
    @unless ($superAdmin)<a class="btn" href="{{ route('namecard.packages') }}">Paket &amp; pembelian</a>@endunless
  </div>

  @if ($superAdmin)
    <p class="nc-note nc-top"><span>Superadmin: semua template dan editor penuh terbuka. Paket perusahaan ini: <strong>{{ $packs[$package]['name'] }}</strong>.</span>
      <a class="btn" href="{{ route('namecard.companies') }}">Ganti perusahaan</a></p>
  @else
    <p class="nc-note">Paket Anda: <strong>{{ $packs[$package]['name'] }}</strong>. {{ $packs[$package]['rights'] }}
      @if ($package !== 'premium') <a href="{{ route('namecard.packages') }}">Lihat paket lain</a>@endif</p>
    @if ($pending)
      <p class="nc-note">Ada tagihan kartu nama <strong>{{ $pending->invoice_number }}</strong> yang menunggu pembayaran.
        <a href="{{ route('namecard.invoice', $pending->id) }}">Bayar sekarang</a></p>
    @endif
  @endif
  <p class="hint" style="margin-top:12px">{{ $employeeCount }} karyawan aktif akan mendapat kartu. Data (nama, jabatan, departemen, foto, logo) diambil otomatis dari aplikasi. QR di kartu dipakai untuk absen dengan scanner.</p>

  <h2>Desain Anda</h2>
  <div class="nc-grid">
    @forelse ($designs as $d)
      <div class="nc-item">
        <div class="nc-thumb" data-design="{{ json_encode($d->design) }}"></div>
        <div class="nc-info">
          <div><strong>{{ $d->name }}</strong>@if ($d->in_app)<small>Tampil di aplikasi HP</small>@endif</div>
          <div class="nc-row">
            <a class="btn main" href="{{ route('namecard.print', $d->id) }}">Cetak</a>
            <a class="btn" href="{{ route('namecard.edit', $d->id) }}">{{ ['warna' => 'Ganti warna', 'isi' => 'Ubah isi', 'bebas' => 'Edit'][$mode] }}</a>
            @unless ($d->in_app)
              <form method="post" action="{{ route('namecard.app', $d->id) }}">@csrf <button>Pakai di aplikasi</button></form>
            @endunless
            <form method="post" action="{{ route('namecard.destroy', $d->id) }}" onsubmit="return confirm('Hapus desain ini?')">
              @csrf @method('DELETE') <button class="danger">Hapus</button>
            </form>
          </div>
        </div>
      </div>
    @empty
      <p>Belum ada desain. Pilih template di bawah untuk mulai.</p>
    @endforelse
  </div>

  @if ($mode === 'bebas')
    <div class="nc-row" style="margin-top:16px">
      @foreach (['portrait' => 'Desain kosong tegak', 'landscape' => 'Desain kosong mendatar'] as $key => $label)
        <form method="post" action="{{ route('namecard.store') }}">
          @csrf <input type="hidden" name="blank" value="{{ $key }}"><button>{{ $label }}</button>
        </form>
      @endforeach
    </div>
  @endif

  @foreach (\App\Modules\NameCard\Models\CardTemplate::TIERS as $tier)
    @php($list = $templates->where('tier', $tier))
    @php($can = $access->covers($open, $tier))
    @continue($list->isEmpty())
    <div class="nc-top">
      <h2>Template {{ $packs[$tier]['name'] }} ({{ $list->count() }})</h2>
      @unless ($can)
        <a class="btn main" href="{{ route('namecard.packages') }}">Buka dengan paket {{ $packs[$tier]['name'] }}</a>
      @endunless
    </div>
    <div class="nc-grid">
      @foreach ($list as $t)
        <div class="nc-item">
          <div class="nc-thumb{{ $can ? '' : ' nc-lock' }}" data-design="{{ json_encode($t->design) }}"></div>
          <div class="nc-info">
            <strong>{{ $t->name }}</strong>
            @if ($can)
              <form method="post" action="{{ route('namecard.store') }}">
                @csrf <input type="hidden" name="template_id" value="{{ $t->id }}"><button class="main">Pakai template</button>
              </form>
            @else
              <small>Terkunci</small>
            @endif
          </div>
        </div>
      @endforeach
    </div>
  @endforeach
</div>
@include('namecard::_thumbs')
</body>
</html>
