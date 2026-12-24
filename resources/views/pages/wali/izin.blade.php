{{-- C11: izin sekolah (ajukan / batalkan), sama dengan aplikasi HP wali --}}
@extends('pages.wali._layout')
@section('title', 'Izin')
@section('main')
    @include('pages.wali._tab', ['aktif' => 'izin'])
    @if (! $kunci)
        <div class="row">
            <div class="col-lg-4">
                <div class="card"><div class="card-header"><h4>Ajukan izin</h4></div><div class="card-body">
                    <form method="POST" action="{{ route('wali.web.child.leaves.store', $a['id']) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-group"><label>Jenis</label>
                            <select name="type" class="form-control" required>
                                @foreach ($jenis as $j)<option value="{{ $j }}" @selected(old('type') === $j)>{{ ucfirst($j) }}</option>@endforeach
                            </select></div>
                        <div class="form-group"><label>Dari tanggal</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', now()->toDateString()) }}" required></div>
                        <div class="form-group"><label>Sampai tanggal <small class="text-muted">(kosong = 1 hari)</small></label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                        <div class="form-group"><label>Alasan</label><textarea name="reason" class="form-control" rows="3" maxlength="1000" required>{{ old('reason') }}</textarea></div>
                        <div class="form-group"><label>Lampiran <small class="text-muted">(surat dokter dll., JPG/PNG/PDF maks 2 MB, opsional)</small></label>
                            <input type="file" name="attachment" accept="image/jpeg,image/png,application/pdf" class="form-control-file"></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Kirim ke sekolah</button>
                    </form>
                </div></div>
            </div>
            <div class="col-lg-8">
                <div class="card"><div class="card-header"><h4>Riwayat izin</h4></div><div class="card-body p-0"><div class="table-responsive">
                    <table class="table table-sm table-striped mb-0 tw-table">
                        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                        @forelse ($isi as $x)
                            <tr>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($x['start_date'])->format('d/m/Y') }}@if ($x['end_date'] && $x['end_date'] !== $x['start_date']) &ndash; {{ \Illuminate\Support\Carbon::parse($x['end_date'])->format('d/m/Y') }}@endif</td>
                                <td>{{ ucfirst($x['type']) }}</td>
                                <td class="wrap small">{{ $x['reason'] }}@if ($x['has_attachment']) <i class="fas fa-paperclip text-muted" title="Ada lampiran"></i>@endif
                                    @if ($x['decision_note'])<div class="text-muted">Sekolah: {{ $x['decision_note'] }}</div>@endif
                                    @if (! $x['mine'])<div class="text-muted">Dicatat oleh sekolah / wali lain</div>@endif</td>
                                <td>@include('pages.wali._status', ['s' => $x['status']])@if ($x['decided_by'])<div class="small text-muted">{{ $x['decided_by'] }}</div>@endif</td>
                                <td>@if ($x['mine'] && $x['status'] === 'menunggu')
                                    <form method="POST" action="{{ route('wali.web.child.leaves.cancel', [$a['id'], $x['id']]) }}" onsubmit="return confirm('Batalkan izin ini?')">@csrf
                                        <button class="btn btn-sm btn-outline-danger">Batalkan</button></form>
                                @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada izin.</td></tr>
                        @endforelse
                    </table>
                </div></div></div>
            </div>
        </div>
    @endif
@endsection
