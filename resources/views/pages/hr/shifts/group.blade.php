@extends('layouts.tenant')
@section('title', 'Grup: ' . $g->name)
@php $jam = fn ($s) => $s ? substr((string) $s->start_time, 0, 5) . '–' . substr((string) $s->end_time, 0, 5) : ''; $hari = today()->toDateString(); @endphp
@section('header-action')<a href="{{ route('hr.shifts.index') }}" class="btn btn-outline-secondary">&laquo; Shift & grup</a>@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Jadwal shift grup</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table">
                        <thead><tr><th>Shift</th><th>Berlaku</th><th>Catatan</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($jadwal as $a)
                            @php
                                $mulai = \Illuminate\Support\Carbon::parse($a->start_date)->toDateString();
                                $akhir = $a->end_date ? \Illuminate\Support\Carbon::parse($a->end_date)->toDateString() : null;
                                $kini = $mulai <= $hari && (! $akhir || $akhir >= $hari);
                            @endphp
                            <tr>
                                <td class="font-weight-bold">{{ $a->shift?->name ?? '–' }} <span class="text-muted font-weight-normal">{{ $jam($a->shift) }}</span> @if ($kini)<span class="badge badge-success">berlaku</span>@endif</td>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($mulai)->format('d/m/Y') }} – {{ $akhir ? \Illuminate\Support\Carbon::parse($akhir)->format('d/m/Y') : 'seterusnya' }}</td>
                                <td class="wrap small">{{ $a->note }}</td>
                                <td class="text-right">
                                    <a href="{{ route('hr.shifts.groups.assignments.edit', $a->id) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                    <form method="POST" action="{{ route('hr.shifts.groups.assignments.destroy', $a->id) }}" class="d-inline">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus jadwal shift ini?')">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada jadwal shift. Anggota grup memakai shift default.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    @if ($shifts->isEmpty())
                        <a href="{{ route('hr.shifts.index') }}">Buat shift dulu</a>
                    @else
                        <form method="POST" action="{{ route('hr.shifts.groups.assignments.store', $g->id) }}" class="form-row align-items-end">
                            @csrf
                            <div class="col-md-4 mb-2"><label class="mb-1">Shift</label>
                                <select name="shift_id" class="form-control" required><option value="">Pilih...</option>
                                    @foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $jam($s) }})</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-2"><label class="mb-1">Mulai</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', $hari) }}" required></div>
                            <div class="col-md-4 mb-2"><label class="mb-1">Sampai (boleh kosong)</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                            <div class="col-md-8 mb-2"><input type="text" name="note" class="form-control" placeholder="Catatan (opsional)" maxlength="500"></div>
                            <div class="col-md-4 mb-2">
                                <div class="custom-control custom-checkbox mb-1"><input type="checkbox" class="custom-control-input" id="as-notify" name="notify" value="1" checked><label class="custom-control-label" for="as-notify">Kabari anggota</label></div>
                                <button class="btn btn-primary btn-block btn-sm"><i class="fas fa-plus"></i> Simpan</button>
                            </div>
                        </form>
                        <small class="text-muted">Periode jadwal dalam satu grup tidak boleh bertumpuk. Untuk ganti shift: isi tanggal "sampai" di jadwal lama, lalu buat jadwal baru.</small>
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h4>Data grup</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('hr.shifts.groups.update', $g->id) }}" class="form-row">
                        @csrf @method('PUT')
                        <div class="col-md-5 mb-2"><input type="text" name="name" class="form-control" value="{{ old('name', $g->name) }}" required maxlength="100"></div>
                        <div class="col-md-5 mb-2"><input type="text" name="description" class="form-control" value="{{ old('description', $g->description) }}" placeholder="Keterangan" maxlength="500"></div>
                        <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Simpan</button></div>
                    </form>
                    <form method="POST" action="{{ route('hr.shifts.groups.destroy', $g->id) }}">@csrf @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm" onclick="return confirm('Hapus grup {{ addslashes($g->name) }}? Jadwal shift grup ikut dihapus dan anggotanya kembali ke shift default.')"><i class="fas fa-trash"></i> Hapus grup</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Anggota ({{ $anggota->count() }})</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0 tw-table">
                        <tbody>
                        @forelse ($anggota as $m)
                            <tr>
                                <td><a href="{{ route('hr.employees.show', $m->id) }}">{{ $m->name }}</a>
                                    <div class="small text-muted">{{ $m->position }}@if ($m->pivot?->start_date || $m->pivot?->end_date) · {{ $m->pivot->start_date ?? '…' }} s/d {{ $m->pivot->end_date ?? '…' }}@endif</div></td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('hr.shifts.groups.detach', [$g->id, $m->id]) }}">@csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" title="Keluarkan" onclick="return confirm('Keluarkan {{ addslashes($m->name) }} dari grup?')"><i class="fas fa-times"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="text-center text-muted py-3">Belum ada anggota.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($calon->isNotEmpty())
                    <div class="card-footer">
                        <form method="POST" action="{{ route('hr.shifts.groups.attach', $g->id) }}">
                            @csrf
                            <label class="mb-1">Tambah anggota</label>
                            <div class="border rounded p-2 mb-2" style="max-height:260px;overflow:auto">
                                @foreach ($calon as $c)
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="cal-{{ $c->id }}" name="user_ids[]" value="{{ $c->id }}">
                                        <label class="custom-control-label" for="cal-{{ $c->id }}">{{ $c->name }} <span class="text-muted small">{{ $c->department }}</span></label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="form-row">
                                <div class="col-6 mb-2"><input type="date" name="start_date" class="form-control form-control-sm" title="Mulai jadi anggota (opsional)"></div>
                                <div class="col-6 mb-2"><input type="date" name="end_date" class="form-control form-control-sm" title="Sampai (opsional)"></div>
                            </div>
                            <button class="btn btn-primary btn-sm btn-block"><i class="fas fa-user-plus"></i> Tambahkan</button>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
