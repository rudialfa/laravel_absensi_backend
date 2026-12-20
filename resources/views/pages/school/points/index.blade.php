@extends('layouts.tenant')
@section('title', 'Poin Pelanggaran & Prestasi')
@section('header-action')
    <a href="{{ route('school.web.points.types') }}" class="btn btn-outline-primary"><i class="fas fa-list"></i> Jenis & ambang</a>
@endsection
@section('main')
    @if (! $adaJenis)
        <div class="alert alert-warning">Belum ada jenis pelanggaran / prestasi. Buka <a href="{{ route('school.web.points.types') }}">Jenis & ambang</a> untuk mengisi bawaan atau menambah sendiri.</div>
    @endif
    <div class="card">
        <div class="card-header"><h4>Peringatan ambang poin {{ $semua ? '(semua)' : '(belum ditindaklanjuti)' }}</h4>
            <div class="card-header-action"><a href="{{ route('school.web.points.index', array_filter(['semua' => $semua ? null : 1, 'kelas' => request('kelas')])) }}" class="btn btn-sm btn-light">{{ $semua ? 'Hanya yang belum' : 'Tampilkan semua' }}</a></div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Tercapai</th><th>Siswa</th><th>Kelas</th><th>Ambang</th><th>Poin</th><th>Tindakan</th><th>Ditangani</th>@if ($ubah && ! $semua)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse ($alerts as $a)
                        <tr>
                            <td class="small">{{ \Carbon\Carbon::parse($a['tercapai'])->format('d/m/Y') }}</td>
                            <td>{{ $a['nama'] }} <span class="small text-muted">{{ $a['nis'] }}</span></td>
                            <td>{{ $a['kelas'] }}</td>
                            <td class="font-weight-bold">{{ $a['ambang'] }}</td>
                            <td>{{ $a['poin'] }}</td>
                            <td class="small wrap">{{ $a['tindakan'] }}</td>
                            <td class="small">{{ $a['ditangani'] }}</td>
                            @if ($ubah && ! $semua)
                                <td>
                                    <form method="POST" action="{{ route('school.web.points.alerts.handle', $a['_hit_id']) }}" class="form-inline">
                                        @csrf
                                        <input type="text" name="notes" class="form-control form-control-sm mr-1" maxlength="2000" required placeholder="Tindak lanjut" style="width:170px">
                                        <button class="btn btn-sm btn-success">Selesai</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada peringatan.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h4>Rekap poin per kelas</h4>
            @if ($kelas)<div class="card-header-action"><a href="{{ route('school.web.points.export', ['kelas' => $kelas->id]) }}" class="btn btn-sm btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a></div>@endif
        </div>
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                @if ($semua)<input type="hidden" name="semua" value="1">@endif
                <div class="col-md-4 mb-2">
                    <select name="kelas" class="form-control" onchange="this.form.submit()">
                        @foreach ($semuaKelas as $k)<option value="{{ $k->id }}" @selected($kelas?->id === $k->id)>{{ $k->name }}</option>@endforeach
                    </select>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>NIS</th><th>Nama</th><th>Pelanggaran</th><th>Prestasi</th><th>Total</th><th>Ambang</th><th>Periode</th></tr></thead>
                    <tbody>
                    @forelse ($rekap as $r)
                        <tr>
                            <td>{{ $r['nis'] }}</td>
                            <td><a href="{{ route('school.web.points.student', $r['_student_id']) }}" class="font-weight-bold">{{ $r['nama'] }}</a></td>
                            <td>{{ $r['pelanggaran'] }}</td><td>{{ $r['prestasi'] }}</td>
                            <td class="font-weight-bold {{ $r['total'] > 0 ? 'text-danger' : '' }}">{{ $r['total'] }}</td>
                            <td>{{ $r['ambang'] }}</td><td class="small text-muted">{{ $r['periode'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ $kelas ? 'Belum ada siswa di kelas ini.' : 'Belum ada kelas di tahun ajaran aktif.' }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
