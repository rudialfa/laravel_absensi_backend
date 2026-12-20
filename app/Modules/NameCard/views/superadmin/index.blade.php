@extends('layouts.app')

@section('title', 'Kartu Nama')

@section('main')
    @php
        $rupiah = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $packs = config('namecard.packages');
        $badge = ['free' => 'secondary', 'basic' => 'info', 'premium' => 'success'];
    @endphp
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Kartu Nama</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Kartu Nama</div>
                </div>
            </div>
            <div class="section-body">
                @include('layouts.alert')
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                <div class="row">
                    <div class="col-md-3"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Paket Basic</h4></div><div class="card-body">{{ $summary['basic'] }}</div></div></div></div>
                    <div class="col-md-3"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Paket Premium</h4></div><div class="card-body">{{ $summary['premium'] }}</div></div></div></div>
                    <div class="col-md-3"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Penjualan lunas</h4></div><div class="card-body" style="font-size:18px">{{ $rupiah($summary['paid']) }}</div></div></div></div>
                    <div class="col-md-3"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Tagihan menunggu</h4></div><div class="card-body">{{ $summary['pending'] }}</div></div></div></div>
                </div>

                <div class="row">
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><h4>Harga paket (sekali bayar)</h4></div>
                            <form method="POST" action="{{ route('superadmin.namecard.prices') }}">
                                @csrf
                                @method('PUT')
                                <div class="card-body">
                                    @foreach (['basic', 'premium'] as $p)
                                        <div class="form-group">
                                            <label>{{ $packs[$p]['name'] }} <small class="text-muted">({{ $packs[$p]['rights'] }})</small></label>
                                            <div class="input-group">
                                                <div class="input-group-prepend"><span class="input-group-text">Rp</span></div>
                                                <input type="number" min="0" step="1" name="{{ $p }}_price" class="form-control" required value="{{ (int) ($prices[$p]->price ?? 0) }}">
                                            </div>
                                            <label class="mt-1 mb-0"><input type="checkbox" name="{{ $p }}_active" value="1" @checked($prices[$p]->is_active ?? true)> Dijual ke pelanggan</label>
                                        </div>
                                    @endforeach
                                    <p class="text-muted small mb-0">Naik dari Basic ke Premium: pelanggan membayar selisih harga. Harga Rp 0 = paket langsung aktif tanpa tagihan.</p>
                                </div>
                                <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan harga</button></div>
                            </form>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><h4>Template</h4></div>
                            <div class="card-body">
                                <p>Template terbit: Gratis <b>{{ $templateCounts['free'] }}</b> (janji {{ $packs['free']['templates'] }}),
                                    Basic <b>{{ $templateCounts['basic'] }}</b> (janji {{ $packs['basic']['templates'] }}),
                                    total untuk Premium <b>{{ $templateCounts['premium'] }}</b> (janji {{ $packs['premium']['templates'] }}).</p>
                                <a href="{{ route('namecard.admin.index') }}" class="btn btn-outline-primary"><i class="fas fa-th"></i> Kelola template</a>
                                <a href="{{ route('namecard.companies') }}" class="btn btn-outline-secondary"><i class="fas fa-id-card"></i> Buka editor perusahaan</a>
                                <p class="text-muted small mt-3 mb-0">Pembelian oleh HR lewat web <code>/kartu-nama</code>. Tagihan kartu nama tampil di menu Invoice (bisa diverifikasi manual seperti biasa) dan tidak memperpanjang langganan.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h4>Paket per perusahaan</h4>
                        <div class="card-header-form">
                            <form method="GET" class="form-inline">
                                <select name="paket" class="form-control form-control-sm mr-2">
                                    <option value="">Semua paket</option>
                                    @foreach ($packs as $k => $p)<option value="{{ $k }}" @selected($paket === $k)>{{ $p['name'] }}</option>@endforeach
                                </select>
                                <input type="text" name="q" class="form-control form-control-sm mr-2" placeholder="Cari perusahaan" value="{{ $cari }}">
                                <button class="btn btn-sm btn-primary"><i class="fas fa-search"></i></button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Perusahaan</th><th>Paket</th><th>Sumber</th><th class="text-center">Desain</th><th class="text-center">Kartu aktif</th><th style="width:360px">Atur paket</th><th></th></tr></thead>
                                <tbody>
                                    @forelse ($companies as $c)
                                        @php($row = $packages[$c->id] ?? null)
                                        @php($pk = $row->package ?? 'free')
                                        <tr>
                                            <td>{{ $c->name }}@unless ($c->is_active)<div class="text-danger small">nonaktif</div>@endunless</td>
                                            <td><span class="badge badge-{{ $badge[$pk] ?? 'secondary' }}">{{ $packs[$pk]['name'] ?? $pk }}</span>
                                                @if ($row && $row->purchased_at)<div class="small text-muted">{{ $row->purchased_at->format('d M Y') }}</div>@endif</td>
                                            <td class="small">
                                                @if (! $row) -
                                                @elseif ($row->invoice) <a href="{{ route('superadmin.invoices.show', $row->invoice_id) }}">{{ $row->invoice->invoice_number }}</a>
                                                @else Manual{{ $row->grantedBy ? ' oleh ' . $row->grantedBy->name : '' }}{{ $row->note ? ': ' . $row->note : '' }}
                                                @endif
                                            </td>
                                            <td class="text-center">{{ $designs[$c->id] ?? 0 }}</td>
                                            <td class="text-center">{{ $cards[$c->id] ?? 0 }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.namecard.package', $c->id) }}" class="form-inline" onsubmit="return confirm('Ubah paket kartu nama {{ addslashes($c->name) }}?')">
                                                    @csrf
                                                    @method('PUT')
                                                    <select name="package" class="form-control form-control-sm mr-1">
                                                        @foreach ($packs as $k => $p)<option value="{{ $k }}" @selected($pk === $k)>{{ $p['name'] }}</option>@endforeach
                                                    </select>
                                                    <input type="text" name="note" class="form-control form-control-sm mr-1" placeholder="Catatan (wajib)" required maxlength="255" style="width:140px">
                                                    <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                                </form>
                                            </td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.namecard.open', $c->id) }}">@csrf <button class="btn btn-sm btn-light" title="Buka editor kartu nama perusahaan ini"><i class="fas fa-external-link-alt"></i></button></form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-muted">Belum ada perusahaan.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer">{{ $companies->links() }}</div>
                </div>
            </div>
        </section>
    </div>
@endsection
