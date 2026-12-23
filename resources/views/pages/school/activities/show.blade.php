@extends('layouts.tenant')
@section('title', $k->name)
@section('header-action')
    <a href="{{ route('school.web.activities.index') }}" class="btn btn-outline-secondary">&laquo; Kegiatan</a>
    <a href="{{ route('school.web.activities.attendance', $k->id) }}" class="btn btn-primary"><i class="fas fa-clipboard-check"></i> Kehadiran</a>
    <a href="{{ route('school.web.activities.recap', ['kegiatan' => $k->id]) }}" class="btn btn-outline-primary">Rekap</a>
@endsection
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\ActivityController::class;
        $hari = \App\Models\School\ClassSchedule::HARI;
    @endphp
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>{{ $C::KATEGORI[$k->category] ?? $k->category }} &middot; {{ $C::CAKUPAN[$k->participant_scope] ?? $k->participant_scope }}</h4>
                    <div class="card-header-action">{!! $k->is_active ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">nonaktif</span>' !!}
                        @if ($k->is_mandatory)<span class="badge badge-warning">wajib</span>@endif</div></div>
                @if ($ubah)
                    <form method="POST" action="{{ route('school.web.activities.update', $k->id) }}">
                        @csrf @method('PUT')
                        <div class="card-body">
                            <div class="form-row">
                                <div class="form-group col-md-6"><label>Nama</label><input type="text" name="name" class="form-control" maxlength="150" required value="{{ old('name', $k->name) }}"></div>
                                <div class="form-group col-md-3"><label>Kategori</label>
                                    <select name="category" class="form-control">@foreach ($C::KATEGORI as $kk => $v)<option value="{{ $kk }}" @selected(old('category', $k->category) === $kk)>{{ $v }}</option>@endforeach</select></div>
                                <div class="form-group col-md-3"><label>Peserta</label>
                                    <select name="participant_scope" class="form-control">@foreach ($C::CAKUPAN as $kk => $v)<option value="{{ $kk }}" @selected(old('participant_scope', $k->participant_scope) === $kk)>{{ $v }}</option>@endforeach</select></div>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-4"><label>Pembina</label>
                                    <select name="supervisor_user_id" class="form-control"><option value="">—</option>@foreach ($pembina as $p)<option value="{{ $p->id }}" @selected((int) old('supervisor_user_id', $k->supervisor_user_id) === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                                @if ($units->count() > 1)
                                    <div class="form-group col-md-4"><label>Unit</label>
                                        <select name="school_unit_id" class="form-control"><option value="">Semua unit</option>@foreach ($units as $u)<option value="{{ $u->id }}" @selected((int) $k->school_unit_id === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                                @else
                                    <input type="hidden" name="school_unit_id" value="{{ $k->school_unit_id }}">
                                @endif
                                <div class="form-group col-md-2"><label>Buka (mnt)</label><input type="number" name="open_before_minutes" class="form-control" min="0" max="240" value="{{ $k->open_before_minutes }}"></div>
                                <div class="form-group col-md-2"><label>Telat (mnt)</label><input type="number" name="late_after_minutes" class="form-control" min="0" max="240" value="{{ $k->late_after_minutes }}"></div>
                            </div>
                            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="wajib" name="is_mandatory" value="1" @checked($k->is_mandatory)><label class="custom-control-label" for="wajib">Wajib (alpa otomatis)</label></div>
                            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="libur" name="skip_holidays" value="1" @checked($k->skip_holidays)><label class="custom-control-label" for="libur">Libur saat hari libur sekolah</label></div>
                            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="aktif" name="is_active" value="1" @checked($k->is_active)><label class="custom-control-label" for="aktif">Kegiatan aktif</label></div>
                        </div>
                        <div class="card-footer text-right"><button class="btn btn-primary">Simpan</button></div>
                    </form>
                @else
                    <div class="card-body">
                        <p class="mb-1">Pembina: {{ $k->supervisor?->name ?? '—' }}</p>
                        <p class="mb-0 small text-muted">Tap dibuka {{ $k->open_before_minutes }} menit sebelum mulai; terlambat sesudah {{ $k->late_after_minutes }} menit.</p>
                    </div>
                @endif
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Jadwal</h4></div>
                <div class="card-body">
                    <table class="table table-sm mb-2">
                        @forelse ($k->schedules->sortBy([['day_of_week', 'asc'], ['start_time', 'asc']]) as $j)
                            <tr><td>{{ $j->day_of_week ? $hari[$j->day_of_week] : 'Setiap hari' }}</td><td>{{ substr($j->start_time, 0, 5) }}–{{ substr($j->end_time, 0, 5) }}</td>
                                @if ($ubah)<td class="text-right"><form method="POST" action="{{ route('school.web.activities.schedules.destroy', $j->id) }}" onsubmit="return confirm('Hapus jadwal ini?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Hapus</button></form></td>@endif</tr>
                        @empty
                            <tr><td class="text-muted">Belum ada jadwal; tap kartu di alat kegiatan belum dicatat.</td></tr>
                        @endforelse
                    </table>
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.activities.schedules.store', $k->id) }}" class="form-row">
                            @csrf
                            <div class="col-4 mb-2"><select name="day_of_week" class="form-control form-control-sm"><option value="">Setiap hari</option>@foreach ($hari as $n => $nm)<option value="{{ $n }}">{{ $nm }}</option>@endforeach</select></div>
                            <div class="col-3 mb-2"><input type="time" name="start_time" class="form-control form-control-sm" required></div>
                            <div class="col-3 mb-2"><input type="time" name="end_time" class="form-control form-control-sm" required></div>
                            <div class="col-2 mb-2"><button class="btn btn-sm btn-primary btn-block">+</button></div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if ($k->participant_scope === 'anggota')
        <div class="card">
            <div class="card-header"><h4>Anggota ({{ $anggota->count() }})</h4></div>
            @if ($ubah)
                <div class="card-body pb-0">
                    <form method="POST" action="{{ route('school.web.activities.members.store', $k->id) }}" class="form-row">
                        @csrf
                        <div class="col-md-5 mb-2"><input type="text" name="nis_list" class="form-control" placeholder="NIS, pisahkan dengan koma / spasi"></div>
                        <div class="col-md-1 mb-2 text-center pt-2 small text-muted">atau</div>
                        <div class="col-md-3 mb-2"><select name="class_id" class="form-control"><option value="">semua siswa kelas…</option>@foreach ($semuaKelas as $kl)<option value="{{ $kl->id }}">{{ $kl->name }}</option>@endforeach</select></div>
                        <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-user-plus"></i> Tambah anggota</button></div>
                    </form>
                </div>
            @endif
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height:480px;overflow:auto">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr><th>NIS</th><th>Nama</th><th>Kelas</th><th>Bergabung</th>@if ($ubah)<th></th>@endif</tr></thead>
                        <tbody>
                        @forelse ($anggota as $m)
                            <tr><td>{{ $m->student?->nis }}</td><td>{{ $m->student?->name }}</td><td>{{ $m->student?->currentClass?->name }}</td><td class="small">{{ $m->joined_at?->format('d/m/Y') }}</td>
                                @if ($ubah)<td class="text-right"><form method="POST" action="{{ route('school.web.activities.members.destroy', [$k->id, $m->student_id]) }}" onsubmit="return confirm('Keluarkan dari kegiatan?')">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0">Keluarkan</button></form></td>@endif</tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada anggota.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @elseif ($k->participant_scope === 'kelas')
        <div class="card" style="max-width:700px">
            <div class="card-header"><h4>Kelas peserta</h4></div>
            <div class="card-body">
                @forelse ($kelas as $kl)
                    <span class="badge badge-light p-2 mr-1 mb-1">{{ $kl->name }}
                        @if ($ubah)<form method="POST" action="{{ route('school.web.activities.classes.destroy', [$k->id, $kl->id]) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0 ml-1">&times;</button></form>@endif</span>
                @empty
                    <p class="text-muted">Belum ada kelas.</p>
                @endforelse
                @if ($ubah)
                    <form method="POST" action="{{ route('school.web.activities.classes.store', $k->id) }}" class="form-inline mt-2">
                        @csrf
                        <select name="class_id" class="form-control mr-2">@foreach ($semuaKelas as $kl)<option value="{{ $kl->id }}">{{ $kl->name }}</option>@endforeach</select>
                        <button class="btn btn-primary">Tambah kelas</button>
                    </form>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-light">Peserta: semua siswa aktif {{ $k->unit ? 'unit ' . $k->unit->name : 'sekolah' }}.</div>
    @endif

    <div class="card" style="max-width:700px">
        <div class="card-header"><h4>Alat RFID kegiatan</h4></div>
        <div class="card-body">
            @forelse ($alat as $a)
                <span class="badge badge-light p-2 mr-1 mb-1">{{ $a->name }} <small>{{ $a->code }}</small>
                    @if ($ubah)<form method="POST" action="{{ route('school.web.activities.devices.destroy', [$k->id, $a->id]) }}" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0 ml-1">&times;</button></form>@endif</span>
            @empty
                <p class="text-muted small">Tidak ada alat khusus: semua alat mode kegiatan (unit yang sama) menerima tap untuk kegiatan ini.</p>
            @endforelse
            @if ($ubah && $alatKegiatan->isNotEmpty())
                <form method="POST" action="{{ route('school.web.activities.devices.store', $k->id) }}" class="form-inline mt-2">
                    @csrf
                    <select name="device_id" class="form-control mr-2">@foreach ($alatKegiatan as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ $a->code }})</option>@endforeach</select>
                    <button class="btn btn-outline-primary">Hubungkan alat</button>
                </form>
            @endif
        </div>
    </div>
@endsection
