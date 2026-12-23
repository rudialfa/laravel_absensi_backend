@extends('layouts.tenant')
@section('title', $n ? 'Ubah Catatan' : 'Tulis Catatan Santri')
@section('header-action')
    <a href="{{ route('pondok.web.notes.index') }}" class="btn btn-outline-secondary">&laquo; Catatan</a>
@endsection
@section('main')
    <form method="POST" action="{{ $n ? route('pondok.web.notes.update', $n->id) : route('pondok.web.notes.store') }}" enctype="multipart/form-data" style="max-width:760px">
        @csrf @if ($n) @method('PUT') @endif
        <div class="card">
            <div class="card-body">
                @if ($n)
                    <p>Untuk <b>{{ $n->user?->name }}</b></p>
                @else
                    <div class="form-group"><label>Santri <span class="text-danger">*</span></label>
                        <select name="user_id" class="form-control" required><option value="">Pilih santri</option>
                            @foreach ($santriList as $s)<option value="{{ $s->id }}" @selected((int) old('user_id', $santriId) === $s->id)>{{ $s->name }}{{ $s->department ? ' · ' . $s->department : '' }}</option>@endforeach</select></div>
                @endif
                <div class="form-row">
                    <div class="form-group col-md-4"><label>Jenis</label><select name="type" class="form-control">
                        @foreach (\App\Models\Note::TYPE_LABELS as $k => $v)<option value="{{ $k }}" @selected(old('type', $n?->type ?? 'general') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="form-group col-md-8"><label>Judul <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" maxlength="255" required value="{{ old('title', $n?->title) }}">
                        @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="form-group"><label>Isi catatan <span class="text-danger">*</span></label>
                    <textarea name="note" class="form-control @error('note') is-invalid @enderror" rows="4" required style="height:auto">{{ old('note', $n?->note) }}</textarea>
                    @error('note')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Target</label><input type="text" name="target_achievement" class="form-control" value="{{ old('target_achievement', $n?->target_achievement) }}"></div>
                    <div class="form-group col-md-6"><label>Alasan</label><input type="text" name="reason" class="form-control" value="{{ old('reason', $n?->reason) }}"></div>
                </div>
                <div class="form-group mb-0"><label>Gambar (opsional, jpg/png maks. 2 MB)</label><input type="file" name="image_url" class="form-control-file" accept=".jpg,.jpeg,.png">
                    @if ($n?->image_url)<small class="text-muted">Gambar sekarang: <a href="{{ $n->image_full_url }}" target="_blank" rel="noopener">lihat</a> (unggah baru untuk mengganti)</small>@endif</div>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary">{{ $n ? 'Simpan' : 'Kirim ke santri' }}</button></div>
        </div>
    </form>
@endsection
