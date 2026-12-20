@extends('layouts.tenant')
@section('title', $s->name)
@section('header-action')
    <a href="{{ route('school.web.students.index') }}" class="btn btn-outline-secondary">&laquo; Daftar siswa</a>
    @if ($ubah)<a href="{{ route('school.web.students.edit', $s->id) }}" class="btn btn-primary"><i class="fas fa-edit"></i> Ubah data</a>@endif
@endsection
@section('main')
    @php
        $tgl = fn ($d) => $d ? $d->translatedFormat('d M Y') : '–';
        $hubungan = \App\Models\School\Guardian::RELATIONSHIPS;
        $alasan = ['masuk' => 'Masuk', 'naik' => 'Naik kelas', 'tinggal' => 'Tinggal kelas', 'pindah_kelas' => 'Pindah kelas', 'lulus' => 'Lulus', 'keluar' => 'Keluar'];
    @endphp
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Data siswa</h4>
                    <div class="card-header-action">@if ($s->status === 'aktif')<span class="badge badge-success">Aktif</span>@else<span class="badge badge-danger">{{ ucfirst($s->status) }}</span>@endif</div>
                </div>
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><th style="width:40%">NIS</th><td>{{ $s->nis }}</td></tr>
                        <tr><th>NISN</th><td>{{ $s->nisn ?: '–' }}</td></tr>
                        <tr><th>Jenis kelamin</th><td>{{ $s->gender === 'L' ? 'Laki-laki' : 'Perempuan' }}</td></tr>
                        <tr><th>Kelas</th><td>{!! $s->currentClass ? '<a href="' . route('school.web.classes.show', $s->currentClass->id) . '">' . e($s->currentClass->name) . '</a>' : '<span class="text-muted">belum ada</span>' !!}</td></tr>
                        <tr><th>Unit</th><td>{{ $s->unit?->name ?? '–' }}</td></tr>
                        <tr><th>Mukim</th><td>{{ $s->is_boarding ? 'Ya (asrama / pondok)' : 'Tidak' }}</td></tr>
                        <tr><th>Tempat, tgl lahir</th><td>{{ $s->birth_place ?: '–' }}, {{ $tgl($s->birth_date) }}</td></tr>
                        <tr><th>Tanggal masuk</th><td>{{ $tgl($s->entered_at) }}</td></tr>
                        @if ($s->left_at)<tr><th>Tanggal keluar</th><td>{{ $tgl($s->left_at) }}</td></tr>@endif
                        <tr><th>NIK</th><td>{{ $nik ?: '–' }}</td></tr>
                        <tr><th>No. KK</th><td>{{ $kk ?: '–' }}</td></tr>
                        <tr><th>Agama</th><td>{{ $s->religion ? ucfirst($s->religion) : '–' }}</td></tr>
                        <tr><th>Ayah / ibu</th><td>{{ $s->father_name ?: '–' }} / {{ $s->mother_name ?: '–' }}</td></tr>
                        <tr><th>Alamat</th><td class="wrap">{{ $s->address ?: '–' }}@if ($s->village || $s->district)<div class="small text-muted">{{ collect([$s->rt ? 'RT ' . $s->rt : null, $s->rw ? 'RW ' . $s->rw : null, $s->village, $s->district, $s->regency, $s->province, $s->postal_code])->filter()->implode(', ') }}</div>@endif</td></tr>
                        @if ($s->notes)<tr><th>Catatan</th><td class="wrap">{{ $s->notes }}</td></tr>@endif
                    </table>
                </div>
            </div>

            @if ($ubah)
                <div class="card">
                    <div class="card-header"><h4>Status siswa</h4></div>
                    <div class="card-body">
                        @if ($s->status === 'aktif')
                            <form method="POST" action="{{ route('school.web.students.leave', $s->id) }}" class="form-row" onsubmit="return confirm('Ubah status siswa? Kelas ditutup dan kartu RFID-nya dinonaktifkan.')">
                                @csrf
                                <div class="col-5 mb-2">
                                    <select name="status" class="form-control" required>
                                        <option value="lulus">Lulus</option><option value="pindah">Pindah sekolah</option>
                                        <option value="keluar">Keluar</option><option value="nonaktif">Nonaktif</option>
                                    </select>
                                </div>
                                <div class="col-4 mb-2"><input type="date" name="date" class="form-control" value="{{ now()->toDateString() }}"></div>
                                <div class="col-3 mb-2"><button class="btn btn-danger btn-block">Simpan</button></div>
                            </form>
                            <small class="text-muted">Siswa yang lulus / pindah / keluar tidak memakan kuota paket dan kartunya otomatis nonaktif.</small>
                        @else
                            <form method="POST" action="{{ route('school.web.students.reactivate', $s->id) }}">
                                @csrf
                                <button class="btn btn-success"><i class="fas fa-undo"></i> Aktifkan kembali</button>
                                <small class="text-muted d-block mt-2">Kuota paket diperiksa. Setelah aktif, atur lagi kelas dan kartunya.</small>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card" id="kelas">
                <div class="card-header"><h4>Kelas</h4></div>
                <div class="card-body">
                    @if ($ubah && $s->status === 'aktif')
                        @if ($kelas->count())
                            <form method="POST" action="{{ route('school.web.students.move', $s->id) }}" class="form-row">
                                @csrf
                                <div class="col-md-4 mb-2">
                                    <select name="class_id" class="form-control" required>
                                        <option value="">Pilih kelas</option>
                                        @foreach ($kelas as $k)<option value="{{ $k->id }}" @disabled($k->id === $s->current_class_id)>{{ $k->name }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2">
                                    <select name="reason" class="form-control">
                                        @foreach (\App\Http\Controllers\Web\School\StudentController::ALASAN_KELAS as $k => $v)<option value="{{ $k }}" @selected($k === ($s->current_class_id ? 'pindah_kelas' : 'masuk'))>{{ $v }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2"><input type="date" name="date" class="form-control" value="{{ now()->toDateString() }}"></div>
                                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">{{ $s->current_class_id ? 'Pindah' : 'Masukkan' }}</button></div>
                            </form>
                        @else
                            <p class="text-muted">Belum ada kelas di tahun ajaran aktif. <a href="{{ route('school.web.classes.index') }}">Atur kelas</a>.</p>
                        @endif
                    @endif
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Kelas</th><th>Tahun ajaran</th><th>Mulai</th><th>Selesai</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        @forelse ($riwayat as $r)
                            <tr><td>{{ $r->schoolClass?->name }}</td><td>{{ $r->academicYear?->name }}</td><td>{{ $tgl($r->started_at) }}</td>
                                <td>{!! $r->ended_at ? e($tgl($r->ended_at)) : '<span class="badge badge-success">sekarang</span>' !!}</td><td>{{ $alasan[$r->reason] ?? $r->reason }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Belum ada riwayat kelas.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card" id="kartu">
                <div class="card-header"><h4>Kartu RFID</h4></div>
                <div class="card-body">
                    @if ($s->activeCard)
                        <p class="mb-2">Kartu aktif: <code style="font-size:1rem">{{ $s->activeCard->uid }}</code>
                            <span class="text-muted small">sejak {{ $s->activeCard->issued_at?->format('d/m/Y') }}</span></p>
                        @if ($ubah)
                            <form method="POST" action="{{ route('school.web.cards.deactivate', $s->activeCard->id) }}" class="form-row mb-3" onsubmit="return confirm('Nonaktifkan kartu ini? Kartu tidak bisa dipakai tap lagi.')">
                                @csrf
                                <div class="col-md-4 mb-2">
                                    <select name="status" class="form-control form-control-sm"><option value="hilang">Hilang</option><option value="rusak">Rusak</option><option value="nonaktif">Nonaktif</option></select>
                                </div>
                                <div class="col-md-5 mb-2"><input type="text" name="reason" class="form-control form-control-sm" maxlength="255" placeholder="Alasan (opsional)"></div>
                                <div class="col-md-3 mb-2"><button class="btn btn-sm btn-outline-danger btn-block">Nonaktifkan</button></div>
                            </form>
                        @endif
                    @else
                        <p class="text-muted mb-2">Belum punya kartu aktif.</p>
                    @endif
                    @if ($ubah && $s->status === 'aktif')
                        <form method="POST" action="{{ route('school.web.students.card', $s->id) }}" class="form-row">
                            @csrf
                            <div class="col-md-8 mb-2"><input type="text" name="uid" class="form-control" maxlength="32" required autocomplete="off" placeholder="UID kartu (ketik, atau tempel kartu ke pembaca USB)"></div>
                            <div class="col-md-4 mb-2"><button class="btn btn-primary btn-block">{{ $s->activeCard ? 'Ganti kartu' : 'Pasang kartu' }}</button></div>
                        </form>
                        @if ($s->activeCard)<small class="text-muted">Mengganti kartu otomatis menonaktifkan kartu lama.</small>@endif
                    @endif
                    @if ($kartu->count() > 1 || ($kartu->count() === 1 && ! $s->activeCard))
                        <div class="small text-muted mt-3 mb-1">Riwayat kartu</div>
                        <table class="table table-sm mb-0">
                            @foreach ($kartu as $k)
                                <tr><td><code>{{ $k->uid }}</code></td><td>{{ ucfirst($k->status) }}</td><td class="small">{{ $k->issued_at?->format('d/m/Y') }} – {{ $k->deactivated_at?->format('d/m/Y') ?? 'sekarang' }}</td><td class="small text-muted">{{ $k->deactivated_reason }}</td></tr>
                            @endforeach
                        </table>
                    @endif
                </div>
            </div>

            <div class="card" id="wali">
                <div class="card-header"><h4>Wali murid</h4></div>
                <div class="card-body">
                    <table class="table table-sm">
                        <thead><tr><th>Nama</th><th>No. HP</th><th>Hubungan</th><th>Aplikasi</th>@if ($ubah)<th></th>@endif</tr></thead>
                        <tbody>
                        @forelse ($wali as $x)
                            @php $g = $x['g']; $p = $x['p']; @endphp
                            <tr>
                                <td><a href="{{ route('school.web.guardians.show', $g->id) }}">{{ $g->name }}</a>
                                    @if ($p->is_primary)<span class="badge badge-primary">utama</span>@endif
                                    @if (! $p->receive_notifications)<span class="badge badge-light" title="Tidak menerima notifikasi">tanpa notifikasi</span>@endif</td>
                                <td>{{ $g->phone }}</td>
                                <td>{{ ucfirst($p->relationship) }}</td>
                                <td>{!! $g->user_id ? '<span class="badge badge-success">aktif</span>' : '<span class="badge badge-light">belum</span>' !!}</td>
                                @if ($ubah)
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('school.web.students.guardians.detach', [$s->id, $g->id]) }}" class="d-inline" onsubmit="return confirm('Lepas wali ini dari siswa?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Lepas</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Belum ada wali.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    @if ($ubah)
                        <form method="POST" action="{{ route('school.web.students.guardians.store', $s->id) }}">
                            @csrf
                            <div class="small text-muted mb-2">Tambah wali / ubah hubungan wali (nomor HP yang sudah terdaftar di sekolah memakai data wali yang sama)</div>
                            <div class="form-row">
                                <div class="col-md-4 mb-2"><input type="text" name="name" class="form-control @error('name') is-invalid @enderror" maxlength="150" required placeholder="Nama wali" value="{{ old('name') }}"></div>
                                <div class="col-md-4 mb-2"><input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" maxlength="20" required placeholder="No. HP (08...)" value="{{ old('phone') }}"></div>
                                <div class="col-md-4 mb-2">
                                    <select name="relationship" class="form-control">@foreach ($hubungan as $h)<option value="{{ $h }}" @selected(old('relationship') === $h)>{{ ucfirst($h) }}</option>@endforeach</select>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center">
                                <div class="custom-control custom-checkbox mr-3 mb-2">
                                    <input type="checkbox" class="custom-control-input" id="utama" name="is_primary" value="1" @checked($wali->isEmpty())>
                                    <label class="custom-control-label" for="utama">Wali utama</label>
                                </div>
                                <div class="custom-control custom-checkbox mr-3 mb-2">
                                    <input type="checkbox" class="custom-control-input" id="notif" name="receive_notifications" value="1" checked>
                                    <label class="custom-control-label" for="notif">Terima notifikasi absen</label>
                                </div>
                                <button class="btn btn-primary ml-auto mb-2"><i class="fas fa-user-plus"></i> Simpan wali</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
