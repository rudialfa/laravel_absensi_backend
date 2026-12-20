@extends('layouts.tenant')
@section('title', $k ? 'Ubah Kelas ' . $k->name : 'Tambah Kelas')
@section('header-action')
    <a href="{{ $k ? route('school.web.classes.show', $k->id) : route('school.web.classes.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    @php $v = fn ($f, $bawaan = null) => old($f, $k ? $k->{$f} : $bawaan); @endphp
    <div class="card" style="max-width:760px">
        <form method="POST" action="{{ $k ? route('school.web.classes.update', $k->id) : route('school.web.classes.store') }}">
            @csrf
            @if ($k) @method('PUT') @endif
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label>Nama kelas <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ $v('name') }}" required maxlength="50" placeholder="misalnya 7A">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-3">
                        <label>Tingkat <span class="text-danger">*</span></label>
                        <input type="number" name="grade_level" class="form-control @error('grade_level') is-invalid @enderror" value="{{ $v('grade_level') }}" required min="1" max="13">
                        @error('grade_level')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-group col-md-5">
                        <label>Jurusan</label>
                        <input type="text" name="major" class="form-control" value="{{ $v('major') }}" maxlength="50" placeholder="misalnya IPA (opsional)">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Tahun ajaran <span class="text-danger">*</span></label>
                        <select name="academic_year_id" class="form-control" required>
                            @foreach ($semuaTahun as $t)<option value="{{ $t->id }}" @selected((string) $v('academic_year_id', $tahun?->id) === (string) $t->id)>{{ $t->name }}{{ $t->is_active ? ' (aktif)' : '' }}</option>@endforeach
                        </select>
                    </div>
                    @if ($units->count() > 1)
                        <div class="form-group col-md-6">
                            <label>Unit <span class="text-danger">*</span></label>
                            <select name="school_unit_id" class="form-control" required>
                                @foreach ($units as $u)<option value="{{ $u->id }}" @selected((string) $v('school_unit_id') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="school_unit_id" value="{{ $v('school_unit_id', $units->first()?->id) }}">
                    @endif
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Wali kelas</label>
                        <select name="homeroom_user_id" class="form-control @error('homeroom_user_id') is-invalid @enderror">
                            <option value="">Belum ditentukan</option>
                            @foreach ($guru as $g)<option value="{{ $g->id }}" @selected((string) $v('homeroom_user_id') === (string) $g->id)>{{ $g->name }} ({{ $g->role }})</option>@endforeach
                        </select>
                        @if ($guru->isEmpty())<small class="text-muted">Belum ada akun guru. Akun guru dibuat di menu Guru &amp; Staf atau aplikasi HP.</small>@endif
                    </div>
                    <div class="form-group col-md-3">
                        <label>Kapasitas</label>
                        <input type="number" name="capacity" class="form-control" value="{{ $v('capacity') }}" min="1" max="200">
                    </div>
                    @if ($shifts->count())
                        <div class="form-group col-md-3">
                            <label>Shift</label>
                            <select name="school_shift_id" class="form-control">
                                <option value="">–</option>
                                @foreach ($shifts as $sh)<option value="{{ $sh->id }}" @selected((string) $v('school_shift_id') === (string) $sh->id)>{{ $sh->name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                </div>
                <input type="hidden" name="is_active" value="0">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="aktif" name="is_active" value="1" @checked((bool) $v('is_active', true))>
                    <label class="custom-control-label" for="aktif">Kelas aktif</label>
                </div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
@endsection
