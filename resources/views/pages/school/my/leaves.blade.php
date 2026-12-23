@extends('layouts.tenant')
@section('title', 'Izin Siswa')
@section('header-action')
    <a href="{{ route('school.web.my.homeroom') }}" class="btn btn-outline-secondary">&laquo; Wali kelas</a>
@endsection
@section('main')
    @php $warna = ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger', 'dibatalkan' => 'light']; @endphp
    <ul class="nav nav-pills mb-3">
        @foreach (['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan', 'semua' => 'Semua'] as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('school.web.my.homeroom.leaves', ['status' => $k]) }}">{{ $v }}</a></li>
        @endforeach
    </ul>
    @unless ($wali)<div class="alert alert-light">Izin siswa diputuskan wali kelas. Anda belum menjadi wali kelas, jadi daftar ini kosong.</div>@endunless
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr><th>Siswa</th><th>Jenis</th><th>Tanggal</th><th>Alasan</th><th>Diajukan</th><th>Status</th><th style="min-width:280px"></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $i)
                        <tr>
                            <td>@if ($i['student'])<a href="{{ route('school.web.my.students.show', $i['student']['id']) }}">{{ $i['student']['name'] }}</a> <span class="small text-muted">{{ $i['student']['class'] }}</span>@endif</td>
                            <td>{{ ucfirst($i['type']) }}</td>
                            <td class="small">{{ \Carbon\Carbon::parse($i['start_date'])->format('d/m/Y') }}{{ $i['end_date'] !== $i['start_date'] ? ' – ' . \Carbon\Carbon::parse($i['end_date'])->format('d/m/Y') : '' }}</td>
                            <td class="wrap small">{{ $i['reason'] }}</td>
                            <td class="small">{{ $i['submitted_as'] === 'wali' ? 'wali' : $i['submitted_by'] }}</td>
                            <td><span class="badge badge-{{ $warna[$i['status']] ?? 'light' }}">{{ $i['status'] }}</span>@if ($i['decided_by'])<div class="small text-muted">{{ $i['decided_by'] }}</div>@endif</td>
                            <td class="text-right">
                                @if ($i['status'] === 'menunggu')
                                    <form method="POST" action="{{ route('school.web.my.homeroom.leaves.decide', $i['id']) }}" class="form-inline justify-content-end">@csrf
                                        <input type="text" name="note" class="form-control form-control-sm mr-1" maxlength="255" placeholder="Catatan" style="width:120px">
                                        <button name="approve" value="1" class="btn btn-sm btn-success mr-1">Setujui</button>
                                        <button name="approve" value="0" class="btn btn-sm btn-outline-danger">Tolak</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada izin.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
