@extends('layouts.tenant')
@section('title', 'Shift & Grup Shift')
@php $jam = fn ($s) => substr((string) $s->start_time, 0, 5) . '–' . substr((string) $s->end_time, 0, 5); @endphp
@section('main')
    <div class="alert alert-light small">
        Urutan shift yang dipakai saat karyawan absen: <b>shift khusus karyawan</b> (diatur di halaman karyawan) &rarr; <b>jadwal shift grupnya</b> &rarr; <b>shift default</b>.
        Shift yang jam pulangnya lebih awal dari jam masuk dianggap shift malam.
    </div>
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Shift</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0 tw-table">
                        <thead><tr><th>Nama</th><th>Jam</th><th>Toleransi</th><th>Dipakai</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($shifts as $s)
                            @php $p = $pakai[$s->id]; @endphp
                            <tr>
                                <td class="font-weight-bold">{{ $s->name }} @if ($s->is_default)<span class="badge badge-primary">Default</span>@endif</td>
                                <td>{{ $jam($s) }}@if ((string) $s->end_time < (string) $s->start_time) <span class="badge badge-dark">malam</span>@endif</td>
                                <td>{{ (int) $s->grace_period_minutes }} mnt</td>
                                <td class="small text-muted">{{ $p['grup'] }} grup · {{ $p['khusus'] }} khusus</td>
                                <td class="text-right">
                                    @unless ($s->is_default)
                                        <form method="POST" action="{{ route('hr.shifts.default', $s->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-primary">Jadikan default</button></form>
                                    @endunless
                                    <a href="{{ route('hr.shifts.edit', $s->id) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada shift. Tanpa shift, jam kerja memakai jam masuk/pulang perusahaan.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <form method="POST" action="{{ route('hr.shifts.store') }}" class="form-row align-items-end">
                        @csrf
                        <div class="col-md-4 mb-2"><label class="mb-1">Nama shift</label><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" placeholder="Pagi" required maxlength="80"></div>
                        <div class="col-md-2 mb-2"><label class="mb-1">Masuk</label><input type="time" name="start_time" class="form-control" value="{{ old('start_time', '08:00') }}" required></div>
                        <div class="col-md-2 mb-2"><label class="mb-1">Pulang</label><input type="time" name="end_time" class="form-control" value="{{ old('end_time', '17:00') }}" required></div>
                        <div class="col-md-2 mb-2"><label class="mb-1">Toleransi</label><input type="number" name="grace_period_minutes" class="form-control" value="{{ old('grace_period_minutes', 15) }}" min="0" max="180"></div>
                        <div class="col-md-2 mb-2">
                            <div class="custom-control custom-checkbox mb-1"><input type="checkbox" class="custom-control-input" id="sh-def" name="is_default" value="1" @checked($shifts->isEmpty())><label class="custom-control-label" for="sh-def">Default</label></div>
                            <button class="btn btn-primary btn-block btn-sm"><i class="fas fa-plus"></i> Tambah</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Grup shift</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table">
                        <thead><tr><th>Grup</th><th>Anggota</th><th>Shift hari ini</th></tr></thead>
                        <tbody>
                        @forelse ($grup as $g)
                            <tr>
                                <td><a href="{{ route('hr.shifts.groups.show', $g->id) }}" class="font-weight-bold">{{ $g->name }}</a></td>
                                <td>{{ $g->users_count }}</td>
                                <td class="small">@if ($b = $berlaku->get($g->id)){{ $b->shift?->name }}@else<span class="text-muted">–</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-4">Belum ada grup. Grup dipakai untuk mengatur shift banyak karyawan sekaligus.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <form method="POST" action="{{ route('hr.shifts.groups.store') }}">
                        @csrf
                        <div class="form-group mb-2"><input type="text" name="name" class="form-control" placeholder="Nama grup, mis. Gudang regu A" required maxlength="100"></div>
                        <div class="form-group mb-2"><input type="text" name="description" class="form-control" placeholder="Keterangan (opsional)" maxlength="500"></div>
                        <button class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Buat grup</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
