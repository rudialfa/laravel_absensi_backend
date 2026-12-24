{{-- C8: izin karyawan (tidak masuk, datang terlambat, pulang cepat, keluar kantor, dinas luar) --}}
@extends('layouts.tenant')
@section('title', 'Izin')
@php $tgl = fn ($v) => $v ? \Illuminate\Support\Carbon::parse((string) $v)->translatedFormat('D, d/m/Y') : ''; @endphp
@section('main')
    <div class="row">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Ajukan izin</h4></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('karyawan.izin.store') }}" enctype="multipart/form-data" id="formIzin">
                        @csrf
                        <div class="form-group"><label>Jenis izin</label>
                            <select name="type" class="form-control" id="jenisIzin" required>
                                @foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach
                            </select></div>
                        <div class="form-row">
                            <div class="form-group col"><label>Tanggal</label><input type="date" name="date_permission" class="form-control" value="{{ old('date_permission', now()->toDateString()) }}" min="{{ now()->subDays(7)->toDateString() }}" required></div>
                            <div class="form-group col" data-untuk="tidak_masuk dinas_luar"><label>Sampai <small class="text-muted">(opsional)</small></label><input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group col" data-untuk="pulang_cepat keluar_kantor"><label>Jam mulai</label><input type="time" name="start_time" class="form-control" value="{{ old('start_time') }}"></div>
                            <div class="form-group col" data-untuk="datang_terlambat keluar_kantor"><label>Jam selesai / datang</label><input type="time" name="end_time" class="form-control" value="{{ old('end_time') }}"></div>
                        </div>
                        <div class="form-group"><label>Alasan</label><textarea name="reason" class="form-control" rows="3" minlength="5" maxlength="500" required>{{ old('reason') }}</textarea></div>
                        <div class="form-group"><label>Lampiran <small class="text-muted">(JPG/PNG, maks 2 MB, opsional)</small></label><input type="file" name="image" accept="image/jpeg,image/png" class="form-control-file"></div>
                        <button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Ajukan ke HR</button>
                    </form>
                    <p class="small text-muted mt-2 mb-0">Izin bisa diajukan sampai 7 hari ke belakang. HR mendapat notifikasi.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            @include('pages.karyawan.c8._saring', ['pilihan' => ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']])
            <div class="card"><div class="card-body p-0"><div class="table-responsive">
                <table class="table table-sm table-striped mb-0 tw-table">
                    <thead><tr><th>Jenis</th><th>Tanggal</th><th>Alasan</th><th>Status</th><th></th></tr></thead>
                    @forelse ($isi as $x)
                        <tr>
                            <td>{{ $x['type_label'] ?? $x['type'] ?? '' }}</td>
                            <td class="small">{{ $tgl($x['date_permission'] ?? null) }}@if (! empty($x['end_date']) && $x['end_date'] !== ($x['date_permission'] ?? null)) – {{ $tgl($x['end_date']) }} @endif
                                @if (! empty($x['start_time']) || ! empty($x['end_time']))<br>{{ $x['start_time'] ?? '' }}{{ ! empty($x['end_time']) ? '–' . $x['end_time'] : '' }} @endif</td>
                            <td class="wrap small">{{ $x['reason'] ?? '' }}@if (! empty($x['image_url'])) <a href="{{ $x['image_url'] }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i></a> @endif
                                @if (! empty($x['approval_note']))<div class="text-muted">HR: {{ $x['approval_note'] }}</div>@endif</td>
                            <td>@include('pages.karyawan.c8._status', ['s' => $x['status'] ?? 'pending'])</td>
                            <td>@if (($x['status'] ?? '') !== 'approved')
                                <form method="POST" action="{{ route('karyawan.izin.cancel', $x['id']) }}" onsubmit="return confirm('Batalkan izin ini?')">@csrf<button class="btn btn-sm btn-light text-danger" title="Batalkan"><i class="fas fa-times"></i></button></form>
                            @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">Belum ada pengajuan izin.</td></tr>
                    @endforelse
                </table>
            </div></div></div>
            @include('pages.hr._pager', ['hal' => $hal])
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        (function () {
            var j = document.getElementById('jenisIzin');
            var atur = function () {
                document.querySelectorAll('#formIzin [data-untuk]').forEach(function (el) {
                    var tampil = el.getAttribute('data-untuk').split(' ').indexOf(j.value) >= 0;
                    el.style.display = tampil ? '' : 'none';
                    el.querySelectorAll('input').forEach(function (i) { i.disabled = !tampil; i.required = tampil && i.type === 'time'; });
                });
            };
            j.addEventListener('change', atur); atur();
        })();
    </script>
@endpush
