@extends('layouts.tenant')
@section('title', 'Jurnal Mengajar')
@section('header-action')
    <a href="{{ route('school.web.schedules.index') }}" class="btn btn-outline-secondary">&laquo; Jadwal</a>
@endsection
@section('main')
    @php $C = \App\Http\Controllers\Web\School\ScheduleController::class; @endphp
    <ul class="nav nav-tabs mb-3">
        @foreach ($C::TAB_JURNAL as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $tab === $k ? 'active' : '' }}" href="{{ route('school.web.schedules.journal', array_filter(['tab' => $k, 'dari' => $dari, 'sampai' => $sampai, 'kelas' => $kelas?->id, 'guru' => $guru?->id])) }}">{{ $v }}</a></li>
        @endforeach
    </ul>
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="col-md-2 mb-2"><input type="date" name="dari" class="form-control" value="{{ $dari }}"></div>
                <div class="col-md-2 mb-2"><input type="date" name="sampai" class="form-control" value="{{ $sampai }}"></div>
                @if ($tab !== 'guru')
                    <div class="col-md-3 mb-2"><select name="kelas" class="form-control"><option value="">{{ $tab === 'mapel' ? 'Pilih kelas' : 'Semua kelas' }}</option>@foreach ($kelasList as $k)<option value="{{ $k->id }}" @selected($kelas?->id === $k->id)>{{ $k->name }}</option>@endforeach</select></div>
                @endif
                @if ($tab !== 'mapel')
                    <div class="col-md-3 mb-2"><select name="guru" class="form-control"><option value="">Semua guru</option>@foreach ($guruList as $g)<option value="{{ $g->id }}" @selected($guru?->id === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
                @endif
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block">Tampilkan</button></div>
            </form>
            <small class="text-muted">Rentang paling panjang 92 hari.</small>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h4>{{ $judul }} <small class="text-muted">{{ \Carbon\Carbon::parse($dari)->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($sampai)->format('d/m/Y') }}</small></h4>
            @unless ($pesan)
                <div class="card-header-action"><a href="{{ route('school.web.schedules.journal.export', array_filter(['tab' => $tab, 'dari' => $dari, 'sampai' => $sampai, 'kelas' => $kelas?->id, 'guru' => $guru?->id])) }}" class="btn btn-sm btn-success"><i class="fas fa-file-excel"></i> Unduh Excel</a></div>
            @endunless
        </div>
        <div class="card-body p-0">
            @if ($pesan)
                <p class="text-muted text-center py-4 mb-0">{{ $pesan }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        @if ($tab === 'guru')
                            <thead><tr><th>Guru</th><th>Jadwal</th><th>Terlaksana</th><th>Digantikan</th><th>Kosong</th><th>Belum diisi</th><th>Tanpa materi</th><th>Menggantikan</th><th>% terisi</th></tr></thead>
                            <tbody>
                            @forelse ($rows as $r)
                                <tr><td class="font-weight-bold">{{ $r['guru'] }}</td><td>{{ $r['jadwal'] }}</td><td>{{ $r['terlaksana'] }}</td><td>{{ $r['digantikan'] }}</td><td>{{ $r['kosong'] }}</td>
                                    <td class="{{ $r['belum_diisi'] ? 'text-danger font-weight-bold' : '' }}">{{ $r['belum_diisi'] }}</td><td>{{ $r['tanpa_materi'] }}</td><td>{{ $r['menggantikan'] }}</td>
                                    <td>{{ $r['persen_terisi'] !== null ? $r['persen_terisi'] . '%' : '–' }}</td></tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">Belum ada jadwal mengajar.</td></tr>
                            @endforelse
                            </tbody>
                        @elseif ($tab === 'mapel')
                            <thead><tr><th>NIS</th><th>Nama</th><th>Mapel</th><th>Pertemuan</th><th>Hadir</th><th>Terlambat</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>% hadir</th></tr></thead>
                            <tbody>
                            @forelse ($rows as $r)
                                <tr><td>{{ $r['nis'] }}</td><td>{{ $r['nama'] }}</td><td>{{ $r['mapel'] }}</td><td>{{ $r['pertemuan'] }}</td><td>{{ $r['hadir'] }}</td><td>{{ $r['terlambat'] }}</td>
                                    <td>{{ $r['izin'] }}</td><td>{{ $r['sakit'] }}</td><td class="{{ $r['alpa'] ? 'text-danger font-weight-bold' : '' }}">{{ $r['alpa'] }}</td>
                                    <td>{{ $r['persen_hadir'] !== null ? $r['persen_hadir'] . '%' : '–' }}</td></tr>
                            @empty
                                <tr><td colspan="10" class="text-center text-muted py-4">Belum ada pertemuan yang tercatat.</td></tr>
                            @endforelse
                            </tbody>
                        @else
                            <thead><tr><th>Tanggal</th><th>Jam</th><th>Kelas</th><th>Mapel</th><th>Guru</th><th>Status</th><th>Materi</th><th>Hadir</th><th>Tidak hadir</th></tr></thead>
                            <tbody>
                            @forelse ($rows as $r)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($r['tanggal'])->format('d/m/Y') }}</td><td class="small">{{ $r['jam'] }}</td><td>{{ $r['kelas'] }}</td><td>{{ $r['mapel'] }}</td>
                                    <td class="small">{{ $r['guru'] }}{{ $r['diajar_oleh'] !== '-' && $r['status'] === 'diganti' ? ' (diganti ' . $r['diajar_oleh'] . ')' : '' }}</td>
                                    <td><span class="badge badge-{{ ['terlaksana' => 'success', 'diganti' => 'info', 'kosong' => 'secondary'][$r['status']] ?? 'light' }}">{{ $r['status'] }}</span></td>
                                    <td class="wrap small">{{ $r['materi'] }}@if ($r['catatan'])<div class="text-muted">{{ $r['catatan'] }}</div>@endif</td>
                                    <td>{{ $r['hadir'] }}</td><td class="{{ $r['tidak_hadir'] ? 'text-danger' : '' }}">{{ $r['tidak_hadir'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">Belum ada jurnal mengajar pada rentang ini. Guru mengisi jurnal dari aplikasi HP.</td></tr>
                            @endforelse
                            </tbody>
                        @endif
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
