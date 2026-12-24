{{-- C4: Langganan & Tagihan lembaga (web) — status, masa coba, pilih paket, bayar VA / QRIS, riwayat tagihan --}}
@extends('layouts.tenant')
@section('title', 'Langganan & Tagihan')
@php
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->timezone(config('app.timezone'))->translatedFormat('d F Y H:i') : '–';
    $st = (string) ($status['status'] ?? 'expired');
    $belumPernah = empty($status['plan']) && empty($status['started_at']);
    $label = $belumPernah ? 'Belum berlangganan' : (['trial' => 'Masa coba', 'active' => 'Aktif', 'grace' => 'Masa toleransi', 'expired' => 'Berakhir', 'cancelled' => 'Dibatalkan'][$st] ?? $st);
    $warna = $aktif ? ($st === 'grace' ? 'warning' : 'success') : 'danger';
@endphp
@section('header-action')@if ($aktif)<a href="{{ $rumah }}" class="btn btn-primary"><i class="fas fa-home"></i> Ke dashboard</a>@endif @endsection
@section('main')
    @if (session('info'))<div class="alert alert-info">{{ session('info') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
            <div>
                <div class="text-muted small">{{ $company->name }}</div>
                <h5 class="mb-1">Status: <span class="badge badge-{{ $warna }}">{{ $label }}</span></h5>
                @if (! empty($status['plan']))<div class="small">Paket <b>{{ $status['plan']['name'] ?? '' }}</b> &middot; berakhir {{ $tgl($status['expires_at'] ?? null) }} &middot; sisa {{ (int) ($status['days_remaining'] ?? 0) }} hari</div>@endif
            </div>
            @if (! $aktif)
                <div class="text-danger small mt-2" style="max-width:420px">Akses web &amp; aplikasi lembaga ini terkunci sampai langganan aktif. Data tetap aman.</div>
            @endif
        </div>
    </div>

    @if (! $penagih)
        <div class="card"><div class="card-body text-center py-5">
            <i class="fas fa-user-shield fa-3x text-muted mb-3"></i>
            <p class="mb-0">Hanya penanggung jawab lembaga (HR / admin sekolah / ustadz pengelola) yang bisa memilih paket dan membayar.<br>Silakan hubungi penanggung jawab lembaga Anda.</p>
        </div></div>
    @elseif ($tagihan)
        <div class="card border-primary">
            <div class="card-header"><h4>Tagihan menunggu pembayaran &middot; {{ $tagihan['invoice_number'] }}</h4></div>
            <div class="card-body">
                <p class="mb-3">Total <b class="h5">{{ $rp($tagihan['total_amount'] ?? 0) }}</b> &middot; bayar sebelum {{ $tgl($tagihan['due_at'] ?? null) }}</p>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <h6><i class="fas fa-qrcode"></i> QRIS</h6>
                        @if (! empty($tagihan['qris']))
                            @if (! empty($tagihan['qris']['qr_url']))<img src="{{ $tagihan['qris']['qr_url'] }}" alt="Kode QRIS" style="width:220px;max-width:100%;border:1px solid #eee;border-radius:6px">@endif
                            <p class="small text-muted mt-2">Pindai dengan m-banking atau e-wallet (GoPay, OVO, DANA, ShopeePay, dll). Berlaku sampai {{ $tgl($tagihan['qris']['expired_at'] ?? null) }}.</p>
                            <form method="POST" action="{{ route('langganan.qris') }}" class="d-inline">@csrf<input type="hidden" name="baru" value="1"><button class="btn btn-sm btn-outline-secondary">Buat kode QR baru</button></form>
                        @else
                            <form method="POST" action="{{ route('langganan.qris') }}">@csrf<button class="btn btn-outline-primary">Tampilkan kode QRIS</button></form>
                        @endif
                    </div>
                    <div class="col-md-6 mb-3">
                        <h6><i class="fas fa-university"></i> Virtual Account</h6>
                        @if (! empty($tagihan['va']))
                            <p class="mb-1">Bank <b>{{ strtoupper($tagihan['va']['bank'] ?? '') }}</b></p>
                            <p class="h4 mb-1" style="letter-spacing:1px">{{ $tagihan['va']['va_number'] ?? '' }}</p>
                            <p class="small text-muted">a.n. {{ $tagihan['va']['va_name'] ?? '' }} &middot; transfer tepat {{ $rp($tagihan['va']['amount'] ?? 0) }} sebelum {{ $tgl($tagihan['va']['expired_at'] ?? null) }}.</p>
                        @else
                            <p class="small text-muted">Tagihan ini dibayar lewat QRIS. Untuk memakai Virtual Account, tunggu tagihan kedaluwarsa lalu pilih paket lagi.</p>
                        @endif
                    </div>
                </div>
                <form method="POST" action="{{ route('langganan.cek') }}">@csrf<button class="btn btn-primary"><i class="fas fa-sync"></i> Saya sudah bayar, cek pembayaran</button></form>
            </div>
        </div>
    @else
        @if ($bolehCoba)
            <div class="card border-success"><div class="card-body d-flex flex-wrap align-items-center justify-content-between">
                <div><h6 class="mb-1">Coba gratis dulu</h6><div class="small text-muted">Semua fitur bisa dipakai selama masa coba. Setelah itu pilih paket.</div></div>
                <form method="POST" action="{{ route('langganan.coba') }}">@csrf<button class="btn btn-success">Mulai masa coba</button></form>
            </div></div>
        @endif
        <div class="card">
            <div class="card-header"><h4>{{ $aktif ? 'Perpanjang / ganti paket' : 'Pilih paket' }}</h4></div>
            <div class="card-body">
                @if ($paket->isEmpty())<p class="text-muted mb-0">Belum ada paket untuk jenis lembaga ini. Hubungi admin {{ \App\Support\Brand::name() }}.</p>@endif
                <div class="row">
                    @foreach ($paket as $p)
                        <div class="col-md-6 col-lg-4 mb-3">
                            <form method="POST" action="{{ route('langganan.pilih') }}" class="border rounded p-3 h-100 d-flex flex-column {{ ! empty($p['is_popular']) ? 'border-primary' : '' }}">
                                @csrf
                                <input type="hidden" name="plan_slug" value="{{ $p['slug'] }}">
                                <div class="d-flex justify-content-between"><b>{{ $p['name'] }}</b>@if (! empty($p['is_popular']))<span class="badge badge-primary">Paling dipilih</span>@endif</div>
                                <div class="h4 my-2">{{ $p['price_label'] ?? $rp($p['price'] ?? 0) }}</div>
                                <div class="small text-muted mb-2">{{ (int) ($p['duration_days'] ?? 0) }} hari @if (! empty($p['saving_label'])) &middot; {{ $p['saving_label'] }} @endif @if (! empty($p['max_students'])) &middot; maks {{ $p['max_students'] }} siswa @endif</div>
                                @if (! empty($p['description']))<div class="small mb-2">{{ $p['description'] }}</div>@endif
                                <div class="mt-auto">
                                    <select name="cara" class="form-control form-control-sm mb-2 pilih-cara">
                                        <option value="qris">Bayar dengan QRIS</option>
                                        <option value="va">Bayar dengan Virtual Account</option>
                                    </select>
                                    <select name="bank" class="form-control form-control-sm mb-2 pilih-bank" style="display:none">
                                        @foreach ($bank as $k => $n)<option value="{{ $k }}">VA {{ $n }}</option>@endforeach
                                    </select>
                                    <input name="discount_code" class="form-control form-control-sm mb-2" placeholder="Kode voucher (bila ada)" maxlength="50">
                                    <button class="btn btn-primary btn-block">Pilih &amp; bayar</button>
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if ($penagih && $riwayat)
        <div class="card">
            <div class="card-header"><h4>Riwayat tagihan</h4></div>
            <div class="card-body p-0"><div class="table-responsive"><table class="table table-sm table-striped mb-0">
                <thead><tr><th>No. tagihan</th><th>Paket</th><th class="text-right">Total</th><th>Status</th><th>Dibuat</th><th>Dibayar</th><th></th></tr></thead>
                <tbody>@foreach ($riwayat as $r)<tr><td>{{ $r['invoice_number'] ?? '' }}</td><td>{{ $r['plan_name'] ?? '' }}</td><td class="text-right">{{ $rp($r['total_amount'] ?? 0) }}</td>
                    <td><span class="badge badge-{{ ($r['status'] ?? '') === 'paid' ? 'success' : (($r['status'] ?? '') === 'pending' ? 'warning' : 'light') }}">{{ $r['status'] ?? '' }}</span></td>
                    <td>{{ $tgl($r['issued_at'] ?? null) }}</td><td>{{ $tgl($r['paid_at'] ?? null) }}</td>
                    <td>@if (($r['status'] ?? '') === 'paid' && ! empty($r['id']))<a href="{{ route('langganan.faktur', $r['id']) }}" class="btn btn-sm btn-outline-primary" title="Unduh faktur PDF"><i class="fas fa-file-pdf"></i> Faktur</a>@endif</td></tr>@endforeach</tbody>
            </table></div></div>
        </div>
    @endif
@endsection
@push('scripts')
    <script>
        document.querySelectorAll('.pilih-cara').forEach(function (s) {
            var bank = s.parentNode.querySelector('.pilih-bank');
            s.addEventListener('change', function () { bank.style.display = s.value === 'va' ? '' : 'none'; });
        });
    </script>
@endpush
