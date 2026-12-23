@extends('layouts.tenant')
@section('title', $d->name)
@section('header-action')
    <a href="{{ route('school.web.boarding.index') }}" class="btn btn-outline-secondary">&laquo; Asrama</a>
    <a href="{{ route('school.web.boarding.outside', ['asrama' => $d->id]) }}" class="btn btn-outline-primary">Keluar-masuk</a>
    <a href="{{ route('school.web.boarding.recap', ['asrama' => $d->id]) }}" class="btn btn-outline-primary">Rekap</a>
@endsection
@section('main')
    @php $J = \App\Http\Controllers\Web\School\BoardingController::JENIS; @endphp
    <div class="row">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>{{ $J[$d->gender ?? ''] ?? '' }} &middot; {{ $penghuni->count() }} penghuni</h4>
                    <div class="card-header-action">{!! $d->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}</div></div>
                @if ($ubah)
                    <form method="POST" action="{{ route('school.web.boarding.update', $d->id) }}">
                        @csrf @method('PUT')
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-6"><label>Nama</label><input type="text" name="name" class="form-control" maxlength="100" required value="{{ $d->name }}"></div>
                                <div class="form-group col-md-3"><label>Jenis</label><select name="gender" class="form-control">@foreach ($J as $k => $v)<option value="{{ $k }}" @selected(($d->gender ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
                                <div class="form-group col-md-3"><label>Jam malam</label><input type="time" name="curfew_time" class="form-control" value="{{ $d->curfew_time ? substr($d->curfew_time, 0, 5) : '' }}"></div>
                            </div>
                            <div class="form-group"><label>Pengasuh / musyrif</label>
                                <select name="supervisor_user_id" class="form-control"><option value="">—</option>@foreach ($pengasuh as $p)<option value="{{ $p->id }}" @selected((int) $d->supervisor_user_id === $p->id)>{{ $p->name }} ({{ $p->role }})</option>@endforeach</select></div>
                            <input type="hidden" name="school_unit_id" value="{{ $d->school_unit_id }}">
                            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="aktif" name="is_active" value="1" @checked($d->is_active)><label class="custom-control-label" for="aktif">Asrama aktif (hanya bisa dinonaktifkan bila sudah kosong)</label></div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
                    </form>
                @else
                    <div class="card-body"><p class="mb-1">Pengasuh: {{ $d->supervisor?->name ?? '—' }}</p><p class="mb-0">Jam malam: {{ $d->curfew_time ? substr($d->curfew_time, 0, 5) : '–' }}</p></div>
                @endif
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header"><h4>Kamar</h4></div>
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Kamar</th><th>Terisi</th>@if ($ubah)<th>Ubah</th>@else<th>Kapasitas</th>@endif</tr></thead>
                        <tbody>
                        @forelse ($d->rooms as $r)
                            <tr class="{{ $r->is_active ? '' : 'text-muted' }}">
                                <td class="font-weight-bold">{{ $r->name }}</td>
                                <td>{{ $terisi[$r->id] ?? 0 }}{{ $r->capacity ? ' / ' . $r->capacity : '' }}</td>
                                @if ($ubah)
                                    <td>
                                        <form method="POST" action="{{ route('school.web.boarding.rooms.update', $r->id) }}" class="form-inline">
                                            @csrf @method('PUT')
                                            <input type="text" name="name" class="form-control form-control-sm mr-1" maxlength="50" value="{{ $r->name }}" style="width:90px">
                                            <input type="number" name="capacity" class="form-control form-control-sm mr-1" min="1" max="500" value="{{ $r->capacity }}" placeholder="bebas" style="width:70px">
                                            <input type="hidden" name="is_active" value="0">
                                            <div class="custom-control custom-checkbox mr-1"><input type="checkbox" class="custom-control-input" id="kamar{{ $r->id }}" name="is_active" value="1" @checked($r->is_active)><label class="custom-control-label" for="kamar{{ $r->id }}">aktif</label></div>
                                            <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                        </form>
                                    </td>
                                @else
                                    <td>{{ $r->capacity ?? 'bebas' }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">Belum ada kamar (penghuni boleh tanpa kamar).</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($ubah)
                    <div class="card-footer">
                        <form method="POST" action="{{ route('school.web.boarding.rooms.store', $d->id) }}" class="form-row">
                            @csrf
                            <div class="col-5 mb-1"><input type="text" name="name" class="form-control form-control-sm" maxlength="50" required placeholder="Nama kamar"></div>
                            <div class="col-4 mb-1"><input type="number" name="capacity" class="form-control form-control-sm" min="1" max="500" placeholder="Kapasitas"></div>
                            <div class="col-3 mb-1"><button class="btn btn-sm btn-primary btn-block">+ Kamar</button></div>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h4>Penghuni</h4></div>
        @if ($ubah && $d->is_active)
            <div class="card-body pb-0">
                <form method="POST" action="{{ route('school.web.boarding.residents.store', $d->id) }}" class="form-row">
                    @csrf
                    <div class="col-md-3 mb-2"><input type="text" name="nis" class="form-control" maxlength="30" placeholder="NIS santri" value="{{ old('nis') }}"></div>
                    <div class="col-md-3 mb-2"><select name="room_id" class="form-control"><option value="">Tanpa kamar</option>@foreach ($d->rooms->where('is_active', true) as $r)<option value="{{ $r->id }}">Kamar {{ $r->name }}</option>@endforeach</select></div>
                    <div class="col-md-3 mb-2"><input type="date" name="date" class="form-control" value="{{ $hariIni }}"></div>
                    <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-user-plus"></i> Tempatkan</button></div>
                </form>
                <small class="text-muted d-block mb-2">Santri yang sedang tinggal di asrama / kamar lain otomatis dipindah (masa tinggal lama ditutup).</small>
            </div>
        @endif
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>NIS</th><th>Nama</th><th>Kelas</th><th>Kamar</th><th>Sejak</th><th>Posisi</th>@if ($ubah)<th style="min-width:300px"></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($penghuni as $p)
                        <tr>
                            <td>{{ $p->student?->nis }}</td><td>{{ $p->student?->name }}</td><td>{{ $p->student?->currentClass?->name }}</td>
                            <td>{{ $p->room?->name ?? '–' }}</td><td class="small">{{ $p->start_date?->format('d/m/Y') }}</td>
                            <td>{!! isset($diLuar[$p->student_id]) ? '<span class="badge badge-warning">di luar</span>' : '<span class="badge badge-light">di asrama</span>' !!}</td>
                            @if ($ubah)
                                <td class="text-right">
                                    <form method="POST" action="{{ route('school.web.boarding.residents.store', $d->id) }}" class="d-inline-flex">
                                        @csrf <input type="hidden" name="student_id" value="{{ $p->student_id }}">
                                        <select name="room_id" class="form-control form-control-sm mr-1" style="width:120px"><option value="">Tanpa kamar</option>@foreach ($d->rooms->where('is_active', true) as $r)<option value="{{ $r->id }}" @selected($p->dorm_room_id === $r->id)>{{ $r->name }}</option>@endforeach</select>
                                        <button class="btn btn-sm btn-outline-primary mr-2">Pindah</button>
                                    </form>
                                    <form method="POST" action="{{ route('school.web.boarding.residents.release', $p->student_id) }}" class="d-inline" onsubmit="return confirm('Keluarkan {{ addslashes((string) $p->student?->name) }} dari asrama?')">
                                        @csrf <button class="btn btn-sm btn-link text-danger p-0">Keluar asrama</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada penghuni.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
