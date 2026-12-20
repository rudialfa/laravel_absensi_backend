@extends('layouts.tenant')
@section('title', 'Izin')
@section('main')
    @php
        $C = \App\Http\Controllers\Web\School\PermissionController::class;
        $warna = ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger', 'dibatalkan' => 'light', 'keluar' => 'info', 'selesai' => 'secondary'];
        $tgl = fn ($d) => $d ? $d->format('d/m/Y') : '';
        $jam = fn ($d) => $d ? $d->copy()->setTimezone($tz)->format('d/m H:i') : '';
        $rute = ['siswa' => 'students', 'pegawai' => 'staff', 'asrama' => 'boarding'][$jenis];
    @endphp
    <ul class="nav nav-tabs mb-3">
        @foreach ($C::JENIS as $k => $v)
            <li class="nav-item"><a class="nav-link {{ $jenis === $k ? 'active' : '' }}" href="{{ route('school.web.permissions.index', ['jenis' => $k]) }}">{{ $v }}
                @if ($menunggu[$k])<span class="badge badge-warning">{{ $menunggu[$k] }}</span>@endif</a></li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-body pb-2">
            <ul class="nav nav-pills mb-3">
                @foreach ($C::STATUS as $k => $v)
                    <li class="nav-item"><a class="nav-link {{ $status === $k ? 'active' : '' }}" href="{{ route('school.web.permissions.index', array_filter(['jenis' => $jenis, 'status' => $k, 'q' => request('q')])) }}">{{ $v }}</a></li>
                @endforeach
            </ul>
            <form class="form-row" method="GET">
                <input type="hidden" name="jenis" value="{{ $jenis }}"><input type="hidden" name="status" value="{{ $status }}">
                <div class="col-md-6 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="{{ $jenis === 'pegawai' ? 'Cari nama guru / staf' : 'Cari nama siswa atau NIS' }}"></div>
                <div class="col-md-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i> Cari</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-sm mb-0 tw-table">
                    <thead><tr>
                        <th>{{ $jenis === 'pegawai' ? 'Guru / staf' : 'Siswa' }}</th><th>Jenis</th><th>{{ $jenis === 'asrama' ? 'Berangkat – kembali' : 'Tanggal' }}</th>
                        <th>Alasan</th><th>Diajukan</th><th>Status</th>@if ($ubah)<th style="min-width:260px"></th>@endif
                    </tr></thead>
                    <tbody>
                    @forelse ($rows as $i)
                        <tr>
                            <td>
                                @if ($jenis === 'pegawai')
                                    <span class="font-weight-bold">{{ $i->user?->name }}</span> <span class="small text-muted">{{ $i->user?->role }}</span>
                                @else
                                    <a href="{{ route('school.web.students.show', $i->student_id) }}" class="font-weight-bold">{{ $i->student?->name }}</a>
                                    <div class="small text-muted">{{ $i->student?->nis }}{{ $jenis === 'siswa' && $i->student?->currentClass ? ' · ' . $i->student->currentClass->name : '' }}{{ $jenis === 'asrama' && $i->dormitory ? ' · ' . $i->dormitory->name : '' }}</div>
                                @endif
                            </td>
                            <td>{{ ucfirst($i->type) }}</td>
                            <td class="small">
                                @if ($jenis === 'asrama'){{ $jam($i->depart_at) }} – {{ $jam($i->return_due_at) }}
                                    @if ($i->pickup_name)<div class="text-muted">Dijemput: {{ $i->pickup_name }}</div>@endif
                                    @if ($i->late_minutes)<div class="text-danger">Terlambat kembali {{ $i->late_minutes }} menit</div>@endif
                                @else{{ $tgl($i->start_date) }}{{ $i->end_date && ! $i->end_date->eq($i->start_date) ? ' – ' . $tgl($i->end_date) : '' }}@endif
                            </td>
                            <td class="wrap small">{{ $i->reason }}</td>
                            <td class="small">{{ $i->created_at?->copy()->setTimezone($tz)->format('d/m H:i') }}
                                @if ($jenis !== 'pegawai')<div class="text-muted">{{ $i->submitted_as === 'wali' ? 'oleh wali' : 'oleh ' . ($i->submitter?->name ?? $i->submitted_as) }}</div>@endif</td>
                            <td><span class="badge badge-{{ $warna[$i->status] ?? 'light' }}">{{ ucfirst($i->status) }}</span>
                                @if ($i->decider)<div class="small text-muted">{{ $i->decider->name }}</div>@endif
                                @if ($i->decision_note)<div class="small text-muted wrap">"{{ $i->decision_note }}"</div>@endif</td>
                            @if ($ubah)
                                <td class="text-right">
                                    @if ($i->status === 'menunggu')
                                        <form method="POST" action="{{ route('school.web.permissions.' . $rute . '.decide', $i->id) }}" class="form-inline justify-content-end">
                                            @csrf
                                            <input type="text" name="note" class="form-control form-control-sm mr-1 mb-1" maxlength="255" placeholder="Catatan (opsional)" style="width:150px">
                                            <button name="approve" value="1" class="btn btn-sm btn-success mr-1 mb-1">Setujui</button>
                                            <button name="approve" value="0" class="btn btn-sm btn-outline-danger mb-1">Tolak</button>
                                        </form>
                                    @endif
                                    @if (in_array($i->status, ['menunggu', 'disetujui'], true))
                                        <form method="POST" action="{{ route('school.web.permissions.' . $rute . '.cancel', $i->id) }}" class="d-inline"
                                              onsubmit="return confirm('Batalkan izin ini?{{ $jenis !== 'asrama' && $i->status === 'disetujui' ? ' Absensi yang diisi izin dikembalikan.' : '' }}')">
                                            @csrf <button class="btn btn-sm btn-link text-danger p-0">Batalkan</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada izin {{ $status !== 'semua' ? strtolower($C::STATUS[$status] ?? $status) : '' }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])

    @if ($ubah && $jenis === 'siswa')
        <div class="card mt-4" style="max-width:820px">
            <div class="card-header"><h4>Catat izin siswa langsung</h4></div>
            <form method="POST" action="{{ route('school.web.permissions.students.record') }}">
                @csrf
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>NIS</label><input type="text" name="nis" class="form-control" maxlength="30" required value="{{ old('nis') }}"></div>
                        <div class="form-group col-md-3"><label>Jenis</label>
                            <select name="type" class="form-control"><option value="izin">Izin</option><option value="sakit" @selected(old('type') === 'sakit')>Sakit</option></select></div>
                        <div class="form-group col-md-3"><label>Mulai</label><input type="date" name="start_date" class="form-control" required value="{{ old('start_date', $hariIni) }}"></div>
                        <div class="form-group col-md-3"><label>Sampai</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                    </div>
                    <div class="form-group mb-0"><label>Alasan</label><input type="text" name="reason" class="form-control" maxlength="1000" required value="{{ old('reason') }}" placeholder="misalnya surat dokter / telepon orang tua"></div>
                    <small class="text-muted">Langsung disetujui, absensi hari sekolah dalam rentang diisi izin/sakit (hari yang sudah tap kartu tidak diubah), dan wali mendapat notifikasi. Paling jauh 30 hari ke belakang.</small>
                </div>
                <div class="card-footer text-right"><button class="btn btn-primary">Catat izin</button></div>
            </form>
        </div>
    @endif
@endsection
