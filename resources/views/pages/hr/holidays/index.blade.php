@extends('layouts.tenant')
@section('title', 'Hari Libur')
@php $warna = ['past' => 'badge-light', 'ongoing' => 'badge-success', 'upcoming' => 'badge-primary']; $lbl = ['past' => 'Sudah lewat', 'ongoing' => 'Berlangsung', 'upcoming' => 'Akan datang']; @endphp
@section('main')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Libur {{ $tahun }}</h4>
                    <div class="card-header-action">
                        <a href="{{ route('hr.holidays.index', ['tahun' => $tahun - 1]) }}" class="btn btn-sm btn-outline-secondary">&laquo; {{ $tahun - 1 }}</a>
                        <a href="{{ route('hr.holidays.index', ['tahun' => $tahun + 1]) }}" class="btn btn-sm btn-outline-secondary">{{ $tahun + 1 }} &raquo;</a>
                    </div>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0 tw-table">
                        <thead><tr><th>Tanggal</th><th>Nama</th><th>Jenis</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($rows as $h)
                            <tr>
                                <td class="small">{{ $h['period_label'] ?? ($h['start_date'] . ' – ' . $h['end_date']) }}<div class="text-muted">{{ $h['total_days'] }} hari</div></td>
                                <td class="wrap"><span class="font-weight-bold">{{ $h['name'] }}</span>@if ($h['note'])<div class="small text-muted">{{ $h['note'] }}</div>@endif</td>
                                <td>{{ $h['type_label'] }}</td>
                                <td><span class="badge {{ $warna[$h['time_status']] ?? 'badge-light' }}">{{ $lbl[$h['time_status']] ?? $h['time_status'] }}</span></td>
                                <td class="text-right">
                                    @if ($h['time_status'] !== 'past')
                                        <form method="POST" action="{{ route('hr.holidays.notify', $h['id']) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary" title="Kirim ulang notifikasi ke semua karyawan" onclick="return confirm('Kirim notifikasi libur ini ke semua karyawan sekarang?')"><i class="fas fa-bell"></i></button></form>
                                    @endif
                                    <a href="{{ route('hr.holidays.edit', $h['id']) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada hari libur di {{ $tahun }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Tambah libur</h4></div>
                <form method="POST" action="{{ route('hr.holidays.store') }}">
                    @csrf
                    <div class="card-body">
                        <div class="form-group"><label>Nama</label><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required maxlength="255" placeholder="mis. Cuti bersama"></div>
                        <div class="form-row">
                            <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control @error('start_date') is-invalid @enderror" value="{{ old('start_date') }}" required></div>
                            <div class="form-group col-6"><label>Sampai</label><input type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" value="{{ old('end_date') }}">@error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="form-group"><label>Jenis</label><select name="type" class="form-control">@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', 'company') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group"><label>Catatan</label><input type="text" name="note" class="form-control" value="{{ old('note') }}" maxlength="1000"></div>
                        <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="hl-notify" name="notify" value="1" checked><label class="custom-control-label" for="hl-notify">Kabari semua karyawan</label></div>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Simpan</button></div>
                </form>
            </div>
            <p class="small text-muted">Di hari libur, karyawan yang tidak absen tidak dihitung "tanpa keterangan" di rekap.</p>
        </div>
    </div>
@endsection
