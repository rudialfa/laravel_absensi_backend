@extends('layouts.tenant')
@section('title', 'Absensi ' . $s->name)
@section('header-action')
    <a href="{{ route('school.web.students.show', $s->id) }}" class="btn btn-outline-secondary">Data siswa</a>
    @if ($s->current_class_id)<a href="{{ route('school.web.attendance.index', ['kelas' => $s->current_class_id]) }}" class="btn btn-outline-primary">Absensi kelas</a>@endif
@endsection
@section('main')
    @php
        $hariNama = \App\Http\Controllers\Web\School\SettingsController::HARI;
        $bulanLalu = \Carbon\Carbon::parse($bulan . '-01')->subMonth()->format('Y-m');
        $bulanDepan = \Carbon\Carbon::parse($bulan . '-01')->addMonth()->format('Y-m');
    @endphp
    <div class="card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
            <div>
                <div class="font-weight-bold">{{ $s->name }} <span class="text-muted">&middot; NIS {{ $s->nis }} &middot; {{ $s->currentClass?->name ?? 'tanpa kelas' }}</span></div>
                <div class="mt-2">
                    @foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa', 'belum_tercatat'] as $k)
                        <span class="mr-3">@include('pages.school.attendance._badge', ['st' => $k]) {{ $jumlah[$k] }}</span>
                    @endforeach
                </div>
            </div>
            <div class="btn-group mt-2">
                <a class="btn btn-outline-secondary" href="{{ route('school.web.attendance.student', ['id' => $s->id, 'bulan' => $bulanLalu]) }}">&laquo;</a>
                <span class="btn btn-light disabled">{{ \Carbon\Carbon::parse($bulan . '-01')->translatedFormat('F Y') }}</span>
                <a class="btn btn-outline-secondary" href="{{ route('school.web.attendance.student', ['id' => $s->id, 'bulan' => $bulanDepan]) }}">&raquo;</a>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Hari</th><th>Status</th><th>Masuk</th><th>Pulang</th><th>Telat</th><th>Catatan</th><th>Sumber</th></tr></thead>
                    <tbody>
                    @foreach ($hari as $h)
                        <tr class="{{ $h['status'] === 'libur' ? 'text-muted' : '' }}">
                            <td>{{ \Carbon\Carbon::parse($h['tanggal'])->format('d/m/Y') }}</td>
                            <td>{{ $hariNama[$h['hari']] }}</td>
                            <td>@include('pages.school.attendance._badge', ['st' => $h['status']])</td>
                            <td>{{ $h['masuk'] }}</td><td>{{ $h['pulang'] }}</td>
                            <td>{{ $h['telat'] ? $h['telat'] . ' mnt' : '' }}</td>
                            <td class="small wrap">{{ $h['catatan'] }}</td>
                            <td class="small text-muted">{{ ['rfid' => 'kartu', 'manual' => 'manual', 'otomatis' => 'otomatis'][$h['sumber']] ?? $h['sumber'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
