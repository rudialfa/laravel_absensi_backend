@extends('layouts.tenant')
@section('title', $u->name)
@section('header-action')
    <a href="{{ route('hr.employees.index') }}" class="btn btn-outline-secondary">&laquo; Daftar</a>
    <a href="{{ route('hr.employees.edit', $u->id) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Ubah</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Data karyawan</h4>
                    <div class="card-header-action">@if ($u->is_active)<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">Nonaktif</span>@endif</div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-5">Email</dt><dd class="col-7">{{ $u->email }}</dd>
                        <dt class="col-5">No. HP</dt><dd class="col-7">{{ $u->phone ?: '–' }}</dd>
                        <dt class="col-5">Jabatan</dt><dd class="col-7">{{ $u->position ?: '–' }}</dd>
                        <dt class="col-5">Departemen</dt><dd class="col-7">{{ $u->department ?: '–' }}</dd>
                        <dt class="col-5">Shift hari ini</dt>
                        <dd class="col-7">@if ($shiftHariIni){{ $shiftHariIni->name }} ({{ substr((string) $shiftHariIni->start_time, 0, 5) }}–{{ substr((string) $shiftHariIni->end_time, 0, 5) }})@else Jam kantor @endif</dd>
                        <dt class="col-5">Grup shift</dt>
                        <dd class="col-7">@forelse ($grup as $g)<a href="{{ route('hr.shifts.groups.show', $g->id) }}" class="badge badge-light">{{ $g->name }}</a> @empty – @endforelse</dd>
                    </dl>
                    <div class="mt-3">
                        <a href="{{ route('hr.attendance.employee', $u->id) }}" class="btn btn-sm btn-outline-primary"><i class="fas fa-calendar-check"></i> Riwayat absensi</a>
                    </div>
                </div>
                <div class="card-footer">
                    <form method="POST" action="{{ route('hr.employees.status', $u->id) }}">
                        @csrf
                        <input type="hidden" name="aktif" value="{{ $u->is_active ? 0 : 1 }}">
                        @if ($u->is_active)
                            <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Nonaktifkan {{ addslashes($u->name) }}? Karyawan langsung keluar dari aplikasi HP dan tidak dihitung di absensi. Riwayatnya tetap tersimpan.')"><i class="fas fa-user-slash"></i> Nonaktifkan</button>
                        @else
                            <button class="btn btn-outline-success btn-sm"><i class="fas fa-user-check"></i> Aktifkan kembali</button>
                        @endif
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Shift khusus karyawan ini</h4></div>
                <div class="card-body">
                    <p class="small text-muted">Shift khusus mengalahkan shift grup & shift default, misalnya tukar shift atau penugasan sementara.</p>
                    @if ($shifts->isEmpty())
                        <div class="alert alert-light mb-0">Belum ada shift. <a href="{{ route('hr.shifts.index') }}">Buat shift dulu</a>.</div>
                    @else
                        <form method="POST" action="{{ route('hr.employees.override.store', $u->id) }}" class="form-row align-items-end">
                            @csrf
                            <div class="col-md-4 mb-2"><label class="mb-1">Shift</label>
                                <select name="shift_id" class="form-control" required>
                                    <option value="">Pilih...</option>
                                    @foreach ($shifts as $s)<option value="{{ $s->id }}" @selected((int) old('shift_id') === (int) $s->id)>{{ $s->name }} ({{ substr((string) $s->start_time, 0, 5) }}–{{ substr((string) $s->end_time, 0, 5) }})</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-2"><label class="mb-1">Mulai</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', today()->toDateString()) }}" required></div>
                            <div class="col-md-4 mb-2"><label class="mb-1">Sampai (boleh kosong)</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                            <div class="col-md-8 mb-2"><input type="text" name="reason" class="form-control" placeholder="Alasan (opsional)" maxlength="500" value="{{ old('reason') }}"></div>
                            <div class="col-md-4 mb-2">
                                <div class="custom-control custom-checkbox mb-1"><input type="checkbox" class="custom-control-input" id="ov-notify" name="notify" value="1" checked><label class="custom-control-label" for="ov-notify">Kabari karyawan</label></div>
                                <button class="btn btn-primary btn-block btn-sm"><i class="fas fa-plus"></i> Simpan</button>
                            </div>
                        </form>
                    @endif
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table">
                        <thead><tr><th>Shift</th><th>Periode</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($khusus as $o)
                            <tr>
                                <td>{{ $o->shift?->name ?? '–' }}</td>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($o->start_date)->format('d/m/Y') }} – {{ $o->end_date ? \Illuminate\Support\Carbon::parse($o->end_date)->format('d/m/Y') : 'seterusnya' }}</td>
                                <td class="wrap small">{{ $o->reason }}</td>
                                <td>@if ($o->status === 'active')<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">Dibatalkan</span>@endif</td>
                                <td class="text-right">
                                    @if ($o->status === 'active')
                                        <form method="POST" action="{{ route('hr.employees.override.cancel', $o->id) }}" class="d-inline">@csrf
                                            <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Batalkan shift khusus ini?')">Batalkan</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada shift khusus.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
