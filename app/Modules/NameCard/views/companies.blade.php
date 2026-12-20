<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Pilih perusahaan</title>
  <link rel="stylesheet" href="{{ asset('vendor/namecard/namecard.css') }}">
</head>
<body class="nc">
@include('namecard::_nav')
<div class="nc-wrap">
  <h1>Pilih perusahaan</h1>
  @if ($companies)
    <form class="nc-new" method="post" action="{{ route('namecard.company') }}">
      @csrf
      <label class="f"><span>Perusahaan yang kartu namanya akan dikelola</span><select name="company_id" required>
        @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected((int) session('namecard.company_id') === $id)>{{ $name }}</option>@endforeach
      </select></label>
      <button class="main">Buka kartu nama</button>
    </form>
  @else
    <p class="nc-note">Belum ada perusahaan (company).</p>
  @endif
</div>
</body>
</html>
