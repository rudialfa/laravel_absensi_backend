{{-- C8: laporan harian karyawan (target pagi + pencapaian sore) --}}
@extends('layouts.tenant')
@section('title', 'Laporan Harian')
@php
    $r = (array) ($hariIni['data'] ?? []);
    $info = (array) ($hariIni['info'] ?? []);
    $progres = ['pending_evening' => ['warning', 'Sore belum diisi'], 'achieved' => ['success', 'Tercapai'], 'not_achieved' => ['danger', 'Tidak tercapai']];
@endphp
@section('header-action')
    <form method="GET" class="form-inline">
        <input type="month" name="bulan" class="form-control form-control-sm mr-2" value="{{ $bulan->format('Y-m') }}" max="{{ now()->format('Y-m') }}">
        <button class="btn btn-sm btn-primary mr-2">Tampilkan</button>
        <a href="{{ route('karyawan.harian.export', ['bulan' => $bulan->format('Y-m')]) }}" class="btn btn-sm btn-light"><i class="fas fa-file-pdf"></i> PDF</a>
    </form>
@endsection
@section('main')
    <div class="row">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h4>Hari ini · {{ now()->translatedFormat('l, d F Y') }}</h4></div>
                <div class="card-body">
                    @if (! $r)
                        <form method="POST" action="{{ route('karyawan.harian.store') }}" enctype="multipart/form-data">
                            @csrf
                            <div class="form-group"><label>Target hari ini (pagi)</label><textarea name="target" class="form-control" rows="4" minlength="3" maxlength="5000" required>{{ old('target') }}</textarea></div>
                            <div class="form-group"><label>Lampiran <small class="text-muted">(JPG/PNG, maks 2 MB, opsional)</small></label><input type="file" name="attachment" accept="image/jpeg,image/png" class="form-control-file"></div>
                            <button class="btn btn-primary btn-block"><i class="fas fa-save"></i> Simpan target</button>
                        </form>
                    @else
                        @include('pages.karyawan.c8._harian-isi', ['r' => $r])
                    @endif
                </div>
            </div>
            @if (! empty($info['yesterday_pending_id']))
                <div class="card border-warning">
                    <div class="card-header"><h4>Kemarin: pencapaian sore belum diisi</h4></div>
                    <div class="card-body">
                        <p class="small mb-2"><b>Target:</b> {{ $info['yesterday_pending_target'] ?? '' }}</p>
                        @include('pages.karyawan.c8._harian-sore', ['id' => (int) $info['yesterday_pending_id']])
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-7">
            <div class="mb-3 small">
                <span class="badge badge-light mr-1">Hari dilaporkan: <b>{{ $ringkas['total_days'] ?? 0 }}</b></span>
                <span class="badge badge-light mr-1">Tercapai: <b>{{ $ringkas['total_achieved'] ?? 0 }}</b></span>
                <span class="badge badge-light mr-1">Tidak tercapai: <b>{{ $ringkas['total_not_achieved'] ?? 0 }}</b></span>
                <span class="badge badge-light mr-1">Sore belum diisi: <b>{{ $ringkas['total_pending'] ?? 0 }}</b></span>
                <span class="badge badge-light">Capaian: <b>{{ $ringkas['achievement_rate'] ?? 0 }}%</b></span>
            </div>
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Target</th><th>Pencapaian</th><th>Status</th></tr></thead>
                    @forelse ($isi as $x)
                        @php $p = $progres[$x['progress_status'] ?? ''] ?? ['light', $x['progress_status'] ?? '']; @endphp
                        <tr>
                            <td class="small">{{ $x['date_label'] ?? $x['date'] ?? '' }}</td>
                            <td class="wrap small">{{ $x['target'] ?? '' }}@if (! empty($x['attachment_url'])) <a href="{{ $x['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i></a> @endif</td>
                            <td class="wrap small">{{ $x['achievement'] ?? '' }}@if (! empty($x['reason_not_achieved']))<div class="text-muted">Alasan: {{ $x['reason_not_achieved'] }}</div>@endif</td>
                            <td><span class="badge badge-{{ $p[0] }}">{{ $p[1] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-5">Belum ada laporan harian di bulan ini.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
        </div>
    </div>
@endsection
