@extends('layouts.tenant')
@section('title', 'Kegiatan')
@section('header-action')
    <a href="{{ route('school.web.activities.recap') }}" class="btn btn-outline-primary"><i class="fas fa-chart-bar"></i> Rekap kehadiran</a>
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\ActivityController::class;
        $hari = \App\Models\School\ClassSchedule::HARI;
    @endphp
    <ul class="nav nav-pills mb-3">
        <li class="nav-item"><a class="nav-link {{ $kategori === '' ? 'active' : '' }}" href="{{ route('school.web.activities.index') }}">Semua</a></li>
        @foreach ($C::KATEGORI as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $kategori === $k ? 'active' : '' }}" href="{{ route('school.web.activities.index', ['kategori' => $k]) }}">{{ $v }}</a></li>
        @endforeach
    </ul>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Kegiatan</th><th>Kategori</th><th>Peserta</th><th>Jadwal</th><th>Pembina</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $k)
                        <tr class="{{ $k->is_active ? '' : 'text-muted' }}">
                            <td><a href="{{ route('school.web.activities.show', $k->id) }}" class="font-weight-bold">{{ $k->name }}</a>
                                @if ($k->is_mandatory)<span class="badge badge-warning">wajib</span>@endif
                                @if ($units->count() > 1 && $k->unit)<div class="small text-muted">{{ $k->unit->name }}</div>@endif</td>
                            <td>{{ $C::KATEGORI[$k->category] ?? $k->category }}</td>
                            <td class="small">{{ $C::CAKUPAN[$k->participant_scope] ?? $k->participant_scope }}{{ $k->participant_scope === 'anggota' ? ' (' . $k->anggota_count . ')' : '' }}</td>
                            <td class="small">
                                @forelse ($k->schedules->sortBy([['day_of_week', 'asc'], ['start_time', 'asc']]) as $j)
                                    <div>{{ $j->day_of_week ? $hari[$j->day_of_week] : 'Setiap hari' }} {{ substr($j->start_time, 0, 5) }}–{{ substr($j->end_time, 0, 5) }}</div>
                                @empty
                                    <span class="text-muted">belum ada</span>
                                @endforelse
                            </td>
                            <td class="small">{{ $k->supervisor?->name }}</td>
                            <td>{!! $k->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada kegiatan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($ubah)
        <div class="card" style="max-width:900px">
            <div class="card-header"><h4>Tambah kegiatan</h4></div>
            <form method="POST" action="{{ route('school.web.activities.store') }}">
                @csrf
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-5"><label>Nama kegiatan</label><input type="text" name="name" class="form-control" maxlength="150" required value="{{ old('name') }}" placeholder="misal Pramuka, Sholat Dhuha"></div>
                        <div class="form-group col-md-3"><label>Kategori</label>
                            <select name="category" class="form-control">@foreach ($C::KATEGORI as $k => $v)<option value="{{ $k }}" @selected(old('category') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group col-md-4"><label>Peserta</label>
                            <select name="participant_scope" class="form-control">@foreach ($C::CAKUPAN as $k => $v)<option value="{{ $k }}" @selected(old('participant_scope') === $k)>{{ $v }}</option>@endforeach</select></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Pembina</label>
                            <select name="supervisor_user_id" class="form-control"><option value="">—</option>@foreach ($pembina as $p)<option value="{{ $p->id }}" @selected((int) old('supervisor_user_id') === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                        @if ($units->count() > 1)
                            <div class="form-group col-md-4"><label>Unit</label>
                                <select name="school_unit_id" class="form-control"><option value="">Semua unit</option>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                        @endif
                        <div class="form-group col-md-2"><label>Tap dibuka (menit sebelum)</label><input type="number" name="open_before_minutes" class="form-control" min="0" max="240" value="{{ old('open_before_minutes', 15) }}"></div>
                        <div class="form-group col-md-2"><label>Terlambat sesudah (menit)</label><input type="number" name="late_after_minutes" class="form-control" min="0" max="240" value="{{ old('late_after_minutes', 10) }}"></div>
                    </div>
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="wajib" name="is_mandatory" value="1" @checked(old('is_mandatory'))>
                        <label class="custom-control-label" for="wajib">Wajib: peserta yang tidak tap setelah sesi selesai otomatis alpa (atau izin/sakit bila ada izin disetujui)</label>
                    </div>
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="libur" name="skip_holidays" value="1" @checked(old('skip_holidays', true))>
                        <label class="custom-control-label" for="libur">Tidak berlangsung pada hari libur sekolah</label>
                    </div>
                </div>
                <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Tambah kegiatan</button></div>
            </form>
        </div>
    @endif
@endsection
