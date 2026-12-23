@extends('layouts.tenant')
@section('title', $s ? 'Ubah Jadwal' : 'Buat Jadwal')
@php $C = \App\Http\Controllers\Web\Pondok\PondokScheduleController::class; $offs = old('reminder_offsets', $s?->reminder_offsets ?? [60]); @endphp
@section('header-action')
    <a href="{{ $s ? route('pondok.web.schedules.show', $s->id) : route('pondok.web.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    <form method="POST" action="{{ $s ? route('pondok.web.schedules.update', $s->id) : route('pondok.web.schedules.store') }}" style="max-width:820px">
        @csrf @if ($s) @method('PUT') @endif
        <div class="card">
            <div class="card-body">
                <div class="form-group"><label>Judul <span class="text-danger">*</span></label>
                    <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="255" required value="{{ old('title', $s?->title) }}">
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Jenis</label><select name="type" class="form-control">
                        @foreach (\App\Models\Schedule::TYPE_LABELS as $k => $v)<option value="{{ $k }}" @selected(old('type', $s?->type ?? 'meeting') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="form-group col-md-4"><label>Mulai <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="start_datetime" class="form-control @error('start_datetime') is-invalid @enderror" required value="{{ old('start_datetime', $s?->start_datetime?->format('Y-m-d\TH:i')) }}">
                        @error('start_datetime')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-4"><label>Selesai</label>
                        <input type="datetime-local" name="end_datetime" class="form-control @error('end_datetime') is-invalid @enderror" value="{{ old('end_datetime', $s?->end_datetime?->format('Y-m-d\TH:i')) }}">
                        @error('end_datetime')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Penanggung jawab</label><select name="user_id" class="form-control">
                        @foreach ($orang as $o)<option value="{{ $o->id }}" @selected((int) old('user_id', $s?->user_id ?? auth()->id()) === $o->id)>{{ $o->name }} ({{ $o->role }})</option>@endforeach</select></div>
                    <div class="form-group col-md-6"><label>Tempat</label><input type="text" name="location_name" class="form-control" value="{{ old('location_name', $s?->location['name'] ?? '') }}"></div>
                </div>
                <div class="form-group"><label>Keterangan</label><textarea name="description" class="form-control" rows="3" style="height:auto">{{ old('description', $s?->description) }}</textarea></div>
                <div class="form-group"><label class="d-block">Pengingat</label>
                    @foreach ($C::PENGINGAT as $m => $v)<div class="custom-control custom-checkbox custom-control-inline">
                        <input type="checkbox" class="custom-control-input" id="r{{ $m }}" name="reminder_offsets[]" value="{{ $m }}" @checked(in_array($m, array_map('intval', (array) $offs), true))>
                        <label class="custom-control-label" for="r{{ $m }}">{{ $v }} sebelum</label></div>@endforeach</div>
                @unless ($s)
                    <div class="form-group mb-0"><label>Peserta (santri / ustadz)</label>
                        <select name="participants[]" class="form-control" multiple size="8">
                            @foreach ($orang as $o)<option value="{{ $o->id }}" @selected(in_array($o->id, array_map('intval', (array) old('participants', [])), true))>{{ $o->name }} ({{ $o->role }}{{ $o->department ? ', ' . $o->department : '' }})</option>@endforeach
                        </select><small class="text-muted">Tahan Ctrl untuk memilih lebih dari satu. Peserta bisa ditambah nanti.</small></div>
                @endunless
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
        </div>
    </form>
@endsection
