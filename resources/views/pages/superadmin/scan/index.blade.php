@extends('layouts.app')

@section('title', 'Absen Scan')

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Absen Scan Kartu</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Absen Scan</div>
                </div>
            </div>
            <div class="section-body">
                @include('layouts.alert')
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif

                @if ($newKey)
                    <div class="alert alert-warning">
                        <b>Kunci stasiun "{{ $newKeyStation }}"</b> (hanya tampil sekali, masukkan ke alat / kios sekarang):
                        <div class="mt-2 p-2 bg-white text-dark" style="font-family:monospace;font-size:15px;word-break:break-all">{{ $newKey }}</div>
                    </div>
                @endif

                <div class="row">
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Scan masuk/pulang hari ini</h4></div><div class="card-body">{{ ($today['masuk'] ?? 0) + ($today['pulang'] ?? 0) }}</div></div></div></div>
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Scan ditolak hari ini</h4></div><div class="card-body">{{ $today['ditolak'] ?? 0 }}</div></div></div></div>
                    <div class="col-md-4"><div class="card card-statistic-1"><div class="card-wrap"><div class="card-header"><h4>Perusahaan absen scan aktif</h4></div><div class="card-body">{{ count($enabled) }}</div></div></div></div>
                </div>

                <div class="card">
                    <div class="card-header"><h4>Daftarkan stasiun</h4></div>
                    <form method="POST" action="{{ route('superadmin.scan.store') }}">
                        @csrf
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-3">
                                    <label>Perusahaan</label>
                                    <select name="company_id" class="form-control" required>
                                        <option value="">Pilih…</option>
                                        @foreach ($companies as $c)<option value="{{ $c->id }}" @selected((int) old('company_id', $companyId) === $c->id)>{{ $c->name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="form-group col-md-3">
                                    <label>Nama stasiun</label>
                                    <input type="text" name="name" class="form-control" maxlength="100" required value="{{ old('name') }}" placeholder="Lobi lantai 1">
                                </div>
                                <div class="form-group col-md-2">
                                    <label>Jenis</label>
                                    <select name="kind" class="form-control">
                                        @foreach (\App\Models\CompanyScan\ScanStation::KINDS as $k => $v)<option value="{{ $k }}" @selected(old('kind', 'device') === $k)>{{ $v }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>Alat scanner (untuk jenis alat)</label>
                                    <select name="hardware_device_id" class="form-control">
                                        <option value="">—</option>
                                        @foreach ($devices as $d)<option value="{{ $d->id }}" @selected((int) old('hardware_device_id') === $d->id)>{{ $d->code }} · {{ $d->company->name ?? '-' }}</option>@endforeach
                                    </select>
                                    <small class="text-muted">Hanya scanner barcode yang sedang dipegang pelanggan dan belum dipakai stasiun lain. Serahkan alat dulu di menu Hardware.</small>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Daftarkan &amp; buat kunci</button></div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h4>Stasiun scan</h4>
                        <div class="card-header-form">
                            <form method="GET" class="form-inline">
                                <select name="company_id" class="form-control form-control-sm mr-2" onchange="this.form.submit()">
                                    <option value="">Semua perusahaan</option>
                                    @foreach ($companies as $c)<option value="{{ $c->id }}" @selected($companyId === $c->id)>{{ $c->name }}</option>@endforeach
                                </select>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-striped mb-0">
                                <thead><tr><th>Perusahaan</th><th>Stasiun</th><th>Jenis</th><th>Kunci</th><th>Terhubung / kondisi alat</th><th>Absen scan</th><th></th></tr></thead>
                                <tbody>
                                    @forelse ($stations as $st)
                                        <tr>
                                            <td>{{ $st->company->name ?? '-' }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.scan.update', $st->id) }}" class="form-inline">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="text" name="name" value="{{ $st->name }}" class="form-control form-control-sm mr-1" maxlength="100" required style="width:150px">
                                                    <label class="mr-1 mb-0"><input type="checkbox" name="is_active" value="1" @checked($st->is_active)>&nbsp;aktif</label>
                                                    @if ($st->kind === 'device')<select name="lamp_mode" class="form-control form-control-sm mr-1" title="Lampu flash alat">{{-- C19 --}}@foreach (\App\Support\LampuAlat::MODES as $k => $v)<option value="{{ $k }}" @selected(($st->lamp_mode ?: 'mati') === $k)>Lampu {{ strtolower(strtok($v, ' ')) }}</option>@endforeach</select>@endif
                                                    <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                                </form>
                                            </td>
                                            <td>{{ $st->kind === 'kiosk' ? 'Kios web' : 'Alat ' . ($st->device->code ?? '(dilepas)') }}</td>
                                            <td><code>{{ $st->key_hint }}…</code></td>
                                            <td class="small">{{ $st->last_seen_at ? $st->last_seen_at->diffForHumans() . ' · ' . $st->last_ip : 'belum pernah' }}@include('pages.c17.status-alat', ['st' => $st])</td>
                                            <td>@if (in_array((int) $st->company_id, array_map('intval', $enabled)))<span class="badge badge-success">aktif</span>@else<span class="badge badge-secondary">mati</span>@endif</td>
                                            <td>
                                                <form method="POST" action="{{ route('superadmin.scan.key', $st->id) }}" onsubmit="return confirm('Ganti kunci stasiun ini? Kunci lama langsung tidak berlaku.')">
                                                    @csrf <button class="btn btn-sm btn-light"><i class="fas fa-key"></i> Kunci baru</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-muted">Belum ada stasiun scan.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer">{{ $stations->links() }}</div>
                </div>
                @include('pages.c17.firmware-qr')
                <p class="text-muted small">Pengaturan absen scan (aktif/mati, aturan absen HP, foto kios) diatur HR perusahaan di web <code>/absen-scan</code>.</p>
            </div>
        </section>
    </div>
@endsection
