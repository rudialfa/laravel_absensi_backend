@extends('layouts.tenant')
@section('title', 'Alat: ' . $a->name)
@section('header-action')
    <a href="{{ route('school.web.devices.index') }}" class="btn btn-outline-secondary">&laquo; Daftar alat</a>
@endsection
@section('main')
    @php $mode = \App\Http\Controllers\Web\School\DeviceController::MODE; @endphp
    @if ($kunci)
        <div class="alert alert-warning">
            <div class="font-weight-bold mb-1">Kode & kunci rahasia alat (hanya tampil sekali)</div>
            <div>Kode alat: <code style="font-size:1.1rem">{{ $kunci['code'] }}</code></div>
            <div>Kunci rahasia: <code style="font-size:1.1rem;word-break:break-all" id="kunciAlat">{{ $kunci['api_key'] }}</code></div>
            <div class="small mt-1">Tulis ke alat ESP32 sekarang. Setelah halaman ini ditutup, kunci tidak bisa dilihat lagi (hanya bisa dibuat ulang).</div>
        </div>
    @endif
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Data alat</h4>
                    <div class="card-header-action">
                        @if (! $a->is_active)<span class="badge badge-light">Nonaktif</span>@elseif ($a->isOnline())<span class="badge badge-success">Online</span>@else<span class="badge badge-danger">Offline</span>@endif
                    </div>
                </div>
                <div class="card-body">
                    <table class="table table-sm mb-3">
                        <tr><th style="width:45%">Kode</th><td><code>{{ $a->code }}</code></td></tr>
                        <tr><th>Terakhir terhubung</th><td>{{ $a->last_seen_at ? $a->last_seen_at->setTimezone($tz)->format('d/m/Y H:i') . ' (' . $a->last_seen_at->diffForHumans() . ')' : 'belum pernah' }}</td></tr>
                        <tr><th>Antrean offline</th><td>{{ (int) $a->pending_taps }} tap</td></tr>
                        <tr><th>Firmware</th><td>{{ $a->firmware_version ?: '–' }}{{ $a->firmware_build ? ' (build ' . $a->firmware_build . ')' : '' }}</td></tr>
                    </table>
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.devices.update', $a->id) }}">
                            @csrf @method('PUT')
                            <div class="form-group"><label>Nama</label><input type="text" name="name" class="form-control" maxlength="100" required value="{{ old('name', $a->name) }}"></div>
                            <div class="form-group"><label>Mode</label>
                                <select name="mode" class="form-control">@foreach ($mode as $k => $v)<option value="{{ $k }}" @selected($a->mode === $k)>{{ $v }}</option>@endforeach</select>
                                @if ($a->mode === 'kegiatan')<small class="text-muted">Mengganti mode melepas alat dari semua kegiatan.</small>@endif
                            </div>
                            <div class="form-group"><label>Lokasi</label><input type="text" name="location" class="form-control" maxlength="150" value="{{ old('location', $a->location) }}"></div>
                            @if ($units->count() > 1)
                                <div class="form-group"><label>Unit</label>
                                    <select name="school_unit_id" class="form-control">@foreach ($units as $u)<option value="{{ $u->id }}" @selected($a->school_unit_id === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                            @endif
                            <input type="hidden" name="is_active" value="0">
                            <div class="custom-control custom-checkbox mb-3">
                                <input type="checkbox" class="custom-control-input" id="aktif" name="is_active" value="1" @checked($a->is_active)>
                                <label class="custom-control-label" for="aktif">Alat aktif (tap diterima)</label>
                            </div>
                            <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                        </form>
                        <hr>
                        <form method="POST" action="{{ route('school.web.devices.rotate', $a->id) }}" onsubmit="return confirm('Buat kunci rahasia baru? Alat berhenti terhubung sampai kunci baru ditulis ke ESP32.')">
                            @csrf
                            <button class="btn btn-outline-danger"><i class="fas fa-key"></i> Buat kunci rahasia baru</button>
                            <small class="text-muted d-block mt-1">Pakai bila kunci bocor atau alat diganti. Kunci lama langsung tidak berlaku.</small>
                        </form>
                    @else
                        <table class="table table-sm mb-0">
                            <tr><th style="width:45%">Mode</th><td>{{ $mode[$a->mode] ?? $a->mode }}</td></tr>
                            <tr><th>Lokasi</th><td>{{ $a->location ?: '–' }}</td></tr>
                        </table>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>50 tap terakhir</h4></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0 tw-table">
                            <thead><tr><th>Waktu</th><th>UID</th><th>Pemegang</th><th>Hasil</th><th>Pesan</th></tr></thead>
                            <tbody>
                            @forelse ($taps as $t)
                                <tr>
                                    <td class="small">{{ $t->tapped_at?->setTimezone($tz)->format('d/m H:i:s') }}@if ($t->is_offline) <span class="badge badge-light">offline</span>@endif</td>
                                    <td><code>{{ $t->uid }}</code></td>
                                    <td class="small">{{ $t->cardable?->name ?? '–' }}</td>
                                    <td class="small">{{ $t->result_code }}</td>
                                    <td class="small wrap">{{ $t->message }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada tap.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
