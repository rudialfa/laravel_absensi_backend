@extends('layouts.tenant')
@section('title', 'Data Siswa')
@section('header-action')
    <a href="{{ route('school.web.students.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
    @if ($ubah)
        <a href="{{ route('school.web.students.import') }}" class="btn btn-info"><i class="fas fa-file-import"></i> Impor Excel</a>
        <a href="{{ route('school.web.students.create') }}" class="btn btn-primary"><i class="fas fa-plus"></i> Tambah siswa</a>
    @endif
@endsection
@section('main')
    @php
        $status = request('status', 'aktif');
        $sisa = $kuota['batas'] === null ? null : max(0, $kuota['batas'] - $kuota['aktif']);
    @endphp
    <div class="row">
        <div class="col-md-4 mb-3">
            <div class="card mb-0"><div class="card-body tw-stat">
                <div class="ikon bg-primary"><i class="fas fa-user-graduate"></i></div>
                <div><div class="angka">{{ $kuota['aktif'] }}@if ($kuota['batas'] !== null)<small class="text-muted" style="font-size:.9rem"> / {{ $kuota['batas'] }}</small>@endif</div>
                    <div class="ket">Siswa aktif{{ $kuota['batas'] !== null ? ' (kuota paket, sisa ' . $sisa . ')' : '' }}</div></div>
            </div></div>
        </div>
        <div class="col-md-4 mb-3">
            <a href="{{ route('school.web.students.index', ['kelas' => 'tanpa']) }}" class="card mb-0 text-decoration-none"><div class="card-body tw-stat">
                <div class="ikon bg-warning"><i class="fas fa-chalkboard"></i></div>
                <div><div class="angka">{{ $tanpaKelas }}</div><div class="ket">Siswa aktif belum punya kelas</div></div>
            </div></a>
        </div>
        <div class="col-md-4 mb-3">
            <a href="{{ route('school.web.students.index', ['kartu' => 'belum']) }}" class="card mb-0 text-decoration-none"><div class="card-body tw-stat">
                <div class="ikon bg-danger"><i class="fas fa-id-badge"></i></div>
                <div><div class="angka">{{ $tanpaKartu }}</div><div class="ket">Siswa aktif belum punya kartu RFID</div></div>
            </div></a>
        </div>
    </div>

    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach (\App\Http\Controllers\Web\School\StudentController::STATUS as $k => $v)
                    <li class="nav-item">
                        <a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('school.web.students.index', array_filter(['status' => $k, 'q' => request('q'), 'kelas' => request('kelas'), 'unit' => request('unit')])) }}">
                            {{ $v }} @if (! empty($jumlah[$k]))<span class="badge {{ $status === $k ? 'badge-white' : 'badge-primary' }}">{{ $jumlah[$k] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <form class="form-row" method="GET">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="col-md-4 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama, NIS, NISN"></div>
                <div class="col-md-3 mb-2">
                    <select name="kelas" class="form-control">
                        <option value="">Semua kelas</option>
                        <option value="tanpa" @selected(request('kelas') === 'tanpa')>Belum punya kelas</option>
                        @foreach ($kelas as $k)<option value="{{ $k->id }}" @selected((string) request('kelas') === (string) $k->id)>{{ $k->name }}@if ($units->count() > 1) &middot; {{ $k->unit?->name }}@endif</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <select name="kartu" class="form-control">
                        <option value="">Kartu: semua</option>
                        <option value="sudah" @selected(request('kartu') === 'sudah')>Sudah punya kartu</option>
                        <option value="belum" @selected(request('kartu') === 'belum')>Belum punya kartu</option>
                    </select>
                </div>
                @if ($units->count() > 1)
                    <div class="col-md-2 mb-2">
                        <select name="unit" class="form-control">
                            <option value="">Semua unit</option>
                            @foreach ($units as $u)<option value="{{ $u->id }}" @selected((string) request('unit') === (string) $u->id)>{{ $u->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="col-md mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('school.web.students.bulk-move') }}" id="form-pindah">
        @csrf
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr>
                            @if ($ubah)<th style="width:30px"><input type="checkbox" id="pilih-semua" title="Pilih semua di halaman ini"></th>@endif
                            <th>NIS</th><th>Nama</th><th>JK</th><th>Kelas</th>@if ($units->count() > 1)<th>Unit</th>@endif<th>Kartu</th><th>Status</th><th></th>
                        </tr></thead>
                        <tbody>
                        @forelse ($rows as $s)
                            <tr>
                                @if ($ubah)<td><input type="checkbox" name="ids[]" value="{{ $s->id }}" class="pilih" @disabled($s->status !== 'aktif')></td>@endif
                                <td>{{ $s->nis }}</td>
                                <td><a href="{{ route('school.web.students.show', $s->id) }}" class="font-weight-bold">{{ $s->name }}</a>
                                    @if ($s->is_boarding)<span class="badge badge-light">mukim</span>@endif</td>
                                <td>{{ $s->gender }}</td>
                                <td>{!! $s->currentClass ? e($s->currentClass->name) : '<span class="text-muted">–</span>' !!}</td>
                                @if ($units->count() > 1)<td class="small">{{ $s->unit?->name }}</td>@endif
                                <td class="small">{!! $s->activeCard ? '<code>' . e($s->activeCard->uid) . '</code>' : '<span class="text-muted">belum</span>' !!}</td>
                                <td>@if ($s->status === 'aktif')<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">{{ ucfirst($s->status) }}</span>@endif</td>
                                <td class="text-right"><a href="{{ route('school.web.students.show', $s->id) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Tidak ada siswa.@if ($ubah && ! request()->hasAny(['q', 'kelas', 'kartu'])) Tambahkan satu per satu atau <a href="{{ route('school.web.students.import') }}">impor dari Excel</a>.@endif</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($ubah && $rows->count() && $kelas->count())
                <div class="card-footer">
                    <div class="form-row align-items-center">
                        <div class="col-auto mb-2 small text-muted">Siswa yang dicentang:</div>
                        <div class="col-md-3 mb-2">
                            <select name="class_id" class="form-control form-control-sm" required>
                                <option value="">Pindahkan ke kelas ...</option>
                                @foreach ($kelas as $k)<option value="{{ $k->id }}">{{ $k->name }}@if ($units->count() > 1) &middot; {{ $k->unit?->name }}@endif</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 mb-2">
                            <select name="reason" class="form-control form-control-sm">
                                @foreach (\App\Http\Controllers\Web\School\StudentController::ALASAN_KELAS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-auto mb-2"><button class="btn btn-sm btn-primary"><i class="fas fa-exchange-alt"></i> Pindahkan</button></div>
                    </div>
                </div>
            @endif
        </div>
    </form>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
@push('scripts')
    <script>
        document.getElementById('pilih-semua')?.addEventListener('change', function () {
            document.querySelectorAll('.pilih:not(:disabled)').forEach(c => c.checked = this.checked);
        });
    </script>
@endpush
