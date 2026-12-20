@extends('layouts.tenant')
@section('title', 'Wali Murid')
@section('header-action')
    <a href="{{ route('school.web.guardians.export', request()->query()) }}" class="btn btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-primary"><i class="fas fa-user-friends"></i></div>
            <div><div class="angka">{{ $jumlah['semua'] }}</div><div class="ket">Wali tercatat</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-success"><i class="fas fa-mobile-alt"></i></div>
            <div><div class="angka">{{ $jumlah['sudah'] }}</div><div class="ket">Sudah memakai aplikasi wali</div></div>
        </div></div></div>
        <div class="col-md-4 mb-3"><div class="card mb-0"><div class="card-body tw-stat">
            <div class="ikon bg-warning"><i class="fas fa-key"></i></div>
            <div><div class="angka">{{ $jumlah['kode'] }}</div><div class="ket">Kode aktivasi berlaku, belum dipakai</div></div>
        </div></div></div>
    </div>

    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <div class="col-md-4 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari nama wali, no. HP, nama / NIS anak"></div>
                <div class="col-md-3 mb-2">
                    <select name="aktivasi" class="form-control">
                        @foreach (\App\Http\Controllers\Web\School\GuardianController::AKTIVASI as $k => $v)<option value="{{ $k }}" @selected((string) request('aktivasi') === (string) $k)>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 mb-2">
                    <select name="kelas" class="form-control">
                        <option value="">Semua kelas</option>
                        @foreach ($kelas as $k)<option value="{{ $k->id }}" @selected((string) request('kelas') === (string) $k->id)>{{ $k->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
            <div class="small text-muted">Wali ditambahkan dari halaman siswa, atau lewat impor Excel siswa (kolom nama_wali, hp_wali, hubungan_wali).</div>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Nama wali</th><th>No. HP</th><th>Anak</th><th>Aplikasi wali</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $g)
                        <tr>
                            <td><a href="{{ route('school.web.guardians.show', $g->id) }}" class="font-weight-bold">{{ $g->name }}</a></td>
                            <td>{{ $g->phone }}</td>
                            <td class="wrap small">
                                @foreach ($g->students as $s)
                                    <a href="{{ route('school.web.students.show', $s->id) }}">{{ $s->name }}</a>{{ $s->currentClass ? ' (' . $s->currentClass->name . ')' : ($s->status !== 'aktif' ? ' (' . $s->status . ')' : '') }}@if (! $loop->last), @endif
                                @endforeach
                            </td>
                            <td>
                                @if ($g->user_id)<span class="badge badge-success">aktif</span>
                                @elseif ($g->activation_code_expires_at?->isFuture())<span class="badge badge-warning">kode s/d {{ $g->activation_code_expires_at->format('d/m') }}</span>
                                @else<span class="badge badge-light">belum</span>@endif
                            </td>
                            <td class="text-right"><a href="{{ route('school.web.guardians.show', $g->id) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Tidak ada wali.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])

    @if ($ubah)
        <div class="card mt-4" style="max-width:760px">
            <div class="card-header"><h4><i class="fas fa-key"></i> Kode aktivasi aplikasi wali, banyak sekaligus</h4></div>
            <form method="POST" action="{{ route('school.web.guardians.codes') }}" onsubmit="return confirm('Buat kode aktivasi dan unduh Excel-nya? Simpan file ini baik-baik: kode hanya ada di file ini.')">
                @csrf
                <div class="card-body">
                    <p class="small mb-3">Dibuat untuk wali yang <b>belum memakai aplikasi</b> dan punya anak aktif. Hasilnya langsung diunduh sebagai Excel
                        (nama wali, no. HP, anak, kode, berlaku sampai) untuk dibagikan ke orang tua. Kode berlaku {{ \App\Services\School\GuardianActivationService::CODE_TTL_DAYS }} hari
                        dan <b>hanya ada di file itu</b>.</p>
                    <div class="form-row">
                        <div class="col-md-5 mb-2">
                            <select name="kelas" class="form-control">
                                <option value="">Semua kelas</option>
                                @foreach ($kelas as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-7 mb-2 d-flex align-items-center">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="ulang" name="ulang" value="1">
                                <label class="custom-control-label" for="ulang">Buat ulang juga untuk wali yang kodenya masih berlaku (kode lama tidak berlaku lagi)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer text-right"><button class="btn btn-warning"><i class="fas fa-file-download"></i> Buat kode &amp; unduh Excel</button></div>
            </form>
        </div>
    @endif
@endsection
