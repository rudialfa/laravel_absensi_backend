{{-- W9b: form hari libur. Butuh $h (CompanyHoliday|null), $aksi --}}
<form method="POST" action="{{ $aksi }}">
    @csrf @if ($h) @method('PUT') @endif
    <div class="card-body">
        <div class="form-group"><label>Nama <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="255" required value="{{ old('name', $h?->name) }}">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="form-row">
            <div class="form-group col-6"><label>Mulai</label><input type="date" name="start_date" class="form-control @error('start_date') is-invalid @enderror" required value="{{ old('start_date', $h?->start_date?->format('Y-m-d')) }}"></div>
            <div class="form-group col-6"><label>Selesai</label><input type="date" name="end_date" class="form-control @error('end_date') is-invalid @enderror" value="{{ old('end_date', $h?->end_date?->format('Y-m-d')) }}">
                @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
        <div class="form-group"><label>Jenis</label><select name="type" class="form-control">
            @foreach (\App\Http\Controllers\Web\Pondok\PondokHolidayController::JENIS as $k => $v)<option value="{{ $k }}" @selected(old('type', $h?->type ?? 'company') === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="form-group mb-0"><label>Keterangan</label><input type="text" name="note" class="form-control" value="{{ old('note', $h?->note) }}"></div>
    </div>
    <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
</form>
