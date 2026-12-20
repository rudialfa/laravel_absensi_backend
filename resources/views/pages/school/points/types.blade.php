@extends('layouts.tenant')
@section('title', 'Jenis Poin & Ambang Tindakan')
@section('header-action')
    <a href="{{ route('school.web.points.index') }}" class="btn btn-outline-secondary">&laquo; Poin</a>
@endsection
@section('main')
    @php $sumber = \App\Http\Controllers\Web\School\PointController::SUMBER; @endphp
    @if ($ubah && ($jenis->isEmpty() || $ambang->isEmpty()))
        <div class="alert alert-info d-flex justify-content-between align-items-center">
            <span>Mulai cepat: isi 7 jenis (terlambat, alpa, bolos, seragam, HP, berkelahi, prestasi) & 4 ambang (25 teguran, 50 SP1, 75 SP2, 100 panggilan orang tua) bawaan, lalu sesuaikan.</span>
            <form method="POST" action="{{ route('school.web.points.defaults') }}">@csrf<button class="btn btn-primary btn-sm">Isi bawaan</button></form>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h4>Jenis pelanggaran & prestasi</h4></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Kode</th><th>Nama</th><th>Kategori</th><th>Poin</th><th>Otomatis dari</th>@if ($units->count() > 1)<th>Unit</th>@endif<th>Aktif</th>@if ($ubah)<th style="min-width:300px">Ubah</th>@endif</tr></thead>
                    <tbody>
                    @forelse ($jenis as $j)
                        <tr class="{{ $j->is_active ? '' : 'text-muted' }}">
                            <td>{{ $j->code }}</td>
                            <td class="font-weight-bold">{{ $j->name }}</td>
                            <td>{{ ucfirst($j->category) }}</td>
                            <td>{{ $j->points }}</td>
                            <td class="small">{{ $j->auto_source ? ($sumber[$j->auto_source] ?? $j->auto_source) . ($j->effective_from ? ' mulai ' . $j->effective_from->format('d/m/Y') : '') : '–' }}</td>
                            @if ($units->count() > 1)<td class="small">{{ $j->unit?->name ?? 'Semua' }}</td>@endif
                            <td>{!! $j->is_active ? '<span class="badge badge-success">ya</span>' : '<span class="badge badge-light">tidak</span>' !!}</td>
                            @if ($ubah)
                                <td>
                                    <form method="POST" action="{{ route('school.web.points.types.update', $j->id) }}" class="form-inline">
                                        @csrf @method('PUT')
                                        <input type="number" name="points" class="form-control form-control-sm mr-1" min="1" max="1000" value="{{ $j->points }}" style="width:80px">
                                        <input type="hidden" name="is_active" value="0">
                                        <div class="custom-control custom-checkbox mr-2">
                                            <input type="checkbox" class="custom-control-input" id="aktif{{ $j->id }}" name="is_active" value="1" @checked($j->is_active)>
                                            <label class="custom-control-label" for="aktif{{ $j->id }}">aktif</label>
                                        </div>
                                        <button class="btn btn-sm btn-outline-primary">Simpan</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Belum ada jenis.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($ubah)
            <div class="card-footer">
                <form method="POST" action="{{ route('school.web.points.types.store') }}">
                    @csrf
                    <div class="font-weight-bold mb-2">Tambah jenis</div>
                    <div class="form-row">
                        <div class="col-md-2 mb-2"><input type="text" name="code" class="form-control" maxlength="30" placeholder="Kode" value="{{ old('code') }}"></div>
                        <div class="col-md-4 mb-2"><input type="text" name="name" class="form-control" maxlength="150" required placeholder="Nama jenis" value="{{ old('name') }}"></div>
                        <div class="col-md-2 mb-2"><select name="category" class="form-control"><option value="pelanggaran">Pelanggaran</option><option value="prestasi" @selected(old('category') === 'prestasi')>Prestasi</option></select></div>
                        <div class="col-md-2 mb-2"><input type="number" name="points" class="form-control" min="1" max="1000" required placeholder="Poin" value="{{ old('points') }}"></div>
                        <div class="col-md-2 mb-2">
                            <select name="auto_source" class="form-control"><option value="">Dicatat manual</option>@foreach ($sumber as $k => $v)<option value="{{ $k }}">Otomatis: {{ $v }}</option>@endforeach</select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="col-md-3 mb-2"><input type="date" name="effective_from" class="form-control" title="Poin otomatis berlaku mulai tanggal"></div>
                        @if ($units->count() > 1)
                            <div class="col-md-3 mb-2"><select name="school_unit_id" class="form-control"><option value="">Semua unit</option>@foreach ($units as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
                        @endif
                        <div class="col-md-4 mb-2"><input type="text" name="description" class="form-control" maxlength="2000" placeholder="Keterangan (opsional)"></div>
                        <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Tambah</button></div>
                    </div>
                    <small class="text-muted">Satu sumber otomatis hanya untuk satu jenis. Tanggal mulai = poin otomatis hanya dihitung dari absensi sejak tanggal itu.</small>
                </form>
            </div>
        @endif
    </div>

    <div class="card" id="ambang">
        <div class="card-header"><h4>Ambang tindakan</h4></div>
        <div class="card-body">
            <table class="table table-sm table-striped">
                <thead><tr><th>Poin</th><th>Nama</th><th>Tindakan</th><th>Beri tahu wali</th>@if ($ubah)<th></th>@endif</tr></thead>
                <tbody>
                @forelse ($ambang as $a)
                    <tr>
                        <td class="font-weight-bold">{{ $a->points }}</td><td>{{ $a->name }}</td><td class="small">{{ $a->action }}</td>
                        <td>{{ $a->notify_guardian ? 'ya' : 'tidak' }}</td>
                        @if ($ubah)
                            <td class="text-right">
                                <form method="POST" action="{{ route('school.web.points.thresholds.destroy', $a->id) }}" class="d-inline" onsubmit="return confirm('Hapus ambang {{ $a->points }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Hapus</button></form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Belum ada ambang.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($ubah)
                <form method="POST" action="{{ route('school.web.points.thresholds.store') }}" class="form-row align-items-center">
                    @csrf
                    <div class="col-md-2 mb-2"><input type="number" name="points" class="form-control" min="1" max="10000" required placeholder="Poin"></div>
                    <div class="col-md-3 mb-2"><input type="text" name="name" class="form-control" maxlength="100" required placeholder="Nama, misalnya SP1"></div>
                    <div class="col-md-4 mb-2"><input type="text" name="action" class="form-control" maxlength="2000" placeholder="Tindakan"></div>
                    <div class="col-md-2 mb-2">
                        <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="notifWali" name="notify_guardian" value="1" checked><label class="custom-control-label" for="notifWali">Beri tahu wali</label></div>
                    </div>
                    <div class="col-md-1 mb-2"><button class="btn btn-primary btn-block">+</button></div>
                </form>
                <small class="text-muted">Ambang yang sudah pernah tercapai siswa tidak bisa dihapus.</small>
            @endif
        </div>
    </div>

    @if ($ubah)
        <div class="card" id="sinkron" style="max-width:760px">
            <div class="card-header"><h4>Sinkron poin otomatis dari absensi</h4></div>
            <div class="card-body">
                <p class="small">Berjalan otomatis tiap 30 menit untuk 14 hari terakhir. Pakai ini bila jenis otomatis baru dibuat atau absensi lama dikoreksi (maks. 92 hari).</p>
                <form method="POST" action="{{ route('school.web.points.sync') }}" class="form-row">
                    @csrf
                    <div class="col-md-4 mb-2"><input type="date" name="from" class="form-control" value="{{ \Carbon\Carbon::parse($hariIni)->subDays(30)->toDateString() }}"></div>
                    <div class="col-md-4 mb-2"><input type="date" name="to" class="form-control" value="{{ $hariIni }}"></div>
                    <div class="col-md-4 mb-2"><button class="btn btn-outline-primary btn-block">Sinkron sekarang</button></div>
                </form>
            </div>
        </div>
    @endif
@endsection
