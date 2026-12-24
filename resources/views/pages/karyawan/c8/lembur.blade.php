{{-- C8: pengajuan lembur karyawan --}}
@extends('layouts.tenant')
@section('title', 'Lembur')
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Ajukan lembur</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('karyawan.lembur.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group"><label>Tanggal</label><input type="date" name="date" class="form-control" value="{{ old('date', now()->toDateString()) }}" min="{{ now()->subDays(30)->toDateString() }}" max="{{ now()->addDays(30)->toDateString() }}" required></div>
                        <div class="form-row">
                            <div class="form-group col"><label>Jam mulai</label><input type="time" name="start_time" class="form-control" value="{{ old('start_time') }}" required></div>
                            <div class="form-group col"><label>Jam selesai</label><input type="time" name="end_time" class="form-control" value="{{ old('end_time') }}" required></div>
                        </div>
                        <div class="form-group"><label>Uraian pekerjaan</label><textarea name="reason" class="form-control" rows="3" minlength="5" maxlength="1000" required>{{ old('reason') }}</textarea></div>
                        <div class="form-group"><label>Foto bukti <small class="text-muted">(JPG/PNG, maks 3 MB, opsional)</small></label><input type="file" name="evidence_image" accept="image/jpeg,image/png" capture="environment" class="form-control-file"></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Ajukan ke HR</button>
                    </form>
                    <p class="small text-muted mt-2 mb-0">Durasi 15 menit – 12 jam; jam selesai lebih kecil dari jam mulai = lewat tengah malam. Satu pengajuan per tanggal.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            @include('pages.karyawan.c8._saring', ['pilihan' => ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'canceled' => 'Dibatalkan']])
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Tanggal</th><th>Jam</th><th>Durasi</th><th>Uraian</th><th>Status</th><th></th></tr></thead>
                    @forelse ($isi as $x)
                        <tr>
                            <td class="small">{{ $x['date_label'] ?? $x['date'] ?? '' }}</td>
                            <td class="small">{{ $x['start_time'] ?? '' }}–{{ $x['end_time'] ?? '' }}@if (! empty($x['is_overnight'])) <span class="badge badge-light">+1 hari</span> @endif</td>
                            <td class="small">{{ $x['duration_label'] ?? '' }}</td>
                            <td class="wrap small">{{ $x['reason'] ?? '' }}@if (! empty($x['evidence_image_url'])) <a href="{{ $x['evidence_image_url'] }}" target="_blank" rel="noopener"><i class="fas fa-image"></i></a> @endif
                                @if (! empty($x['approval_note']))<div class="text-muted">HR: {{ $x['approval_note'] }}</div>@endif</td>
                            <td>@include('pages.karyawan.c8._status', ['s' => $x['status'] ?? 'pending'])</td>
                            <td>@if (($x['status'] ?? '') === 'pending')
                                <form method="POST" action="{{ route('karyawan.lembur.cancel', $x['id']) }}" onsubmit="return confirm('Batalkan pengajuan lembur ini?')">@csrf<button class="btn btn-sm btn-light text-danger" title="Batalkan"><i class="fas fa-times"></i></button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Belum ada pengajuan lembur.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
            @include('pages.hr._pager', ['hal' => $hal])
        </div>
    </div>
@endsection
