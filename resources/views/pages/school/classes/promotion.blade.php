@extends('layouts.tenant')
@section('title', 'Kenaikan Kelas')
@section('header-action')
    <a href="{{ route('school.web.classes.index') }}" class="btn btn-outline-secondary">&laquo; Daftar kelas</a>
    <a href="{{ route('school.web.classes.years') }}" class="btn btn-outline-primary">Tahun ajaran</a>
@endsection
@section('main')
    @php
        $aksiSiswa = \App\Http\Controllers\Web\School\PromotionController::AKSI_SISWA;
        $warna = ['naik' => 'success', 'tinggal' => 'warning', 'lulus' => 'primary', 'keluar' => 'secondary', 'gagal' => 'danger'];
        $galatJalankan = $galatJalankan ?? null;
    @endphp
    <div class="card">
        <div class="card-body pb-2">
            <form class="form-row" method="GET" action="{{ route('school.web.classes.promotion') }}">
                <div class="col-md-4 mb-2"><label class="small mb-0">Dari tahun ajaran</label>
                    <select name="dari" class="form-control">@foreach ($tahunList as $t)<option value="{{ $t->id }}" @selected($dari?->id === $t->id)>{{ $t->name }}{{ $t->is_active ? ' (aktif)' : '' }}</option>@endforeach</select></div>
                <div class="col-md-4 mb-2"><label class="small mb-0">Ke tahun ajaran</label>
                    <select name="ke" class="form-control"><option value="">Pilih</option>@foreach ($tahunList as $t)<option value="{{ $t->id }}" @selected($ke?->id === $t->id)>{{ $t->name }}{{ $t->is_active ? ' (aktif)' : '' }}</option>@endforeach</select></div>
                <div class="col-md-2 mb-2 d-flex align-items-end"><button class="btn btn-primary btn-block">Susun rencana</button></div>
            </form>
            <small class="text-muted">Langkah: buat tahun ajaran baru beserta kelas-kelasnya dulu, susun rencana, periksa, lalu jalankan. Tidak ada yang berubah sebelum tombol "Jalankan" ditekan.</small>
        </div>
    </div>

    @if (! $ke)
        <div class="alert alert-warning">Belum ada tahun ajaran tujuan sesudah {{ $dari?->name ?? 'tahun ajaran aktif' }}.
            <a href="{{ route('school.web.classes.years') }}">Buat tahun ajaran baru</a>, lalu tambahkan kelas-kelasnya.</div>
    @elseif ($galat)
        <div class="alert alert-danger">{{ $galat }}</div>
    @elseif ($rencana)
        @if ($galatJalankan)<div class="alert alert-danger">{{ $galatJalankan }}</div>@endif
        <div class="card">
            <div class="card-header"><h4>1. Tujuan per kelas ({{ $dari->name }} &rarr; {{ $ke->name }})</h4></div>
            <form method="GET" action="{{ route('school.web.classes.promotion') }}">
                <input type="hidden" name="dari" value="{{ $dari->id }}"><input type="hidden" name="ke" value="{{ $ke->id }}">
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        <thead><tr><th>Kelas asal</th><th>Siswa aktif</th><th>Tujuan</th></tr></thead>
                        <tbody>
                        @forelse ($kelasAsal->where('students_count', '>', 0) as $k)
                            <tr>
                                <td class="font-weight-bold">{{ $k->name }}</td><td>{{ $k->students_count }}</td>
                                <td>
                                    <select name="peta[{{ $k->id }}]" class="form-control form-control-sm" style="max-width:260px">
                                        <option value="">Otomatis</option>
                                        <option value="lulus" @selected(($peta[$k->id] ?? null) === 'lulus')>Lulus semua</option>
                                        @foreach ($kelasTujuan->where('school_unit_id', $k->school_unit_id) as $kt)
                                            <option value="{{ $kt->id }}" @selected(($peta[$k->id] ?? null) === $kt->id)>{{ $kt->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-muted py-3">Tidak ada siswa aktif di kelas tahun ajaran {{ $dari->name }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer text-right"><button class="btn btn-outline-primary">Terapkan tujuan kelas</button></div>
            </form>
        </div>

        <div class="card">
            <div class="card-header"><h4>2. Rencana per siswa</h4>
                <div class="card-header-action">
                    @foreach ($rencana['summary'] as $k => $n)
                        @if ($k !== 'total')<span class="badge badge-{{ $warna[$k] ?? 'light' }}">{{ $k }} {{ $n }}</span>@endif
                    @endforeach
                    <span class="badge badge-light">total {{ $rencana['summary']['total'] }}</span>
                </div>
            </div>
            @if ($rencana['errors'])
                <div class="card-body pb-0">
                    <div class="alert alert-danger">
                        <b>{{ count($rencana['errors']) }} kesalahan</b>, kenaikan kelas belum bisa dijalankan:
                        <ul class="mb-0 pl-3">@foreach ($rencana['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                    </div>
                </div>
            @endif
            <form method="POST" action="{{ route('school.web.classes.promotion.run') }}">
                @csrf
                <input type="hidden" name="dari" value="{{ $dari->id }}"><input type="hidden" name="ke" value="{{ $ke->id }}">
                @foreach ($peta as $asal => $tujuan)<input type="hidden" name="peta[{{ $asal }}]" value="{{ $tujuan }}">@endforeach
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height:560px;overflow:auto">
                        <table class="table table-sm table-striped mb-0 tw-table">
                            <thead><tr><th>NIS</th><th>Nama</th><th>Kelas asal</th><th>Rencana</th><th>Kelas tujuan</th>@if ($ubah)<th>Ubah untuk siswa ini</th>@endif</tr></thead>
                            <tbody>
                            @foreach ($rencana['moves'] as $m)
                                <tr>
                                    <td>{{ $m['nis'] }}</td><td>{{ $m['nama'] }}</td><td>{{ $m['kelas_asal'] }}</td>
                                    <td><span class="badge badge-{{ $warna[$m['aksi']] ?? 'light' }}">{{ $m['aksi'] }}</span></td>
                                    <td>{{ $m['kelas_tujuan'] }}</td>
                                    @if ($ubah)
                                        <td>
                                            @php $pilih = $perSiswa[$m['student_id']] ?? ''; @endphp
                                            <select name="siswa[{{ $m['student_id'] }}]" class="form-control form-control-sm" style="max-width:220px">
                                                <option value="">Ikut kelas</option>
                                                @foreach ($aksiSiswa as $k => $v)<option value="{{ $k }}" @selected($pilih === $k)>{{ $v }}</option>@endforeach
                                                <optgroup label="Masuk kelas">
                                                    @foreach ($kelasTujuan as $kt)<option value="{{ $kt->id }}" @selected($pilih === $kt->id)>{{ $kt->name }}</option>@endforeach
                                                </optgroup>
                                            </select>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($ubah && $rencana['moves'])
                    <div class="card-footer">
                        <div class="form-row align-items-end">
                            <div class="col-md-3 mb-2"><label class="small mb-0">Tanggal mulai di kelas baru</label>
                                <input type="date" name="tanggal" class="form-control" value="{{ $ke->start_date?->toDateString() }}"></div>
                            <div class="col-md-4 mb-2">
                                <div class="custom-control custom-checkbox">
                                    <input type="checkbox" class="custom-control-input" id="aktifkan" name="aktifkan" value="1">
                                    <label class="custom-control-label" for="aktifkan">Sekaligus jadikan {{ $ke->name }} tahun ajaran aktif</label>
                                </div>
                            </div>
                            <div class="col-md-5 mb-2 text-right">
                                <button name="jalankan" value="0" class="btn btn-outline-primary">Periksa ulang</button>
                                <button name="jalankan" value="1" class="btn btn-danger" {{ $rencana['errors'] ? 'disabled' : '' }}
                                        onclick="return confirm('Jalankan kenaikan kelas untuk {{ $rencana['summary']['total'] }} siswa? Ini mengubah kelas semua siswa di rencana.')">Jalankan kenaikan kelas</button>
                            </div>
                        </div>
                        <small class="text-muted">Riwayat kelas tetap tersimpan. Siswa lulus / keluar: kartu RFID dinonaktifkan dan masa tinggal asramanya ditutup.
                            Siswa yang sudah dipindah sejak rencana disusun akan dilewati.</small>
                    </div>
                @endif
            </form>
        </div>
    @endif
@endsection
