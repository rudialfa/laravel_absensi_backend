@extends('layouts.tenant')
@section('title', 'Kartu RFID')
@section('header-action')
    <a href="{{ route('school.web.cards.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
@endsection
@section('main')
    @php $status = request('status', 'aktif'); @endphp
    <div class="row">
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-success"><i class="fas fa-id-badge"></i></div>
            <div><div class="angka">{{ $aktif }}</div><div class="ket">Kartu aktif (siswa &amp; pegawai)</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><a href="{{ route('school.web.students.index', ['kartu' => 'belum']) }}" class="card mb-0 text-decoration-none"><div class="card-body tw-stat">
            <div class="ikon bg-danger"><i class="fas fa-user-graduate"></i></div>
            <div><div class="angka">{{ $tanpaKartu }}</div><div class="ket">Siswa aktif belum punya kartu</div></div>
        </div></a></div>
        @if ($ubah)
            <div class="col-md-4 mb-3">
                <div class="card mb-0"><div class="card-body py-3">
                    <form method="POST" action="{{ route('school.web.cards.assign') }}">
                        @csrf
                        <div class="small font-weight-bold mb-1">Pasang kartu cepat</div>
                        <div class="form-row">
                            <div class="col-5"><input type="text" name="nis" class="form-control form-control-sm" placeholder="NIS" required maxlength="30" value="{{ old('nis') }}" autofocus></div>
                            <div class="col-7"><input type="text" name="uid" class="form-control form-control-sm" placeholder="Tempel kartu / UID" required maxlength="32" autocomplete="off"></div>
                        </div>
                        <small class="text-muted">Ketik NIS, klik kolom UID, tempelkan kartu ke pembaca USB (otomatis terkirim).</small>
                    </form>
                </div></div>
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach (\App\Http\Controllers\Web\School\CardController::STATUS as $k => $v)
                    <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('school.web.cards.index', array_filter(['status' => $k, 'q' => request('q'), 'jenis' => request('jenis')])) }}">{{ $v }}</a></li>
                @endforeach
            </ul>
            <form class="form-row" method="GET">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="col-md-6 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari UID, nama pemegang, atau NIS"></div>
                <div class="col-md-3 mb-2">
                    <select name="jenis" class="form-control">
                        <option value="">Siswa &amp; pegawai</option>
                        <option value="siswa" @selected(request('jenis') === 'siswa')>Kartu siswa</option>
                        <option value="pegawai" @selected(request('jenis') === 'pegawai')>Kartu pegawai</option>
                    </select>
                </div>
                <div class="col-md-3 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>UID</th><th>Pemegang</th><th>Jenis</th><th>Status</th><th>Dipasang</th><th>Keterangan</th>@if ($ubah)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($rows as $k)
                        @php $p = $k->cardable; $siswa = $p instanceof \App\Models\School\Student; @endphp
                        <tr>
                            <td><code>{{ $k->uid }}</code></td>
                            <td>
                                @if ($siswa)<a href="{{ route('school.web.students.show', $p->id) }}">{{ $p->name }}</a> <span class="small text-muted">{{ $p->nis }}{{ $p->currentClass ? ' · ' . $p->currentClass->name : '' }}</span>
                                @else{{ $p?->name ?? '(terhapus)' }}@endif
                            </td>
                            <td>{{ $siswa ? 'Siswa' : 'Pegawai' }}</td>
                            <td>@if ($k->status === 'aktif')<span class="badge badge-success">Aktif</span>@else<span class="badge badge-light">{{ ucfirst($k->status) }}</span>@endif</td>
                            <td class="small">{{ $k->issued_at?->format('d/m/Y') }}</td>
                            <td class="small text-muted">{{ $k->deactivated_at ? $k->deactivated_at->format('d/m/Y') . ($k->deactivated_reason ? ' · ' . $k->deactivated_reason : '') : '' }}</td>
                            @if ($ubah)
                                <td class="text-right">
                                    @if ($k->status === 'aktif')
                                        <form method="POST" action="{{ route('school.web.cards.deactivate', $k->id) }}" class="d-inline-flex" onsubmit="return confirm('Nonaktifkan kartu {{ $k->uid }}?')">
                                            @csrf
                                            <select name="status" class="form-control form-control-sm mr-1" style="width:auto"><option value="hilang">Hilang</option><option value="rusak">Rusak</option><option value="nonaktif">Nonaktif</option></select>
                                            <button class="btn btn-sm btn-outline-danger">Nonaktifkan</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada kartu.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
@endsection
