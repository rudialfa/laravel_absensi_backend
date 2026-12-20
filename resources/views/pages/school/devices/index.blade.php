@extends('layouts.tenant')
@section('title', 'Alat RFID')
@section('main')
    @php $mode = \App\Http\Controllers\Web\School\DeviceController::MODE; @endphp
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama</th><th>Kode</th><th>Mode</th><th>Lokasi</th><th>Status</th><th>Terakhir terhubung</th><th>Antrean offline</th><th>Firmware</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $a)
                        <tr>
                            <td><a href="{{ route('school.web.devices.show', $a->id) }}" class="font-weight-bold">{{ $a->name }}</a>@if ($units->count() > 1)<div class="small text-muted">{{ $a->unit?->name }}</div>@endif</td>
                            <td><code>{{ $a->code }}</code></td>
                            <td>{{ $mode[$a->mode] ?? $a->mode }}</td>
                            <td class="small">{{ $a->location ?: '–' }}</td>
                            <td>
                                @if (! $a->is_active)<span class="badge badge-light">Nonaktif</span>
                                @elseif ($a->isOnline())<span class="badge badge-success">Online</span>
                                @else<span class="badge badge-danger">Offline</span>@endif
                            </td>
                            <td class="small">{{ $a->last_seen_at ? $a->last_seen_at->diffForHumans() : 'belum pernah' }}</td>
                            <td>{{ (int) $a->pending_taps }}</td>
                            <td class="small">{{ $a->firmware_version ?: '–' }}</td>
                            <td class="text-right"><a href="{{ route('school.web.devices.show', $a->id) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">Belum ada alat terdaftar.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @if ($ubah)
        <div class="card" style="max-width:760px">
            <div class="card-header"><h4>Daftarkan alat baru</h4></div>
            <form method="POST" action="{{ route('school.web.devices.store') }}">
                @csrf
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Nama</label><input type="text" name="name" class="form-control" maxlength="100" required placeholder="misalnya Gerbang Depan" value="{{ old('name') }}"></div>
                        <div class="form-group col-md-6"><label>Mode</label>
                            <select name="mode" class="form-control">@foreach ($mode as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Lokasi</label><input type="text" name="location" class="form-control" maxlength="150" value="{{ old('location') }}"></div>
                        @if ($units->count() > 1)
                            <div class="form-group col-md-6"><label>Unit</label>
                                <select name="school_unit_id" class="form-control">@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                        @else
                            <input type="hidden" name="school_unit_id" value="{{ $units->first()?->id }}">
                        @endif
                    </div>
                    <small class="text-muted">Setelah disimpan, kode alat & kunci rahasia tampil <b>sekali</b>. Tulis keduanya ke alat ESP32 saat itu juga.</small>
                </div>
                <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Daftarkan</button></div>
            </form>
        </div>
    @endif
@endsection
