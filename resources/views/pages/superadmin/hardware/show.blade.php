@extends('layouts.app')

@section('title', 'Alat ' . $device->code)

@section('main')
    @php
        $rupiah = fn($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $label = \App\Models\Hardware\Device::STATUS_LABEL;
        $badge = \App\Models\Hardware\Device::STATUS_BADGE;
        $alasan = \App\Models\Hardware\Assignment::REASONS;
        $aksiLabel = \App\Models\Hardware\DeviceLog::ACTION_LABEL;
        $a = $device->currentAssignment;
        $s = $device->status;
        $jenisAlat = $device->type?->customer_type;
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Alat {{ $device->code }}</h1>
                <div class="section-header-button">
                    <a href="{{ route('superadmin.hardware.edit', $device->id) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Ubah Data</a>
                </div>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('superadmin.hardware.index') }}">Hardware</a></div>
                    <div class="breadcrumb-item">{{ $device->code }}</div>
                </div>
            </div>

            <div class="section-body">
                @include('layouts.alert')
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                <div class="row">
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><h4>Data alat</h4>
                                <div class="card-header-action"><span class="badge badge-{{ $badge[$s] ?? 'light' }}">{{ $label[$s] ?? $s }}</span></div>
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm mb-0">
                                    <tr><th style="width:40%">Jenis</th><td>{{ $device->type->name ?? '-' }}</td></tr>
                                    <tr><th>Nomor seri</th><td>{{ $device->serial_number ?: '-' }}</td></tr>
                                    <tr><th>Merek / model</th><td>{{ trim(($device->brand ?? '') . ' ' . ($device->model ?? '')) ?: '-' }}</td></tr>
                                    <tr><th>Kondisi</th><td>{{ ucfirst($device->condition) }}</td></tr>
                                    <tr><th>Harga modal</th><td>{{ $rupiah($device->purchase_cost) }}</td></tr>
                                    <tr><th>Tanggal beli</th><td>{{ optional($device->purchase_date)->format('d M Y') ?? '-' }}</td></tr>
                                    <tr><th>Pelanggan</th><td>{{ $device->company->name ?? '-' }}</td></tr>
                                    @if ($device->schoolDevice)
                                        <tr><th>Alat sekolah</th><td>{{ $device->schoolDevice->name }} <code>{{ $device->schoolDevice->code }}</code></td></tr>
                                    @endif
                                    @if ($device->notes)
                                        <tr><th>Catatan</th><td>{!! nl2br(e($device->notes)) !!}</td></tr>
                                    @endif
                                </table>
                            </div>
                        </div>

                        @if ($a)
                            <div class="card">
                                <div class="card-header"><h4>Penyerahan sekarang</h4></div>
                                <div class="card-body p-0">
                                    <table class="table table-sm mb-0">
                                        <tr><th style="width:40%">Diserahkan</th><td>{{ optional($a->assigned_at)->format('d M Y') }}</td></tr>
                                        <tr><th>Aktif sejak</th><td>{{ optional($a->activated_at)->format('d M Y') ?? '-' }}</td></tr>
                                        <tr><th>Biaya awal</th><td>{{ $rupiah($a->setup_fee) }}
                                            @if ((float) $a->setup_fee > 0)
                                                <span class="badge badge-{{ $a->setup_paid_at ? 'success' : 'warning' }}">{{ $a->setup_paid_at ? 'lunas ' . $a->setup_paid_at->format('d M Y') : 'ikut tagihan berikutnya' }}</span>
                                            @endif
                                        </td></tr>
                                        <tr><th>Sewa per bulan</th><td>{{ (float) $a->monthly_fee > 0 ? $rupiah($a->monthly_fee) : 'Termasuk langganan' }}
                                            @if ($a->free_months) <span class="text-muted small">(gratis s/d {{ optional($a->free_until)->format('d M Y') }})</span> @endif
                                            @if ($a->billed_until) <div class="text-small text-muted">dibayar s/d {{ $a->billed_until->format('d M Y') }}</div> @endif
                                        </td></tr>
                                        @if ($a->return_requested_at)
                                            <tr><th>Harus ditarik</th><td>{{ $a->return_requested_at->format('d M Y') }} — {{ $alasan[$a->return_reason] ?? $a->return_reason }}</td></tr>
                                        @endif
                                    </table>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><h4>Tindakan</h4></div>
                            <div class="card-body">
                                @if ($s === 'available')
                                    <form method="POST" action="{{ route('superadmin.hardware.assign', $device->id) }}">
                                        @csrf
                                        <h6>Serahkan ke pelanggan</h6>
                                        <div class="form-row">
                                            <div class="form-group col-md-12">
                                                <label>Pelanggan</label>
                                                <select name="company_id" class="form-control" required>
                                                    <option value="">Pilih pelanggan</option>
                                                    @foreach ($companies as $c)
                                                        <option value="{{ $c->id }}" data-jenis="{{ $c->type === 'company' ? 'company' : 'school' }}">{{ $c->name }} ({{ $c->type }})</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group col-md-4"><label>Biaya awal (Rp)</label><input type="number" min="0" name="setup_fee" class="form-control" placeholder="ikut harga"></div>
                                            <div class="form-group col-md-4"><label>Sewa / bulan (Rp)</label><input type="number" min="0" name="monthly_fee" class="form-control" placeholder="ikut harga"></div>
                                            <div class="form-group col-md-4"><label>Bulan gratis</label><input type="number" min="0" max="60" name="free_months" class="form-control" placeholder="ikut harga"></div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group col-md-4"><label>Tanggal penyerahan</label><input type="date" name="assigned_at" class="form-control" value="{{ now()->format('Y-m-d') }}"></div>
                                            <div class="form-group col-md-8"><label>Catatan</label><input type="text" name="notes" class="form-control" maxlength="1000"></div>
                                        </div>
                                        <p class="text-muted small">Kosongkan biaya untuk memakai harga di menu Harga & Paket:
                                            @foreach (['school' => 'sekolah', 'company' => 'company'] as $j => $jl)
                                                @php $p = $prices->get($j . ':' . $device->device_type_id); @endphp
                                                @if ($p && (!$jenisAlat || $jenisAlat === $j))
                                                    {{ $jl }} {{ $rupiah($p['setup_fee']) }}{{ $p['monthly_fee'] > 0 ? ' + ' . $rupiah($p['monthly_fee']) . '/bln' : '' }};
                                                @endif
                                            @endforeach
                                            Biaya awal ditagihkan di tagihan langganan berikutnya.
                                        </p>
                                        <button class="btn btn-primary"><i class="fas fa-handshake"></i> Serahkan</button>
                                    </form>
                                @endif

                                @if ($s === 'assigned')
                                    <form method="POST" action="{{ route('superadmin.hardware.activate', $device->id) }}" class="mb-3">
                                        @csrf
                                        <h6>Tandai terpasang & aktif</h6>
                                        @if ($schoolDevices->isNotEmpty())
                                            <div class="form-group">
                                                <label>Tautkan ke alat sekolah (kunci API)</label>
                                                <select name="school_device_id" class="form-control">
                                                    <option value="">Tidak ditautkan</option>
                                                    @foreach ($schoolDevices as $sd)
                                                        <option value="{{ $sd->id }}">{{ $sd->name }} ({{ $sd->code }}, {{ $sd->mode }})</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif
                                        <button class="btn btn-success"><i class="fas fa-check"></i> Aktif</button>
                                    </form>
                                @endif

                                @if (in_array($s, ['assigned', 'active'], true))
                                    <form method="POST" action="{{ route('superadmin.hardware.request-return', $device->id) }}" class="mb-3">
                                        @csrf
                                        <h6>Tandai harus ditarik</h6>
                                        <div class="form-row">
                                            <div class="form-group col-md-5">
                                                <select name="reason" class="form-control" required>
                                                    @foreach ($alasan as $k => $l)
                                                        <option value="{{ $k }}">{{ $l }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="form-group col-md-7"><input type="text" name="notes" class="form-control" placeholder="Catatan" maxlength="1000"></div>
                                        </div>
                                        <button class="btn btn-warning"><i class="fas fa-truck-loading"></i> Harus ditarik</button>
                                    </form>
                                @endif

                                @if ($s === 'return_requested')
                                    <form method="POST" action="{{ route('superadmin.hardware.cancel-return', $device->id) }}" class="mb-3 d-inline-block">
                                        @csrf
                                        <button class="btn btn-light"><i class="fas fa-undo"></i> Batalkan penarikan</button>
                                    </form>
                                @endif

                                @if (in_array($s, \App\Models\Hardware\Device::DI_PELANGGAN, true))
                                    <form method="POST" action="{{ route('superadmin.hardware.receive-return', $device->id) }}" class="mb-3">
                                        @csrf
                                        <h6>Terima kembali dari pelanggan</h6>
                                        <div class="form-row">
                                            <div class="form-group col-md-4">
                                                <select name="condition" class="form-control" required>
                                                    @foreach (\App\Models\Hardware\Device::CONDITIONS as $k)
                                                        <option value="{{ $k }}" @selected($k === 'baik')>Kondisi {{ $k }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="form-group col-md-8"><input type="text" name="notes" class="form-control" placeholder="Catatan (diterima oleh, kelengkapan, dll)" maxlength="1000"></div>
                                        </div>
                                        <button class="btn btn-info" onclick="return confirm('Alat sudah diterima kembali dari pelanggan?')"><i class="fas fa-box"></i> Diterima kembali</button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('superadmin.hardware.status', $device->id) }}">
                                    @csrf
                                    <h6>Ubah status</h6>
                                    <div class="form-row">
                                        <div class="form-group col-md-4">
                                            <select name="status" class="form-control" required>
                                                @foreach (['available' => 'Tersedia', 'maintenance' => 'Perbaikan', 'damaged' => 'Rusak', 'lost' => 'Hilang'] as $k => $l)
                                                    @if ($k !== $s)
                                                        <option value="{{ $k }}">{{ $l }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="form-group col-md-8"><input type="text" name="notes" class="form-control" placeholder="Catatan" maxlength="1000"></div>
                                    </div>
                                    <button class="btn btn-outline-secondary" onclick="return confirm('Ubah status alat?')"><i class="fas fa-exchange-alt"></i> Simpan status</button>
                                    @if (in_array($s, \App\Models\Hardware\Device::DI_PELANGGAN, true))
                                        <div class="text-muted small mt-2">Alat masih di pelanggan: hanya bisa dilaporkan Rusak / Hilang. Untuk status lain, terima kembali dulu.</div>
                                    @endif
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h4>Riwayat penyerahan</h4></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped table-sm mb-0">
                                <thead><tr><th>Pelanggan</th><th>Diserahkan</th><th>Aktif</th><th>Ditarik</th><th>Kembali / ditutup</th><th>Status</th><th class="text-right">Biaya awal</th></tr></thead>
                                <tbody>
                                    @forelse ($assignments as $h)
                                        <tr>
                                            <td>{{ $h->company->name ?? '-' }}</td>
                                            <td>{{ optional($h->assigned_at)->format('d M Y') }}</td>
                                            <td>{{ optional($h->activated_at)->format('d M Y') ?? '-' }}</td>
                                            <td>{{ $h->return_requested_at ? $h->return_requested_at->format('d M Y') . ' (' . ($alasan[$h->return_reason] ?? $h->return_reason) . ')' : '-' }}</td>
                                            <td>{{ optional($h->returned_at)->format('d M Y') ?? '-' }}{{ $h->return_condition ? ', ' . $h->return_condition : '' }}</td>
                                            <td><span class="badge badge-{{ $badge[$h->status] ?? 'light' }}">{{ $label[$h->status] ?? $h->status }}</span></td>
                                            <td class="text-right">{{ $rupiah($h->setup_fee) }}{{ $h->setup_paid_at ? ' ✓' : '' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-muted py-3">Belum pernah diserahkan.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h4>Riwayat kejadian</h4></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead><tr><th style="width:150px">Waktu</th><th>Kejadian</th><th>Pelanggan</th><th>Oleh</th><th>Catatan</th></tr></thead>
                                <tbody>
                                    @foreach ($logs as $l)
                                        <tr>
                                            <td class="text-small">{{ optional($l->created_at)->format('d M Y H:i') }}</td>
                                            <td>{{ $aksiLabel[$l->action] ?? $l->action }}
                                                @if ($l->from_status !== $l->to_status && $l->to_status)
                                                    <div class="text-small text-muted">{{ $label[$l->from_status] ?? '-' }} → {{ $label[$l->to_status] ?? $l->to_status }}</div>
                                                @endif
                                            </td>
                                            <td>{{ $l->company->name ?? '-' }}</td>
                                            <td>{{ $l->user->name ?? 'Sistem' }}</td>
                                            <td class="text-small">{{ $l->notes }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
