@extends('layouts.app')

@section('title', 'Harga Hardware & Paket')

@section('main')
    @php
        $rupiah = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $jenisLabel = ['school' => 'Sekolah / pesantren', 'company' => 'Company'];
        $solusi = \App\Services\Hardware\HardwareSolution::LABEL;
    @endphp
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Hardware</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('superadmin.hardware.index') }}">Hardware</a></div>
                    <div class="breadcrumb-item">Harga & Paket</div>
                </div>
            </div>
            <div class="section-body">
                @include('layouts.alert')
                @include('pages.superadmin.hardware._nav')
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                <h2 class="section-title">Harga hardware</h2>
                <p class="section-lead">Terpisah untuk sekolah dan company. <b>Biaya awal</b> (pendaftaran + penyediaan alat) ditagih sekali di tagihan langganan berikutnya.
                    <b>Sewa per bulan</b> isi 0 bila pemakaian alat sudah termasuk langganan software. Harga baru berlaku untuk penyerahan alat berikutnya.</p>
                <div class="card">
                    <form method="POST" action="{{ route('superadmin.hardware.prices.update') }}">
                        @csrf
                        @method('PUT')
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-striped mb-0">
                                    <thead><tr><th>Pelanggan</th><th>Jenis alat</th><th style="width:180px">Biaya awal (Rp)</th><th style="width:180px">Sewa / bulan (Rp)</th><th style="width:130px">Bulan gratis sewa</th></tr></thead>
                                    <tbody>
                                        @foreach ($prices as $i => $p)
                                            <tr>
                                                <td>{{ $jenisLabel[$p['customer_type']] }}</td>
                                                <td>{{ $p['device_type'] }}
                                                    <input type="hidden" name="items[{{ $i }}][customer_type]" value="{{ $p['customer_type'] }}">
                                                    <input type="hidden" name="items[{{ $i }}][device_type_id]" value="{{ $p['device_type_id'] }}">
                                                </td>
                                                <td><input type="number" min="0" step="1" name="items[{{ $i }}][setup_fee]" class="form-control form-control-sm" value="{{ (int) $p['setup_fee'] }}" required></td>
                                                <td><input type="number" min="0" step="1" name="items[{{ $i }}][monthly_fee]" class="form-control form-control-sm" value="{{ (int) $p['monthly_fee'] }}"></td>
                                                <td><input type="number" min="0" max="60" name="items[{{ $i }}][free_months]" class="form-control form-control-sm" value="{{ (int) $p['free_months'] }}"></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan harga</button></div>
                    </form>
                </div>

                <h2 class="section-title">Paket langganan untuk pelanggan hardware</h2>
                <p class="section-lead">Paket <b>umum</b> dipakai pelanggan software (semua paket lama). Tandai paket sebagai khusus RFID / Barcode supaya hanya muncul untuk pelanggan hardware itu,
                    termasuk paket trial (gratis) misalnya 30 hari. Bila belum ada paket khusus, pelanggan hardware tetap melihat paket umum. Harga & durasi paket diatur di menu Paket.</p>
                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Paket</th><th>Harga</th><th>Durasi</th><th>Jenis lembaga</th><th style="width:330px">Untuk pelanggan</th></tr></thead>
                                <tbody>
                                    @foreach ($plans as $p)
                                        <tr class="{{ $p->is_active ? '' : 'text-muted' }}">
                                            <td>{{ $p->name }} @if ($p->is_free)<span class="badge badge-light">trial</span>@endif @if (!$p->is_active)<span class="badge badge-secondary">nonaktif</span>@endif</td>
                                            <td>{{ $p->is_free ? 'Gratis' : $rupiah($p->price) }}</td>
                                            <td>{{ $p->duration_days }} hari</td>
                                            <td>{{ $p->company_type ?: 'semua' }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.hardware.plans.solution', $p->id) }}" class="form-inline">
                                                    @csrf
                                                    @method('PUT')
                                                    <select name="solution" class="form-control form-control-sm mr-2">
                                                        <option value="" @selected(!$p->solution)>Umum (software)</option>
                                                        <option value="rfid" @selected($p->solution === 'rfid')>{{ $solusi['rfid'] }}</option>
                                                        <option value="barcode" @selected($p->solution === 'barcode')>{{ $solusi['barcode'] }}</option>
                                                    </select>
                                                    <button class="btn btn-sm btn-primary">Simpan</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <h2 class="section-title">Jenis alat</h2>
                <div class="card">
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Kode</th><th>Nama</th><th>Untuk</th><th>Jumlah alat</th></tr></thead>
                            <tbody>
                                @foreach ($types as $t)
                                    <tr><td><code>{{ $t->code }}</code></td><td>{{ $t->name }}</td><td>{{ $t->customer_type ? $jenisLabel[$t->customer_type] : 'Keduanya' }}</td><td>{{ $t->devices_count }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer">
                        <form method="POST" action="{{ route('superadmin.hardware.types.store') }}" class="form-row">
                            @csrf
                            <div class="col-md-3 mb-2"><input type="text" name="code" class="form-control" placeholder="kode, mis. printer_kartu" required></div>
                            <div class="col-md-4 mb-2"><input type="text" name="name" class="form-control" placeholder="Nama jenis alat" required></div>
                            <div class="col-md-3 mb-2">
                                <select name="customer_type" class="form-control">
                                    <option value="">Untuk keduanya</option>
                                    <option value="school">Sekolah</option>
                                    <option value="company">Company</option>
                                </select>
                            </div>
                            <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-plus"></i> Tambah</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
