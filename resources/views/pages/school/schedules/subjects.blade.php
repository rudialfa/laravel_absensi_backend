@extends('layouts.tenant')
@section('title', 'Mata Pelajaran')
@section('header-action')
    <a href="{{ route('school.web.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Jadwal</a>
@endsection
@section('main')
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr>@if ($units->count() > 1)<th>Unit</th>@endif<th>Kode</th><th>Nama</th><th>Kelompok</th><th>Jadwal aktif</th><th>Aktif</th>@if ($ubah)<th style="min-width:420px">Ubah</th>@endif</tr></thead>
                    <tbody>
                    @forelse ($rows as $m)
                        <tr class="{{ $m->is_active ? '' : 'text-muted' }}">
                            @if ($units->count() > 1)<td class="small">{{ $m->unit?->name }}</td>@endif
                            <td>{{ $m->code }}</td><td class="font-weight-bold">{{ $m->name }}</td><td class="small">{{ $m->group }}</td>
                            <td>{{ $m->schedules_count }}</td>
                            <td>{!! $m->is_active ? '<span class="badge badge-success">ya</span>' : '<span class="badge badge-light">tidak</span>' !!}</td>
                            @if ($ubah)
                                <td>
                                    <form method="POST" action="{{ route('school.web.schedules.subjects.update', $m->id) }}" class="form-inline">
                                        @csrf @method('PUT')
                                        <input type="text" name="code" class="form-control form-control-sm mr-1" maxlength="20" value="{{ $m->code }}" placeholder="Kode" style="width:70px">
                                        <input type="text" name="name" class="form-control form-control-sm mr-1" maxlength="100" required value="{{ $m->name }}" style="width:150px">
                                        <input type="text" name="group" class="form-control form-control-sm mr-1" maxlength="50" value="{{ $m->group }}" placeholder="Kelompok" style="width:90px">
                                        <input type="hidden" name="is_active" value="0">
                                        <div class="custom-control custom-checkbox mr-2">
                                            <input type="checkbox" class="custom-control-input" id="mapelAktif{{ $m->id }}" name="is_active" value="1" @checked($m->is_active)>
                                            <label class="custom-control-label" for="mapelAktif{{ $m->id }}">aktif</label>
                                        </div>
                                        <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada mata pelajaran.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($ubah)
            <div class="card-footer">
                <form method="POST" action="{{ route('school.web.schedules.subjects.store') }}" class="form-row">
                    @csrf
                    @if ($units->count() > 1)
                        <div class="col-md-3 mb-2"><select name="school_unit_id" class="form-control" required>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-2 mb-2"><input type="text" name="code" class="form-control" maxlength="20" placeholder="Kode, misal MTK" value="{{ old('code') }}"></div>
                    <div class="col-md-3 mb-2"><input type="text" name="name" class="form-control" maxlength="100" required placeholder="Nama mata pelajaran" value="{{ old('name') }}"></div>
                    <div class="col-md-2 mb-2"><input type="text" name="group" class="form-control" maxlength="50" placeholder="Kelompok (opsional)" value="{{ old('group') }}"></div>
                    <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-plus"></i> Tambah</button></div>
                </form>
                <small class="text-muted">Nama dan kode mapel tidak boleh dobel dalam satu unit. Mapel yang tidak dipakai lagi cukup dinonaktifkan; jadwal & jurnal lamanya tetap tersimpan.</small>
            </div>
        @endif
    </div>
@endsection
