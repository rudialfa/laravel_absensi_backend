@extends('layouts.tenant')
@section('title', 'Ubah Jadwal Shift Grup')
@section('header-action')<a href="{{ route('hr.shifts.groups.show', $g->id) }}" class="btn btn-outline-secondary">&laquo; {{ $g->name }}</a>@endsection
@section('main')
    <div class="card" style="max-width:640px">
        <form method="POST" action="{{ route('hr.shifts.groups.assignments.update', $a->id) }}">
            @csrf @method('PUT')
            <div class="card-body">
                <div class="form-group"><label>Shift</label>
                    <select name="shift_id" class="form-control" required>
                        @foreach ($shifts as $s)<option value="{{ $s->id }}" @selected((int) old('shift_id', $a->shift_id) === (int) $s->id)>{{ $s->name }} ({{ substr((string) $s->start_time, 0, 5) }}–{{ substr((string) $s->end_time, 0, 5) }})</option>@endforeach
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', \Illuminate\Support\Carbon::parse($a->start_date)->toDateString()) }}" required></div>
                    <div class="form-group col-6"><label>Sampai (kosong = seterusnya)</label><input type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" value="{{ old('end_date', $a->end_date ? \Illuminate\Support\Carbon::parse($a->end_date)->toDateString() : '') }}">@error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="form-group"><label>Catatan</label><input type="text" name="note" class="form-control" value="{{ old('note', $a->note) }}" maxlength="500"></div>
                <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="ae-notify" name="notify" value="1" checked><label class="custom-control-label" for="ae-notify">Kabari anggota bila shift / tanggal berubah</label></div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
@endsection
