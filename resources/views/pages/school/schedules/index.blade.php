@extends('layouts.tenant')
@section('title', 'Jadwal Pelajaran')
@section('header-action')
    <a href="{{ route('school.web.schedules.subjects') }}" class="btn btn-outline-primary"><i class="fas fa-book"></i> Mata pelajaran</a>
    <a href="{{ route('school.web.schedules.journal') }}" class="btn btn-outline-primary"><i class="fas fa-clipboard-list"></i> Jurnal mengajar</a>
    @if ($ubah)<a href="{{ route('school.web.schedules.import', array_filter(['semester' => $semester?->id])) }}" class="btn btn-outline-success"><i class="fas fa-file-import"></i> Impor Excel</a>@endif
@endsection
@section('main')
    @php $namaHari = \App\Models\School\ClassSchedule::HARI; @endphp
    @if (! $semester)
        <div class="card"><div class="card-body text-center py-5">
            <p class="mb-2">Belum ada semester. Jadwal pelajaran berlaku per semester.</p>
            <a href="{{ route('school.web.classes.years') }}" class="btn btn-primary">Buat tahun ajaran &amp; semester</a>
        </div></div>
    @else
        <div class="card">
            <div class="card-body pb-2">
                <form class="form-row" method="GET">
                    <div class="col-md-3 mb-2">
                        <select name="semester" class="form-control" onchange="this.form.submit()">
                            @foreach ($semesters as $sm)
                                <option value="{{ $sm->id }}" @selected($sm->id === $semester->id)>{{ $sm->academicYear?->name }} smt {{ $sm->number }} ({{ $sm->name }}){{ $sm->is_active && $sm->academicYear?->is_active ? ' - aktif' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <select name="kelas" class="form-control" onchange="this.form.guru.value='';this.form.submit()">
                            <option value="">— per kelas —</option>
                            @foreach ($kelasList as $k)<option value="{{ $k->id }}" @selected($kelas?->id === $k->id)>Kelas {{ $k->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <select name="guru" class="form-control" onchange="this.form.kelas.value='';this.form.submit()">
                            <option value="">— per guru —</option>
                            @foreach ($guruList as $g)<option value="{{ $g->id }}" @selected($guru?->id === $g->id)>{{ $g->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-3 mb-2 d-flex align-items-center">
                        <div class="custom-control custom-checkbox mr-3">
                            <input type="checkbox" class="custom-control-input" id="nonaktif" name="nonaktif" value="1" @checked($nonaktif) onchange="this.form.submit()">
                            <label class="custom-control-label" for="nonaktif">tampilkan nonaktif</label>
                        </div>
                        <a href="{{ route('school.web.schedules.export', array_filter(['semester' => $semester->id, 'kelas' => $kelas?->id])) }}" class="btn btn-sm btn-success ml-auto"><i class="fas fa-file-excel"></i> Unduh</a>
                    </div>
                </form>
            </div>
        </div>

        <h6 class="mb-3">{{ $guru ? 'Jadwal mengajar ' . $guru->name : ($kelas ? 'Jadwal kelas ' . $kelas->name : 'Belum ada kelas di tahun ajaran semester ini') }}
            <small class="text-muted">&middot; {{ $jumlah }} jam pelajaran</small></h6>
        <div class="row">
            @foreach ($hari as $h)
                <div class="col-lg-4 col-md-6 mb-3">
                    <div class="card mb-0 h-100">
                        <div class="card-header py-2" style="min-height:auto"><h4>{{ $namaHari[$h] }}</h4></div>
                        <div class="card-body p-2">
                            @forelse ($jadwal->get($h, collect()) as $j)
                                <div class="border rounded p-2 mb-2 {{ $j->is_active ? '' : 'bg-light text-muted' }}">
                                    <div class="d-flex justify-content-between">
                                        <span class="font-weight-bold">{{ substr($j->start_time, 0, 5) }}–{{ substr($j->end_time, 0, 5) }}
                                            @if ($j->period_start)<small class="text-muted">jam {{ $j->period_start }}{{ $j->period_end && $j->period_end !== $j->period_start ? '-' . $j->period_end : '' }}</small>@endif</span>
                                        @if (! $j->is_active)<span class="badge badge-light">nonaktif</span>@endif
                                    </div>
                                    <div>{{ $j->subject?->name }}</div>
                                    <div class="small text-muted">{{ $guru ? 'Kelas ' . $j->schoolClass?->name : $j->teacher?->name }}{{ $j->room ? ' · ' . $j->room : '' }}</div>
                                    @if ($ubah)
                                        <div class="mt-1">
                                            <a href="{{ route('school.web.schedules.edit', $j->id) }}" class="btn btn-sm btn-link p-0 mr-2">Ubah</a>
                                            <form method="POST" action="{{ route('school.web.schedules.destroy', $j->id) }}" class="d-inline" onsubmit="return confirm('Hapus jadwal ini? Jadwal yang sudah punya jurnal mengajar hanya dinonaktifkan.')">
                                                @csrf @method('DELETE') <button class="btn btn-sm btn-link text-danger p-0">Hapus</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <div class="small text-muted p-1">–</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($ubah && $kelas)
            <div class="card" style="max-width:900px">
                <div class="card-header"><h4>Tambah jadwal kelas {{ $kelas->name }}</h4></div>
                @if ($mapel->isEmpty())
                    <div class="card-body"><p class="mb-0">Belum ada mata pelajaran untuk unit kelas ini. <a href="{{ route('school.web.schedules.subjects') }}">Tambah mapel dulu</a>.</p></div>
                @else
                    <form method="POST" action="{{ route('school.web.schedules.store') }}">
                        @csrf
                        <input type="hidden" name="semester_id" value="{{ $semester->id }}">
                        <input type="hidden" name="school_class_id" value="{{ $kelas->id }}">
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-2"><label>Hari</label>
                                    <select name="day_of_week" class="form-control">@foreach ([1, 2, 3, 4, 5, 6, 7] as $h)<option value="{{ $h }}" @selected((int) old('day_of_week', 1) === $h)>{{ $namaHari[$h] }}</option>@endforeach</select></div>
                                <div class="form-group col-md-2"><label>Mulai</label><input type="time" name="start_time" class="form-control" required value="{{ old('start_time') }}"></div>
                                <div class="form-group col-md-2"><label>Selesai</label><input type="time" name="end_time" class="form-control" required value="{{ old('end_time') }}"></div>
                                <div class="form-group col-md-3"><label>Jam ke- <small class="text-muted">(opsional)</small></label>
                                    <div class="d-flex"><input type="number" name="period_start" class="form-control mr-1" min="1" max="20" value="{{ old('period_start') }}">
                                        <input type="number" name="period_end" class="form-control" min="1" max="20" value="{{ old('period_end') }}" placeholder="s/d"></div></div>
                                <div class="form-group col-md-3"><label>Ruang</label><input type="text" name="room" class="form-control" maxlength="50" value="{{ old('room') }}"></div>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-6 mb-0"><label>Mata pelajaran</label>
                                    <select name="subject_id" class="form-control" required>@foreach ($mapel as $m)<option value="{{ $m->id }}" @selected((int) old('subject_id') === $m->id)>{{ $m->name }}{{ $m->code ? ' (' . $m->code . ')' : '' }}</option>@endforeach</select></div>
                                <div class="form-group col-md-6 mb-0"><label>Guru pengampu</label>
                                    <select name="teacher_user_id" class="form-control" required>@foreach ($guruList as $g)<option value="{{ $g->id }}" @selected((int) old('teacher_user_id') === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
                            </div>
                            <small class="text-muted">Jam yang bertumpuk dengan jadwal lain di kelas yang sama, atau dengan jadwal mengajar guru yang sama, ditolak.</small>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-plus"></i> Tambah jadwal</button></div>
                    </form>
                @endif
            </div>
        @endif
    @endif
@endsection
