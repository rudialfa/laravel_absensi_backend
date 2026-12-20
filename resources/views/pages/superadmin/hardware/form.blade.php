@extends('layouts.app')

@section('title', $device->exists ? 'Ubah Alat ' . $device->code : 'Tambah Alat')

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>{{ $device->exists ? 'Ubah Alat ' . $device->code : 'Tambah Alat' }}</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('superadmin.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('superadmin.hardware.index') }}">Hardware</a></div>
                    <div class="breadcrumb-item">{{ $device->exists ? 'Ubah' : 'Tambah' }}</div>
                </div>
            </div>

            <div class="section-body">
                @include('layouts.alert')
                <div class="card">
                    <form method="POST" action="{{ $device->exists ? route('superadmin.hardware.update', $device->id) : route('superadmin.hardware.store') }}">
                        @csrf
                        @if ($device->exists)
                            @method('PUT')
                        @endif
                        <div class="card-body">
                            @if ($errors->any())
                                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                            @endif
                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label>Kode alat <span class="text-danger">*</span></label>
                                    <input type="text" name="code" class="form-control" value="{{ old('code', $device->code) }}" placeholder="mis. RFID-0001" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label>Nomor seri</label>
                                    <input type="text" name="serial_number" class="form-control" value="{{ old('serial_number', $device->serial_number) }}">
                                </div>
                                <div class="form-group col-md-4">
                                    <label>Jenis alat <span class="text-danger">*</span></label>
                                    <select name="device_type_id" class="form-control" required>
                                        @foreach ($types as $t)
                                            <option value="{{ $t->id }}" @selected((string) old('device_type_id', $device->device_type_id) === (string) $t->id)>{{ $t->name }}{{ $t->customer_type ? ' (' . ($t->customer_type === 'school' ? 'sekolah' : 'company') . ')' : '' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-4"><label>Merek</label><input type="text" name="brand" class="form-control" value="{{ old('brand', $device->brand) }}"></div>
                                <div class="form-group col-md-4"><label>Model</label><input type="text" name="model" class="form-control" value="{{ old('model', $device->model) }}"></div>
                                <div class="form-group col-md-4">
                                    <label>Kondisi</label>
                                    <select name="condition" class="form-control">
                                        @foreach (\App\Models\Hardware\Device::CONDITIONS as $k)
                                            <option value="{{ $k }}" @selected(old('condition', $device->condition) === $k)>{{ ucfirst($k) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-4"><label>Harga modal (Rp)</label><input type="number" min="0" step="1" name="purchase_cost" class="form-control" value="{{ old('purchase_cost', $device->purchase_cost !== null ? (int) $device->purchase_cost : '') }}"></div>
                                <div class="form-group col-md-4"><label>Tanggal pembelian</label><input type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', optional($device->purchase_date)->format('Y-m-d')) }}"></div>
                            </div>
                            <div class="form-group"><label>Catatan</label><textarea name="notes" class="form-control" style="height:80px">{{ old('notes', $device->notes) }}</textarea></div>
                            @if (!$device->exists)
                                <p class="text-muted small mb-0">Alat baru otomatis berstatus <b>Tersedia</b>. Status selanjutnya berubah lewat serah terima di halaman detail alat.</p>
                            @endif
                        </div>
                        <div class="card-footer text-right">
                            <a href="{{ $device->exists ? route('superadmin.hardware.show', $device->id) : route('superadmin.hardware.index') }}" class="btn btn-light">Batal</a>
                            <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
