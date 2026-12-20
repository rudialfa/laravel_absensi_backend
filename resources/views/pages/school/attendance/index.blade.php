@extends('layouts.tenant')
@section('title', 'Absensi Siswa')
@section('header-action')
    <a href="{{ route('school.web.attendance.recap', $kelas ? ['kelas' => $kelas->id] : []) }}" class="btn btn-outline-primary"><i class="fas fa-table"></i> Rekap</a>
@endsection
@section('main')
    @php
        $label = \App\Http\Controllers\Web\School\AttendanceController::LABEL;
        $warna = ['hadir' => 'success', 'terlambat' => 'warning', 'izin' => 'info', 'sakit' => 'primary', 'alpa' => 'danger', 'belum_tercatat' => 'secondary', 'libur' => 'secondary'];
    @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row align-items-end" method="GET">
                <div class="col-md-3 mb-2"><label class="small mb-1">Tanggal</label><input type="date" name="tanggal" class="form-control" value="{{ $tgl }}" max="{{ $hariIni }}"></div>
                <div class="col-md-4 mb-2">
                    <label class="small mb-1">Kelas</label>
                    <select name="kelas" class="form-control">
                        <option value="">Semua kelas (ringkasan)</option>
                        @foreach ($semuaKelas as $k)<option value="{{ $k->id }}" @selected($kelas?->id === $k->id)>{{ $k->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Tampilkan</button></div>
            </form>
            <div class="d-flex flex-wrap mt-1">
                @foreach ($label as $k => $v)
                    @if (! empty($ringkas[$k]))<span class="mr-3 mb-1"><span class="badge badge-{{ $warna[$k] }}">{{ $ringkas[$k] }}</span> {{ $v }}</span>@endif
                @endforeach
            </div>
        </div>
    </div>

    @if (! $kelas)
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-sm mb-0 tw-table">
                        <thead><tr><th>Kelas</th><th>Siswa</th><th>Hadir</th><th>Terlambat</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Belum tercatat</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($perKelas as $nama => $p)
                            @php $k = $semuaKelas->firstWhere('name', $nama); @endphp
                            <tr>
                                <td class="font-weight-bold">{{ $nama }}</td><td>{{ $p['jumlah'] }}</td><td>{{ $p['hadir'] }}</td><td>{{ $p['terlambat'] }}</td>
                                <td>{{ $p['izin'] }}</td><td>{{ $p['sakit'] }}</td><td>{{ $p['alpa'] }}</td>
                                <td>{!! $p['belum_tercatat'] ? '<span class="text-danger font-weight-bold">' . $p['belum_tercatat'] . '</span>' : '0' !!}@if ($p['libur']) <span class="text-muted small">(libur {{ $p['libur'] }})</span>@endif</td>
                                <td class="text-right">@if ($k)<a href="{{ route('school.web.attendance.index', ['tanggal' => $tgl, 'kelas' => $k->id]) }}" class="btn btn-sm btn-outline-primary">{{ $ubah ? 'Isi / koreksi' : 'Lihat' }}</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada siswa aktif.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('school.web.attendance.save') }}">
            @csrf
            <input type="hidden" name="tanggal" value="{{ $tgl }}">
            <input type="hidden" name="kelas" value="{{ $kelas->id }}">
            <div class="card">
                @if ($ubah && $baris)
                    <div class="card-header">
                        <h4>Kelas {{ $kelas->name }} &middot; {{ \Carbon\Carbon::parse($tgl)->translatedFormat('l, d F Y') }}</h4>
                        <div class="card-header-action">
                            <button type="button" class="btn btn-sm btn-outline-success" data-isi="hadir">Yang belum tercatat = Hadir</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-isi="alpa">Yang belum tercatat = Alpa</button>
                        </div>
                    </div>
                @endif
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-sm mb-0 tw-table">
                            <thead><tr><th>NIS</th><th>Nama</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th>@if ($ubah)<th>Ubah status</th><th>Catatan</th>@else<th>Catatan</th>@endif</tr></thead>
                            <tbody>
                            @forelse ($baris as $b)
                                <tr>
                                    <td>{{ $b['nis'] }}</td>
                                    <td><a href="{{ route('school.web.attendance.student', ['id' => $b['_id'], 'bulan' => substr($tgl, 0, 7)]) }}">{{ $b['nama'] }}</a></td>
                                    <td>@include('pages.school.attendance._badge', ['st' => $b['status']])</td>
                                    <td>{{ $b['jam_masuk'] ?: '–' }}</td>
                                    <td>{{ $b['jam_pulang'] ?: '–' }}</td>
                                    <td>{{ $b['menit_terlambat'] ? $b['menit_terlambat'] . ' mnt' : '' }}</td>
                                    @if ($ubah)
                                        <td>
                                            <select name="status[{{ $b['_id'] }}]" class="form-control form-control-sm status-pilih" data-awal="{{ $b['status'] }}" style="min-width:120px">
                                                <option value="">{{ in_array($b['status'], ['belum_tercatat', 'libur'], true) ? '– tidak diisi –' : '– tetap –' }}</option>
                                                @foreach (\App\Models\School\StudentAttendance::STATUS as $st)<option value="{{ $st }}" @selected($st === $b['status'])>{{ $label[$st] }}</option>@endforeach
                                            </select>
                                        </td>
                                        <td><input type="text" name="catatan[{{ $b['_id'] }}]" class="form-control form-control-sm" maxlength="255" value="{{ $b['keterangan'] }}" style="min-width:160px"></td>
                                    @else
                                        <td class="small">{{ $b['keterangan'] }}</td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada siswa di kelas ini.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($ubah && $baris)
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <small class="text-muted">Hanya baris yang berubah yang disimpan. Jam tap kartu tidak dihapus saat status dikoreksi.</small>
                        <button class="btn btn-primary"><i class="fas fa-save"></i> Simpan absensi</button>
                    </div>
                @endif
            </div>
        </form>
    @endif
@endsection
@push('scripts')
    <script>
        document.querySelectorAll('[data-isi]').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('.status-pilih').forEach(function (s) {
                    if (s.dataset.awal === 'belum_tercatat' && s.value === '') { s.value = b.dataset.isi; }
                });
            });
        });
    </script>
@endpush
