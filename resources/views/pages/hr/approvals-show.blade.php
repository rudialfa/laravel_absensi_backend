@extends('layouts.tenant')
@section('title', $j['judul'] . ' — ' . $r['nama'])
@php
    $gambar = $r['lampiran'] && preg_match('/\.(jpe?g|png|gif|webp)(\?.*)?$/i', $r['lampiran']);
@endphp
@section('header-action')
    <a href="{{ route($j['route'] . '.index') }}" class="btn btn-outline-secondary">&laquo; Kembali</a>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">
                    <h4>{{ $r['jenis'] }}</h4>
                    <div class="card-header-action"><span class="badge badge-st-{{ $r['status'] }}">{{ $r['status_label'] }}</span></div>
                </div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Karyawan</dt><dd class="col-sm-8">{{ $r['nama'] }}@if ($r['jabatan'])<div class="small text-muted">{{ $r['jabatan'] }}</div>@endif</dd>
                        <dt class="col-sm-4">Tanggal</dt><dd class="col-sm-8">{{ $r['tanggal'] }}</dd>
                        <dt class="col-sm-4">Lama</dt><dd class="col-sm-8">{{ $r['lama'] }}</dd>
                        <dt class="col-sm-4">Alasan</dt><dd class="col-sm-8" style="white-space:pre-line">{{ $r['alasan'] ?: '–' }}</dd>
                        @if ($r['diajukan'])<dt class="col-sm-4">Diajukan</dt><dd class="col-sm-8">{{ $r['diajukan'] }}</dd>@endif
                        @if ($jenis === 'cuti' && ! empty($mentah['year_summary']))
                            <dt class="col-sm-4">Cuti tahun ini</dt>
                            <dd class="col-sm-8">
                                @foreach ((array) $mentah['year_summary'] as $k => $v)
                                    @if (is_scalar($v))<span class="badge badge-light">{{ str_replace('_', ' ', $k) }}: {{ $v }}</span>@endif
                                @endforeach
                            </dd>
                        @endif
                        @if ($jenis === 'lembur' && ! empty($mentah['attendance']) && is_array($mentah['attendance']))
                            <dt class="col-sm-4">Absen hari itu</dt>
                            <dd class="col-sm-8">Masuk {{ $mentah['attendance']['time_in'] ?? '–' }} &middot; Pulang {{ $mentah['attendance']['time_out'] ?? '–' }}</dd>
                        @endif
                        @if ($r['status'] !== 'pending')
                            <dt class="col-sm-4">Diputuskan</dt>
                            <dd class="col-sm-8">{{ $r['oleh'] ?? '–' }}@if ($r['pada']) &middot; {{ $r['pada'] }}@endif</dd>
                            @if ($r['catatan'])<dt class="col-sm-4">Catatan</dt><dd class="col-sm-8">{{ $r['catatan'] }}</dd>@endif
                        @endif
                    </dl>
                </div>
            </div>
            @if ($r['lampiran'])
                <div class="card">
                    <div class="card-header"><h4>Lampiran</h4></div>
                    <div class="card-body">
                        @if ($gambar)
                            <a href="{{ $r['lampiran'] }}" target="_blank" rel="noopener"><img src="{{ $r['lampiran'] }}" alt="Lampiran" class="img-fluid rounded" style="max-height:420px"></a>
                        @else
                            <a href="{{ $r['lampiran'] }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="fas fa-paperclip"></i> Buka lampiran</a>
                        @endif
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-5">
            @if ($r['status'] === 'pending')
                <div class="card">
                    <div class="card-header"><h4>Keputusan</h4></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route($j['route'] . '.approve', $r['id']) }}" class="mb-4">
                            @csrf
                            <div class="form-group">
                                <label>Catatan (boleh kosong)</label>
                                <textarea name="catatan" class="form-control" rows="2" maxlength="500" style="height:auto"></textarea>
                            </div>
                            <button class="btn btn-success btn-block" onclick="return confirm('Setujui pengajuan ini?')"><i class="fas fa-check"></i> Setujui</button>
                        </form>
                        <form method="POST" action="{{ route($j['route'] . '.reject', $r['id']) }}">
                            @csrf
                            <div class="form-group">
                                <label>Alasan penolakan <span class="text-danger">*</span></label>
                                <textarea name="catatan" class="form-control" rows="2" required minlength="3" maxlength="500" style="height:auto">{{ old('catatan') }}</textarea>
                            </div>
                            <button class="btn btn-danger btn-block" onclick="return confirm('Tolak pengajuan ini?')"><i class="fas fa-times"></i> Tolak</button>
                        </form>
                        <p class="small text-muted mt-3 mb-0">Karyawan menerima notifikasi di aplikasi HP setelah Anda memutuskan, sama seperti persetujuan dari aplikasi HR.</p>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
