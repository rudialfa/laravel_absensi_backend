@extends('layouts.tenant')
@section('title', 'Catatan HR untuk Karyawan')
@php $warna = ['warning' => 'badge-danger', 'praise' => 'badge-success', 'performance' => 'badge-primary', 'absence' => 'badge-warning', 'general' => 'badge-light']; @endphp
@section('main')
    @include('pages.hr.reports._tabs')
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body pb-2">
                    <form class="form-row" method="GET">
                        <div class="col-sm-4 mb-2"><input type="text" name="q" class="form-control" value="{{ request('q') }}" placeholder="Cari judul / isi"></div>
                        <div class="col-sm-3 mb-2"><select name="type" class="form-control"><option value="">Semua jenis</option>@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="col-sm-3 mb-2"><select name="user_id" class="form-control"><option value="">Semua karyawan</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) request('user_id') === (int) $k->id)>{{ $k->name }}</option>@endforeach</select></div>
                        <div class="col-sm-2 mb-2"><button class="btn btn-primary btn-block"><i class="fas fa-search"></i></button></div>
                    </form>
                </div>
            </div>
            @forelse ($rows as $n)
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div><span class="badge {{ $warna[$n['type']] ?? 'badge-light' }}">{{ $n['type_label'] }}</span> <b>{{ $n['title'] }}</b>
                                <div class="small text-muted">Untuk {{ $n['user']['name'] ?? '–' }} · {{ $n['date_label'] }} {{ $n['time'] }} · {{ $n['is_read'] ? 'sudah dibaca ' . $n['read_at'] : 'belum dibaca' }}</div></div>
                            <div class="text-nowrap"><a href="{{ route('hr.reports.notes.edit', $n['id']) }}" class="btn btn-sm btn-outline-secondary">Ubah</a></div>
                        </div>
                        <p class="mt-2 mb-1" style="white-space:pre-line">{{ $n['note'] }}</p>
                        @if ($n['reason'])<div class="small"><b>Alasan:</b> {{ $n['reason'] }}</div>@endif
                        @if ($n['target_achievement'])<div class="small"><b>Target perbaikan:</b> {{ $n['target_achievement'] }}</div>@endif
                        @if ($n['image_url'])<a href="{{ $n['image_url'] }}" target="_blank" rel="noopener"><img src="{{ $n['image_url'] }}" alt="Lampiran" class="mt-2 rounded" style="max-height:120px"></a>@endif
                    </div>
                </div>
            @empty
                <div class="card"><div class="card-body text-center text-muted py-4">Belum ada catatan.</div></div>
            @endforelse
            @include('pages.hr._pager', ['hal' => ['sekarang' => $rows->currentPage(), 'akhir' => $rows->lastPage(), 'total' => $rows->total()]])
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h4>Catatan baru</h4></div>
                <form method="POST" action="{{ route('hr.reports.notes.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="card-body">
                        <div class="form-group"><label>Karyawan</label><select name="user_id" class="form-control" required><option value="">Pilih...</option>@foreach ($karyawan as $k)<option value="{{ $k->id }}" @selected((int) old('user_id') === (int) $k->id)>{{ $k->name }}</option>@endforeach</select></div>
                        <div class="form-group"><label>Jenis</label><select name="type" class="form-control">@foreach ($jenis as $k => $v)<option value="{{ $k }}" @selected(old('type', 'general') === $k)>{{ $v }}</option>@endforeach</select></div>
                        <div class="form-group"><label>Judul</label><input type="text" name="title" class="form-control" maxlength="255" value="{{ old('title') }}" required></div>
                        <div class="form-group"><label>Isi catatan</label><textarea name="note" class="form-control" rows="4" style="height:auto" maxlength="5000" required>{{ old('note') }}</textarea></div>
                        <div class="form-group"><label>Alasan (opsional)</label><input type="text" name="reason" class="form-control" maxlength="2000" value="{{ old('reason') }}"></div>
                        <div class="form-group"><label>Target perbaikan (opsional)</label><input type="text" name="target_achievement" class="form-control" maxlength="2000" value="{{ old('target_achievement') }}"></div>
                        <div class="form-group mb-0"><label>Gambar (opsional, JPG/PNG maks 2 MB)</label><input type="file" name="image_url" class="form-control-file" accept="image/jpeg,image/png"></div>
                    </div>
                    <div class="card-footer"><button class="btn btn-primary btn-block"><i class="fas fa-paper-plane"></i> Kirim ke karyawan</button></div>
                </form>
            </div>
        </div>
    </div>
@endsection
