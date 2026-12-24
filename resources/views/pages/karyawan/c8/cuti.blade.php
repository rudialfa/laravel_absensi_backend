{{-- C8: cuti karyawan --}}
@extends('layouts.tenant')
@section('title', 'Cuti')
@php $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->translatedFormat('D, d/m/Y') : ''; @endphp
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Ajukan cuti</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('karyawan.cuti.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group"><label>Jenis cuti</label>
                            <select name="type" class="form-control">
                                @foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', 'annual') === $k)>{{ $v }}</option>@endforeach
                            </select></div>
                        <div class="form-row">
                            <div class="form-group col"><label>Mulai</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date') }}" min="{{ now()->subDays(30)->toDateString() }}" required></div>
                            <div class="form-group col"><label>Selesai</label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}" required></div>
                        </div>
                        <div class="form-group"><label>Alasan</label><textarea name="reason" class="form-control" rows="3" minlength="5" maxlength="1000" required>{{ old('reason') }}</textarea></div>
                        <div class="form-group"><label>Lampiran <small class="text-muted">(JPG/PNG/PDF, maks 3 MB, opsional)</small></label><input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="form-control-file"></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Ajukan ke HR</button>
                    </form>
                    <p class="small text-muted mt-2 mb-0">Tanggal tidak boleh bentrok dengan cuti lain yang masih menunggu / disetujui.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            @include('pages.karyawan.c8._saring', ['pilihan' => ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan']])
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Jenis</th><th>Tanggal</th><th>Lama</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                    @forelse ($isi as $x)
                        <tr>
                            <td>{{ $x['type_label'] ?? ($jenis[$x['type'] ?? ''] ?? ($x['type'] ?? '')) }}</td>
                            <td class="small">{{ $tgl($x['start_date'] ?? null) }}@if (($x['end_date'] ?? null) && $x['end_date'] !== ($x['start_date'] ?? null)) – {{ $tgl($x['end_date']) }} @endif</td>
                            <td class="small">{{ $x['total_days'] ?? '' }}{{ isset($x['total_days']) ? ' hari' : '' }}</td>
                            <td class="wrap small">{{ $x['reason'] ?? '' }}@if (! empty($x['attachment_url'])) <a href="{{ $x['attachment_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i></a> @endif
                                @if (! empty($x['approval_note']))<div class="text-muted">HR: {{ $x['approval_note'] }}</div>@endif</td>
                            <td>@include('pages.karyawan.c8._status', ['s' => $x['status'] ?? 'pending'])</td>
                            <td>@if (($x['status'] ?? '') === 'pending')
                                <form method="POST" action="{{ route('karyawan.cuti.cancel', $x['id']) }}" onsubmit="return confirm('Batalkan pengajuan cuti ini?')">@csrf<button class="btn btn-sm btn-light text-danger" title="Batalkan"><i class="fas fa-times"></i></button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Belum ada pengajuan cuti.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
            @include('pages.hr._pager', ['hal' => $hal])
        </div>
    </div>
@endsection
