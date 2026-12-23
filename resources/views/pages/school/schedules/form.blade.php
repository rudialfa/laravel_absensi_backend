@extends('layouts.tenant')
@section('title', 'Ubah Jadwal ' . $j->schoolClass?->name)
@section('header-action')
    <a href="{{ route('school.web.schedules.index', ['semester' => $j->semester_id, 'kelas' => $j->school_class_id]) }}" class="btn btn-outline-secondary">&laquo; Jadwal kelas</a>
@endsection
@section('main')
    @php $namaHari = \App\Models\School\ClassSchedule::HARI; @endphp
    <div class="card" style="max-width:820px">
        <form method="POST" action="{{ route('school.web.schedules.update', $j->id) }}">
            @csrf @method('PUT')
            <div class="card-body">
                <p class="text-muted">Kelas <b>{{ $j->schoolClass?->name }}</b> &middot; {{ $j->semester?->academicYear?->name }} semester {{ $j->semester?->number }} ({{ $j->semester?->name }})</p>
                <div class="form-row">
                    <div class="form-group col-md-3"><label>Hari</label>
                        <select name="day_of_week" class="form-control">@foreach ($namaHari as $n => $nama)<option value="{{ $n }}" @selected((int) old('day_of_week', $j->day_of_week) === $n)>{{ $nama }}</option>@endforeach</select></div>
                    <div class="form-group col-md-3"><label>Mulai</label><input type="time" name="start_time" class="form-control" required value="{{ old('start_time', substr($j->start_time, 0, 5)) }}"></div>
                    <div class="form-group col-md-3"><label>Selesai</label><input type="time" name="end_time" class="form-control" required value="{{ old('end_time', substr($j->end_time, 0, 5)) }}"></div>
                    <div class="form-group col-md-3"><label>Ruang</label><input type="text" name="room" class="form-control" maxlength="50" value="{{ old('room', $j->room) }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-3"><label>Jam ke-</label><input type="number" name="period_start" class="form-control" min="1" max="20" value="{{ old('period_start', $j->period_start) }}"></div>
                    <div class="form-group col-md-3"><label>s/d jam ke-</label><input type="number" name="period_end" class="form-control" min="1" max="20" value="{{ old('period_end', $j->period_end) }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6"><label>Mata pelajaran</label>
                        <select name="subject_id" class="form-control">@foreach ($mapel as $m)<option value="{{ $m->id }}" @selected((int) old('subject_id', $j->subject_id) === $m->id)>{{ $m->name }}{{ $m->code ? ' (' . $m->code . ')' : '' }}</option>@endforeach</select></div>
                    <div class="form-group col-md-6"><label>Guru pengampu</label>
                        <select name="teacher_user_id" class="form-control">@foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) old('teacher_user_id', $j->teacher_user_id) === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
                </div>
                <input type="hidden" name="is_active" value="0">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" class="custom-control-input" id="aktif" name="is_active" value="1" @checked(old('is_active', $j->is_active))>
                    <label class="custom-control-label" for="aktif">Jadwal aktif</label>
                </div>
                <small class="text-muted">Jurnal mengajar yang sudah diisi tetap tersimpan walaupun jadwal diubah.</small>
            </div>
            <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
        </form>
    </div>
@endsection
