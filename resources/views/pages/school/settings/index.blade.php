@extends('layouts.tenant')
@section('title', 'Jam Sekolah & Hari Libur')
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\SettingsController::class;
        $hari = $C::HARI;
        $jam = fn ($v) => $v ? substr((string) $v, 0, 5) : '';
        $hariUnit = \App\Models\School\SchoolUnit::parseSchoolDays((string) $unit->school_days);
        $hariKerja = $unit->staff_work_days ? \App\Models\School\SchoolUnit::parseSchoolDays((string) $unit->staff_work_days) : [];
        $dis = $ubah ? '' : 'disabled';
    @endphp
    @if ($units->count() > 1)
        <ul class="nav nav-pills mb-3">
            @foreach ($units as $u)<li class="nav-item"><a class="nav-link {{ $u->id === $unit->id ? 'active' : '' }}" href="{{ route('school.web.settings.index', ['unit' => $u->id]) }}">{{ $u->name }}</a></li>@endforeach
        </ul>
    @endif

    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h4>Jam bawaan {{ $unit->name }}</h4></div>
                <form method="POST" action="{{ route('school.web.settings.unit.update', $unit->id) }}">
                    @csrf @method('PUT')
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-6"><label>Nama unit</label><input type="text" name="name" class="form-control" maxlength="150" required value="{{ old('name', $unit->name) }}" {{ $dis }}></div>
                            <div class="form-group col-md-3">
                                <label>Jenjang</label>
                                <select name="jenjang" class="form-control" {{ $dis }}>@foreach (\App\Models\School\SchoolUnit::JENJANG as $k => $v)<option value="{{ $k }}" @selected($unit->jenjang === $k)>{{ $v }}</option>@endforeach</select>
                            </div>
                            <div class="form-group col-md-3">
                                <label>Zona waktu</label>
                                <select name="timezone" class="form-control" {{ $dis }}>@foreach (['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'] as $k => $v)<option value="{{ $k }}" @selected($unit->timezone === $k)>{{ $v }}</option>@endforeach</select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="d-block">Hari sekolah (siswa)</label>
                            @foreach ($hari as $n => $h)
                                <div class="custom-control custom-checkbox custom-control-inline">
                                    <input type="checkbox" class="custom-control-input" id="hs{{ $n }}" name="hari_sekolah[]" value="{{ $n }}" @checked(in_array($n, $hariUnit, true)) {{ $dis }}>
                                    <label class="custom-control-label" for="hs{{ $n }}">{{ $h }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="small font-weight-bold mb-2">Jam siswa</div>
                        <div class="form-row">
                            @foreach ($C::JAM_SISWA as $k => $l)
                                <div class="form-group col-md-4 col-6"><label class="small">{{ $l }}</label><input type="time" name="{{ $k }}" class="form-control" value="{{ old($k, $jam($unit->{$k})) }}" required {{ $dis }}></div>
                            @endforeach
                        </div>
                        <div class="form-group">
                            <label class="d-block">Hari kerja guru & staf <small class="text-muted">(tidak dicentang semua = sama dengan hari sekolah)</small></label>
                            @foreach ($hari as $n => $h)
                                <div class="custom-control custom-checkbox custom-control-inline">
                                    <input type="checkbox" class="custom-control-input" id="hk{{ $n }}" name="hari_kerja[]" value="{{ $n }}" @checked(in_array($n, $hariKerja, true)) {{ $dis }}>
                                    <label class="custom-control-label" for="hk{{ $n }}">{{ $h }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="small font-weight-bold mb-2">Jam guru & staf</div>
                        <div class="form-row">
                            @foreach ($C::JAM_PEGAWAI as $k => $l)
                                <div class="form-group col-md-4 col-6"><label class="small">{{ $l }}</label><input type="time" name="{{ $k }}" class="form-control" value="{{ old($k, $jam($unit->{$k})) }}" {{ $k === 'staff_check_out_earliest' ? '' : 'required' }} {{ $dis }}></div>
                            @endforeach
                        </div>
                        <div class="form-row">
                            <div class="form-group col-md-4"><label class="small">Jeda tap ulang (detik)</label><input type="number" name="tap_cooldown_seconds" class="form-control" min="0" max="3600" value="{{ old('tap_cooldown_seconds', $unit->tap_cooldown_seconds) }}" {{ $dis }}></div>
                            <div class="form-group col-md-8 d-flex align-items-end">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="mukim" name="is_boarding" value="1" @checked($unit->is_boarding) {{ $dis }}>
                                    <label class="custom-control-label" for="mukim">Unit berasrama / pondok</label>
                                </div>
                            </div>
                        </div>
                        <div class="small font-weight-bold mb-2">Notifikasi ke aplikasi wali</div>
                        @foreach (['notify_guardian_check_in' => 'Anak masuk', 'notify_guardian_check_out' => 'Anak pulang', 'notify_guardian_late' => 'Anak terlambat', 'notify_guardian_absent' => 'Anak alpa'] as $k => $l)
                            <div class="custom-control custom-checkbox custom-control-inline">
                                <input type="checkbox" class="custom-control-input" id="{{ $k }}" name="{{ $k }}" value="1" @checked($unit->{$k}) {{ $dis }}>
                                <label class="custom-control-label" for="{{ $k }}">{{ $l }}</label>
                            </div>
                        @endforeach
                    </div>
                    @if ($ubah)<div class="card-footer text-right"><button class="btn btn-primary"><i class="fas fa-save"></i> Simpan jam bawaan</button></div>@endif
                </form>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Cek jam yang berlaku</h4></div>
                <div class="card-body">
                    <form class="form-row" method="GET">
                        <input type="hidden" name="unit" value="{{ $unit->id }}">
                        <div class="col-6 mb-2"><input type="date" name="cek_tanggal" class="form-control" value="{{ $cekTgl }}"></div>
                        <div class="col-6 mb-2">
                            <select name="cek_kelas" class="form-control">
                                <option value="">Semua kelas</option>
                                @foreach ($kelas as $k)<option value="{{ $k->id }}" @selected($cekKelas?->id === $k->id)>{{ $k->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-12 mb-2"><button class="btn btn-outline-primary btn-block">Cek</button></div>
                    </form>
                    <div class="mb-2">{{ \Carbon\Carbon::parse($cekTgl)->translatedFormat('l, d F Y') }}{{ $cekKelas ? ' · kelas ' . $cekKelas->name : '' }}:
                        @if ($berlaku->libur)<span class="badge badge-secondary">Libur</span>
                        @elseif (! $berlaku->hariSekolah)<span class="badge badge-secondary">Bukan hari sekolah</span>
                        @else<span class="badge badge-success">Masuk</span>@endif
                    </div>
                    @if ($berlaku->hariSekolah)
                        <table class="table table-sm mb-2">
                            <tr><th>Gerbang dibuka</th><td>{{ $jam($berlaku->gateOpen) }}</td></tr>
                            <tr><th>Masuk / terlambat setelah</th><td>{{ $jam($berlaku->checkIn) }} / {{ $jam($berlaku->lateAfter) }}</td></tr>
                            <tr><th>Pulang paling awal / pulang</th><td>{{ $jam($berlaku->checkOutEarliest) }} / {{ $jam($berlaku->checkOut) }}</td></tr>
                            <tr><th>Alpa otomatis</th><td>{{ $jam($berlaku->autoAbsent) }}</td></tr>
                        </table>
                    @endif
                    @if ($berlaku->sumber)<small class="text-muted">Dari: {{ implode(', ', $berlaku->sumber) }}</small>@endif
                </div>
            </div>

            <div class="card" id="shift">
                <div class="card-header"><h4>Shift</h4></div>
                <div class="card-body">
                    <table class="table table-sm mb-2">
                        @forelse ($shifts as $sh)
                            <tr><td>{{ $sh->name }}</td><td class="small text-muted">{{ $sh->classes_count }} kelas</td>
                                <td class="text-right">@if ($ubah)
                                    <form method="POST" action="{{ route('school.web.settings.shifts.destroy', $sh->id) }}" class="d-inline" onsubmit="return confirm('Hapus shift {{ $sh->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Hapus</button></form>
                                @endif</td></tr>
                        @empty
                            <tr><td class="text-muted">Belum ada shift (tidak wajib). Shift dipakai bila sekolah masuk pagi & siang.</td></tr>
                        @endforelse
                    </table>
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.settings.shifts.store') }}" class="form-row">
                            @csrf <input type="hidden" name="school_unit_id" value="{{ $unit->id }}">
                            <div class="col-8"><input type="text" name="name" class="form-control form-control-sm" maxlength="50" required placeholder="Nama shift, misalnya Siang"></div>
                            <div class="col-4"><button class="btn btn-sm btn-primary btn-block">Tambah</button></div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="aturan">
        <div class="card-header"><h4>Aturan jam khusus</h4></div>
        <div class="card-body">
            <p class="small text-muted">Menimpa jam bawaan pada hari / shift / tingkat / kelas / tanggal tertentu, misalnya Jumat pulang 11:00, kelas 1 pulang lebih awal,
                atau jam Ramadan. Yang lebih khusus menang (kelas &gt; tingkat &gt; shift &gt; unit); hari libur selalu menang.</p>
            <div class="table-responsive">
                <table class="table table-sm table-striped tw-table">
                    <thead><tr><th>Nama</th><th>Untuk</th><th>Target</th><th>Hari</th><th>Tanggal</th><th>Masuk/libur</th><th>Jam</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($aturan as $r)
                        <tr class="{{ $r->is_active ? '' : 'text-muted' }}">
                            <td class="font-weight-bold">{{ $r->name }}@unless ($r->is_active) <span class="badge badge-light">mati</span>@endunless</td>
                            <td>{{ ucfirst($r->applies_to) }}</td>
                            <td>{{ ucfirst($r->target) }}{{ $r->target === 'shift' ? ': ' . $r->shift?->name : '' }}{{ $r->target === 'tingkat' ? ' ' . $r->grade_level : '' }}{{ $r->target === 'kelas' ? ': ' . $r->schoolClass?->name : '' }}</td>
                            <td>{{ $r->day_of_week ? $hari[$r->day_of_week] : 'Semua' }}</td>
                            <td class="small">{{ $r->start_date ? $r->start_date->format('d/m/Y') . ' – ' . $r->end_date?->format('d/m/Y') : 'Terus' }}</td>
                            <td>{{ $r->is_school_day === null ? '–' : ($r->is_school_day ? 'Masuk' : 'Libur') }}</td>
                            <td class="small">
                                @foreach ($C::JAM_SISWA as $k => $l)@if ($r->{$k}){{ $l }} {{ $jam($r->{$k}) }}@if (! $loop->last); @endif @endif @endforeach
                            </td>
                            <td class="text-right">@if ($ubah)
                                <form method="POST" action="{{ route('school.web.settings.rules.toggle', $r->id) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $r->is_active ? 'Matikan' : 'Aktifkan' }}</button></form>
                                <form method="POST" action="{{ route('school.web.settings.rules.destroy', $r->id) }}" class="d-inline" onsubmit="return confirm('Hapus aturan {{ $r->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Hapus</button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-muted">Belum ada aturan jam khusus.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($ubah)
                <form method="POST" action="{{ route('school.web.settings.rules.store') }}" class="border rounded p-3">
                    @csrf <input type="hidden" name="school_unit_id" value="{{ $unit->id }}">
                    <div class="font-weight-bold mb-2">Tambah aturan</div>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label class="small">Nama</label><input type="text" name="name" class="form-control" maxlength="100" required placeholder="misalnya Jumat pulang awal" value="{{ old('name') }}"></div>
                        <div class="form-group col-md-2"><label class="small">Untuk</label>
                            <select name="applies_to" class="form-control">@foreach (['siswa' => 'Siswa', 'pegawai' => 'Pegawai', 'semua' => 'Semua'] as $k => $v)<option value="{{ $k }}" @selected(old('applies_to') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group col-md-2"><label class="small">Target</label>
                            <select name="target" class="form-control">@foreach (['unit' => 'Seluruh unit', 'shift' => 'Shift', 'tingkat' => 'Tingkat', 'kelas' => 'Kelas'] as $k => $v)<option value="{{ $k }}" @selected(old('target') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group col-md-2"><label class="small">Shift / tingkat</label>
                            <select name="school_shift_id" class="form-control mb-1"><option value="">(shift)</option>@foreach ($shifts as $sh)<option value="{{ $sh->id }}">{{ $sh->name }}</option>@endforeach</select>
                            <input type="number" name="grade_level" class="form-control" min="0" max="12" placeholder="(tingkat)" value="{{ old('grade_level') }}"></div>
                        <div class="form-group col-md-2"><label class="small">Kelas</label>
                            <select name="school_class_id" class="form-control"><option value="">(kelas)</option>@foreach ($kelas as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach</select></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-2"><label class="small">Hari</label>
                            <select name="day_of_week" class="form-control"><option value="">Semua hari</option>@foreach ($hari as $n => $h)<option value="{{ $n }}" @selected((string) old('day_of_week') === (string) $n)>{{ $h }}</option>@endforeach</select></div>
                        <div class="form-group col-md-2"><label class="small">Mulai tanggal</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date') }}"></div>
                        <div class="form-group col-md-2"><label class="small">Sampai tanggal</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                        <div class="form-group col-md-2"><label class="small">Masuk / libur</label>
                            <select name="is_school_day" class="form-control"><option value="">Tidak diubah</option><option value="1">Masuk</option><option value="0">Libur</option></select></div>
                    </div>
                    <div class="form-row">
                        @foreach ($C::JAM_SISWA as $k => $l)
                            <div class="form-group col-md-2 col-4"><label class="small">{{ $l }}</label><input type="time" name="{{ $k }}" class="form-control" value="{{ old($k) }}"></div>
                        @endforeach
                    </div>
                    <small class="text-muted d-block mb-2">Jam yang dikosongkan tidak diubah. Aturan untuk pegawai hanya bisa untuk seluruh unit.</small>
                    <button class="btn btn-primary"><i class="fas fa-plus"></i> Simpan aturan</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card" id="libur">
        <div class="card-header"><h4>Hari libur {{ $tahunLibur }}</h4>
            <div class="card-header-action">
                <a href="{{ route('school.web.settings.index', ['unit' => $unit->id, 'tahun' => $tahunLibur - 1]) }}#libur" class="btn btn-sm btn-light">&laquo; {{ $tahunLibur - 1 }}</a>
                <a href="{{ route('school.web.settings.index', ['unit' => $unit->id, 'tahun' => $tahunLibur + 1]) }}#libur" class="btn btn-sm btn-light">{{ $tahunLibur + 1 }} &raquo;</a>
            </div>
        </div>
        <div class="card-body">
            <table class="table table-sm table-striped">
                <thead><tr><th>Tanggal</th><th>Nama</th><th>Berlaku</th><th></th></tr></thead>
                <tbody>
                @forelse ($libur as $l)
                    <tr>
                        <td>{{ $l->start_date->format('d/m/Y') }}{{ $l->end_date && ! $l->end_date->eq($l->start_date) ? ' – ' . $l->end_date->format('d/m/Y') : '' }}</td>
                        <td class="font-weight-bold">{{ $l->name }}</td>
                        <td>{{ $l->unit?->name ?? 'Semua unit' }}</td>
                        <td class="text-right">@if ($ubah)
                            <form method="POST" action="{{ route('school.web.settings.holidays.destroy', $l->id) }}" class="d-inline" onsubmit="return confirm('Hapus hari libur {{ $l->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Hapus</button></form>
                        @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-muted">Belum ada hari libur di tahun {{ $tahunLibur }}.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($ubah)
                <form method="POST" action="{{ route('school.web.settings.holidays.store') }}" class="form-row align-items-end">
                    @csrf <input type="hidden" name="unit_halaman" value="{{ $unit->id }}">
                    <div class="col-md-4 mb-2"><label class="small">Nama</label><input type="text" name="name" class="form-control" maxlength="150" required placeholder="misalnya Libur semester"></div>
                    <div class="col-md-2 mb-2"><label class="small">Mulai</label><input type="date" name="start_date" class="form-control" required></div>
                    <div class="col-md-2 mb-2"><label class="small">Sampai (opsional)</label><input type="date" name="end_date" class="form-control"></div>
                    <div class="col-md-2 mb-2"><label class="small">Berlaku</label>
                        <select name="school_unit_id" class="form-control"><option value="">Semua unit</option>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                    <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Tambah</button></div>
                </form>
                <small class="text-muted">Hari libur tidak dihitung sebagai hari sekolah: tidak ada alpa otomatis dan tidak masuk rekap.</small>
            @endif
        </div>
    </div>
@endsection
