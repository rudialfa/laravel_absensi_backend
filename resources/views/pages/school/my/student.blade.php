@extends('layouts.tenant')
@section('title', $s['name'])
@section('header-action')
    <a href="{{ route('school.web.my.homeroom') }}" class="btn btn-outline-secondary">&laquo; Wali kelas</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <table class="table table-sm mb-0">
                        <tr><th>NIS</th><td>{{ $s['nis'] }}</td></tr>
                        <tr><th>Kelas</th><td>{{ $s['class'] }}</td></tr>
                        <tr><th>Jenis kelamin</th><td>{{ ['L' => 'Laki-laki', 'P' => 'Perempuan'][$s['gender']] ?? '' }}</td></tr>
                        @if ($s['is_boarding'])<tr><th>Asrama</th><td>mukim</td></tr>@endif
                        <tr><th>Hari ini</th><td>@if ($s['today'])@include('pages.school.attendance._badge', ['st' => $s['today']['status']]) {{ $s['today']['check_in'] }}@else<span class="text-muted">belum tercatat</span>@endif</td></tr>
                        <tr><th>Poin {{ $s['points']['periode'] ?? '' }}</th><td class="font-weight-bold">{{ $s['points']['total'] ?? 0 }}
                            <span class="small text-muted">(pelanggaran {{ $s['points']['pelanggaran'] ?? 0 }}, prestasi {{ $s['points']['prestasi'] ?? 0 }})</span></td></tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h4>Catat izin</h4></div>
                <form method="POST" action="{{ route('school.web.my.students.leave', $s['id']) }}">
                    @csrf
                    <div class="card-body form-row">
                        <div class="col-md-3 mb-2"><select name="type" class="form-control"><option value="izin">Izin</option><option value="sakit">Sakit</option></select></div>
                        <div class="col-md-3 mb-2"><input type="date" name="start_date" class="form-control" required value="{{ $hariIni }}"></div>
                        <div class="col-md-3 mb-2"><input type="date" name="end_date" class="form-control" placeholder="sampai"></div>
                        <div class="col-md-12 mb-2"><input type="text" name="reason" class="form-control" maxlength="1000" required placeholder="Alasan (misal surat dokter / telepon orang tua)"></div>
                        <small class="col-12 text-muted">Wali kelas: langsung disetujui & absensi terisi. Guru lain: menunggu persetujuan wali kelas.</small>
                    </div>
                    <div class="card-footer text-right"><button class="btn btn-primary">Catat izin</button></div>
                </form>
            </div>
            <div class="card">
                <div class="card-header"><h4>Catat poin</h4></div>
                @if (! $jenis)
                    <div class="card-body text-muted">Belum ada jenis pelanggaran / prestasi. Minta admin sekolah mengaturnya.</div>
                @else
                    <form method="POST" action="{{ route('school.web.my.students.point', $s['id']) }}" class="card-body form-row">
                        @csrf
                        <div class="col-md-5 mb-2"><select name="violation_type_id" class="form-control">@foreach ($jenis as $j)<option value="{{ $j['id'] }}">{{ $j['category'] === 'prestasi' ? '★ ' : '' }}{{ $j['name'] }} ({{ $j['category'] === 'prestasi' ? '-' : '+' }}{{ $j['points'] }})</option>@endforeach</select></div>
                        <div class="col-md-3 mb-2"><input type="date" name="date" class="form-control" value="{{ $hariIni }}" max="{{ $hariIni }}"></div>
                        <div class="col-md-4 mb-2"><input type="text" name="notes" class="form-control" maxlength="500" placeholder="Catatan"></div>
                        <div class="col-12"><button class="btn btn-outline-primary">Catat poin</button></div>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endsection
