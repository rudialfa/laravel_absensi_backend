@extends('layouts.tenant')
@section('title', $s ? 'Ubah Jadwal' : 'Buat Jadwal')
@php
    $lokal = fn ($v) => $v ? str_replace(' ', 'T', substr((string) $v, 0, 16)) : '';
    $pengingat = (array) old('reminder_offsets', $s['reminder_offsets'] ?? [60]);
    $peserta = array_map('intval', (array) old('participants', []));
    $ulang = (bool) old('is_recurring', $s['is_recurring'] ?? false);
@endphp
@section('header-action')<a href="{{ $s ? route('hr.schedules.show', $s['id']) : route('hr.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>@endsection
@section('main')
    <div class="card" style="max-width:820px">
        <form method="POST" action="{{ $s ? route('hr.schedules.update', $s['id']) : route('hr.schedules.store') }}">
            @csrf @if ($s) @method('PUT') @endif
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-md-8"><label>Judul <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $s['title'] ?? '') }}" required maxlength="255">@error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-4"><label>Jenis</label>
                        <select name="type" class="form-control">@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', $s['type'] ?? 'meeting') === $k)>{{ $v }}</option>@endforeach</select></div>
                </div>
                <div class="form-group"><label>Untuk karyawan (pemilik jadwal) <span class="text-danger">*</span></label>
                    <select name="user_id" class="form-control @error('user_id') is-invalid @enderror" required><option value="">Pilih...</option>
                        @foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) old('user_id', $s['user_id'] ?? 0) === (int) $k->id)>{{ $k->name }}{{ $k->department ? ' — ' . $k->department : '' }}</option>@endforeach
                    </select>@error('user_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Mulai <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="start_datetime" class="form-control @error('start_datetime') is-invalid @enderror" value="{{ old('start_datetime', $lokal($s['start_datetime'] ?? null)) }}" required>@error('start_datetime')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="form-group col-md-6"><label>Selesai</label>
                        <input type="datetime-local" name="end_datetime" class="form-control" value="{{ old('end_datetime', $lokal($s['end_datetime'] ?? null)) }}"></div>
                </div>
                <div class="form-group"><label>Tempat</label><input type="text" name="location_name" class="form-control" value="{{ old('location_name', $s['location']['name'] ?? '') }}" maxlength="255" placeholder="mis. Ruang rapat lt. 2"></div>
                <div class="form-group"><label>Keterangan</label><textarea name="description" class="form-control" rows="3" style="height:auto">{{ old('description', $s['description'] ?? '') }}</textarea></div>
                <div class="form-group"><label class="d-block">Pengingat di aplikasi</label>
                    @foreach (\App\Http\Controllers\Web\Hr\HrScheduleController::PENGINGAT as $m => $l)
                        <div class="custom-control custom-checkbox custom-control-inline"><input type="checkbox" class="custom-control-input" id="rm-{{ $m }}" name="reminder_offsets[]" value="{{ $m }}" @checked(in_array($m, array_map('intval', $pengingat), true))><label class="custom-control-label" for="rm-{{ $m }}">{{ $l }} sebelum</label></div>
                    @endforeach
                </div>
                <div class="form-group">
                    <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="ulang" name="is_recurring" value="1" @checked($ulang)><label class="custom-control-label" for="ulang">Berulang</label></div>
                    <div class="form-row mt-2">
                        <div class="col-6"><select name="recurrence_type" class="form-control"><option value="">Pola...</option>@foreach (['daily' => 'Setiap hari', 'weekly' => 'Setiap minggu', 'monthly' => 'Setiap bulan'] as $k => $v)<option value="{{ $k }}" @selected(old('recurrence_type', $s['recurrence_type'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="col-6"><input type="date" name="recurrence_end_date" class="form-control" value="{{ old('recurrence_end_date', $s['recurrence_end_date'] ?? '') }}" title="Berulang sampai"></div>
                    </div>
                </div>
                @unless ($s)
                    <div class="form-group"><label>Undang peserta lain</label>
                        <div class="border rounded p-2" style="max-height:220px;overflow:auto">
                            @foreach ($karyawan as $k)
                                <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="ps-{{ $k->id }}" name="participants[]" value="{{ $k->id }}" @checked(in_array((int) $k->id, $peserta, true))><label class="custom-control-label" for="ps-{{ $k->id }}">{{ $k->name }} <span class="small text-muted">{{ $k->department }}</span></label></div>
                            @endforeach
                        </div>
                    </div>
                @endunless
                <p class="small text-muted mb-0">Pemilik jadwal & peserta menerima notifikasi di aplikasi HP. Waktu dalam {{ config('app.timezone') }}.</p>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button></div>
        </form>
    </div>
@endsection
